<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\EmployeeShortageCharge;
use App\Modules\Business\Services\ApprovalService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Charges a stock-count shortage to an employee (F9.7, E9.12).
 * Only when the business policy is `employee_receivable` —
 * under the default `business_loss` policy the loss stays
 * with the business and the charge is refused. Only an APPLIED
 * count line with a negative variance (a real shortage) can be
 * charged, one charge per line, and the amount can never exceed
 * the loss value (|variance| × the current average cost — a
 * documented approximation, recomputed at charge time).
 * Approval + reason are required: a second member holding
 * `custody.manage`, never the maker, verified by password,
 * and the override is recorded on the charge (F2.9). No cash
 * moves: the loss moves off inventory and onto the employee
 * (Dr employee receivables 1422 / Cr inventory adjustment
 * 5300, matrix `stock_shortage_employee`).
 *
 * @param array{
 *   employee_id: int,
 *   stock_count_line_id: int,
 *   amount: string,
 *   reason: string,
 *   approval: array{approver_email: string, approver_password: string, reason: string}|null
 * } $data
 */
final class ChargeStockShortageAction extends Action
{
    protected function handle(mixed ...$args): EmployeeShortageCharge
    {
        /** @var Business $business */
        /** @var array{employee_id: int, stock_count_line_id: int, amount: string, reason: string, approval: array{approver_email: string, approver_password: string, reason: string}|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $today = CarbonImmutable::now($business->timezone)->toDateString();

        if ($business->settings?->shortage_policy !== BusinessSettings::SHORTAGE_EMPLOYEE_RECEIVABLE) {
            throw ValidationException::withMessages([
                'stock_count_line_id' => trans('custody.shortage_policy_business_loss'),
            ]);
        }

        $employee = User::query()->where('id', (int) $data['employee_id'])->first();

        if ($employee === null) {
            throw ValidationException::withMessages([
                'employee_id' => trans('custody.employee_not_found'),
            ]);
        }

        if (! BusinessMember::query()->where('business_id', $businessId)->where('user_id', $employee->getKey())->where('status', BusinessMember::STATUS_ACTIVE)->exists()) {
            throw ValidationException::withMessages([
                'employee_id' => trans('custody.employee_not_member'),
            ]);
        }

        $line = StockCountLine::query()
            ->where('id', (int) $data['stock_count_line_id'])
            ->first();

        if ($line === null) {
            throw ValidationException::withMessages([
                'stock_count_line_id' => trans('custody.count_line_not_found'),
            ]);
        }

        $count = StockCount::query()->where('id', (int) $line->stock_count_id)->first();

        if ($count === null || (int) $count->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'stock_count_line_id' => trans('custody.count_line_not_found'),
            ]);
        }

        if ($count->status !== StockCount::STATUS_APPLIED || ! (bool) $line->applied) {
            throw ValidationException::withMessages([
                'stock_count_line_id' => trans('custody.count_not_applied'),
            ]);
        }

        $variance = BigDecimal::of((string) $line->variance);

        if ($variance->isGreaterThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'stock_count_line_id' => trans('custody.count_line_no_shortage'),
            ]);
        }

        $existing = EmployeeShortageCharge::query()
            ->where('business_id', $businessId)
            ->where('stock_count_line_id', $line->getKey())
            ->exists();

        if ($existing) {
            throw ValidationException::withMessages([
                'stock_count_line_id' => trans('custody.shortage_already_charged'),
            ]);
        }

        $balance = StockBalance::balanceFor(
            $businessId,
            (int) $count->warehouse_id,
            (int) $line->product_id,
            $line->variant_id,
        );

        $lossValue = $variance->abs()
            ->multipliedBy(BigDecimal::of((string) $balance->average_cost))
            ->toScale(4, RoundingMode::HalfUp);

        $amount = BigDecimal::of((string) $data['amount']);

        if ($amount->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'amount' => trans('custody.amount_positive'),
            ]);
        }

        if ($amount->isGreaterThan($lossValue)) {
            throw ValidationException::withMessages([
                'amount' => trans('custody.shortage_exceeds_loss', ['max' => $lossValue->toScale(4)->__toString()]),
            ]);
        }

        $approval = $data['approval'] ?? null;

        if ($approval === null) {
            throw ValidationException::withMessages([
                'approval' => trans('custody.approval_required'),
            ]);
        }

        $approver = app(ApprovalService::class)->verifyApprover($business, $actor, $approval, 'custody.manage');

        if ($approver === null) {
            throw ValidationException::withMessages([
                'approval' => trans('custody.approval_required'),
            ]);
        }

        $charge = EmployeeShortageCharge::query()->create([
            'business_id' => $businessId,
            'employee_id' => $employee->getKey(),
            'stock_count_id' => $count->getKey(),
            'stock_count_line_id' => $line->getKey(),
            'amount' => (string) $amount->toScale(4),
            'reason' => (string) $data['reason'],
            'approver_id' => $approver->getKey(),
            'charged_at' => $today,
        ]);

        $journal = app(MatrixPostingService::class)->post(
            $business, 'stock_shortage_employee', null, null,
            (string) $amount->toScale(4), (string) $business->base_currency, '1',
            CarbonImmutable::parse($today),
            'stock_shortage_charge', (int) $charge->getKey(),
            'CHG-'.str_pad((string) $charge->getKey(), 4, '0', STR_PAD_LEFT), $actor, null,
        );

        $charge->update(['journal_entry_id' => $journal->getKey()]);

        app(ApprovalService::class)->recordOverride(
            $business, $actor, $approver, $charge,
            'stock_shortage_charge', (string) $amount->toScale(4),
            (string) $approval['reason'], 'custody.manage',
        );

        AuditLogger::record('shortage.charged', $charge, [
            'employee_id' => $employee->getKey(),
            'amount' => (string) $amount->toScale(4),
            'approver_id' => $approver->getKey(),
        ], $actor, $businessId);

        return $charge->fresh();
    }
}
