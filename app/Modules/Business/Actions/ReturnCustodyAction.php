<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\EmployeeCustody;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Returns the unspent remainder of a custody (F9.7, E9.11).
 * The money comes back into the cash account it came from:
 * matrix `custody_returned` (Dr the method / Cr custody
 * 1421) plus the cash movement IN. The amount can never exceed
 * the custody's remaining balance. Leaving a balance open IS
 * carrying it — there is no carry document; the open custody
 * simply stays on the employee's statement.
 *
 * @param  array{amount: string, returned_at?: string|null}  $data
 */
final class ReturnCustodyAction extends Action
{
    protected function handle(mixed ...$args): EmployeeCustody
    {
        /** @var Business $business */
        /** @var EmployeeCustody $custody */
        /** @var array{amount: string, returned_at?: string|null} $data */
        /** @var User $actor */
        [$business, $custody, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $today = CarbonImmutable::now($business->timezone)->toDateString();

        if ((int) $custody->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'custody_id' => trans('custody.custody_not_found'),
            ]);
        }

        if ($custody->status !== EmployeeCustody::STATUS_OPEN) {
            throw ValidationException::withMessages([
                'custody_id' => trans('custody.custody_not_open'),
            ]);
        }

        $amount = BigDecimal::of((string) $data['amount']);

        if ($amount->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'amount' => trans('custody.amount_positive'),
            ]);
        }

        $remaining = BigDecimal::of($custody->remainingAmount());

        if ($amount->isGreaterThan($remaining)) {
            throw ValidationException::withMessages([
                'amount' => trans('custody.return_exceeds_remaining'),
            ]);
        }

        $returnedAt = (string) ($data['returned_at'] ?? $today);

        if ($returnedAt > $today) {
            throw ValidationException::withMessages([
                'returned_at' => trans('custody.date_not_future'),
            ]);
        }

        if ($returnedAt < $custody->issued_date->toDateString()) {
            throw ValidationException::withMessages([
                'returned_at' => trans('custody.returned_before_issued'),
            ]);
        }

        $account = CashAccount::query()
            ->where('business_id', $businessId)
            ->where('id', (int) $custody->cash_account_id)
            ->first();

        if ($account === null || $account->status !== CashAccount::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('custody.account_not_active'),
            ]);
        }

        $at = CarbonImmutable::parse($returnedAt);

        app(MatrixPostingService::class)->post(
            $business, 'custody_returned', $account->type === CashAccount::TYPE_BANK ? 'bank' : 'cash', null,
            (string) $amount->toScale(4), (string) $account->currency, '1', $at,
            'custody_return', (int) $custody->getKey(), (string) $custody->document_number, $actor, $account->branch_id,
        );

        app(RecordCashMovementAction::class)(
            $business, $account, CashAccountMovement::DIRECTION_IN,
            (string) $amount->toScale(4), (string) $account->currency, 'employee_custody_return',
            'employee_custody', (int) $custody->getKey(),
            (string) $custody->document_number,
            ['counterparty_id' => (int) $custody->employee_id, 'counterparty_type' => 'user', 'transaction_at' => $at],
            $actor,
        );

        $custody->update([
            'returned_amount' => BigDecimal::of((string) $custody->returned_amount)
                ->plus($amount)->toScale(4)->__toString(),
            'returned_at' => $at,
        ]);

        $custody->refresh();

        if (BigDecimal::of($custody->remainingAmount())->isZero()) {
            $custody->update(['status' => EmployeeCustody::STATUS_SETTLED]);
        }

        AuditLogger::record('custody.returned', $custody, [
            'amount' => (string) $amount->toScale(4),
        ], $actor, $businessId);

        return $custody->fresh();
    }
}
