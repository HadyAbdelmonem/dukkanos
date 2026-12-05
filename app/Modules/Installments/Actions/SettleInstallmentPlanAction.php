<?php

declare(strict_types=1);

namespace App\Modules\Installments\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Installments\Models\InstallmentPlan;
use App\Modules\Installments\Models\InstallmentRow;
use App\Modules\Installments\Services\InstallmentPlanRefresher;
use App\Modules\Installments\Services\InstallmentStatusService;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Early settlement (F15.1, D6): one payment for the full
 * remaining balance (all open rows + their assessed fees,
 * less waived fees) closes the plan. No settlement discount
 * in F15.1 — the discount policy is not defined, and its
 * posting rule needs the accountant's confirmation first.
 *
 * @param  array{payment_method_id: int, cash_account_id: int}  $data
 */
final class SettleInstallmentPlanAction extends Action
{
    protected function handle(mixed ...$args): InstallmentPlan
    {
        /** @var Business $business */
        /** @var InstallmentPlan $plan */
        /** @var array{payment_method_id: int, cash_account_id: int} $data */
        /** @var User $actor */
        [$business, $plan, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $plan->isActive()) {
            throw ValidationException::withMessages([
                'installment_plan' => trans('installments.plan_not_active'),
            ]);
        }

        $statuses = app(InstallmentStatusService::class);
        $remaining = $statuses->planRemaining($plan);

        if ($remaining->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'installment_plan' => trans('installments.plan_no_balance'),
            ]);
        }

        $invoice = $plan->salesInvoice;
        $allocations = [];

        foreach ($plan->rows()->whereIn('status', [
            InstallmentRow::STATUS_PENDING,
            InstallmentRow::STATUS_DUE,
            InstallmentRow::STATUS_OVERDUE,
            InstallmentRow::STATUS_PARTIAL,
        ])->orderBy('number')->get() as $row) {
            $outstanding = $statuses->outstandingFor($row);

            if ($outstanding->isPositive()) {
                $allocations[] = [
                    'allocatable_type' => 'installment',
                    'allocatable_id' => (string) $row->getKey(),
                    'allocated_amount' => (string) $outstanding->toScale(4, RoundingMode::HalfUp),
                ];
            }
        }

        return DB::transaction(function () use ($business, $businessId, $plan, $data, $actor, $remaining, $allocations, $invoice): InstallmentPlan {
            app(RecordPaymentAction::class)($business, [
                'payment_type' => 'receipt',
                'party_type' => 'customer',
                'party_id' => $plan->customer_id,
                'total_amount' => (string) $remaining->toScale(4, RoundingMode::HalfUp),
                'currency' => (string) $invoice->currency,
                'payment_date' => CarbonImmutable::today()->toDateString(),
                'notes' => trans('installments.settlement_note', ['number' => $invoice->document_number]),
            ], [[
                'payment_method_id' => (int) $data['payment_method_id'],
                'cash_account_id' => (int) $data['cash_account_id'],
                'amount' => (string) $remaining->toScale(4, RoundingMode::HalfUp),
            ]], $allocations, 'ins-settle-'.(string) Str::uuid(), $actor);

            $refreshed = app(InstallmentPlanRefresher::class)->refresh($plan->fresh());

            AuditLogger::record('installments.plan_settled', $refreshed, [
                'sales_invoice_id' => $invoice->getKey(),
                'document_number' => $invoice->document_number,
                'settled_amount' => (string) $remaining->toScale(4, RoundingMode::HalfUp),
            ], $actor, $businessId);

            return $refreshed;
        });
    }
}
