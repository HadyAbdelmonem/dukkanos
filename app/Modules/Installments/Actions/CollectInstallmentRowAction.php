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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Collects ONE installment row (Parties/Finance Batch A): a
 * receipt through the F5.6 payment engine allocated to that
 * row — the same allocatable document the early settlement
 * allocates to, so the row's paid amount (Σ active
 * allocations) and its status stay consistent with the
 * ledger. Partial collection is allowed: the row becomes
 * `partial` until its outstanding reaches zero. No interest
 * or fee is added here — an assessed late fee is already part
 * of the row's outstanding under the configured policy only.
 * The payment engine has no payment-date field, so the
 * receipt is dated today like every other payment.
 *
 * @param  array{amount: string, payment_method_id: int, cash_account_id: int}  $data
 */
final class CollectInstallmentRowAction extends Action
{
    protected function handle(mixed ...$args): InstallmentPlan
    {
        /** @var Business $business */
        /** @var InstallmentPlan $plan */
        /** @var InstallmentRow $row */
        /** @var array{amount: string, payment_method_id: int, cash_account_id: int} $data */
        /** @var User $actor */
        [$business, $plan, $row, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $plan->isActive()) {
            throw ValidationException::withMessages([
                'amount' => trans('installments.plan_not_active'),
            ]);
        }

        if (! $row->isOpen()) {
            throw ValidationException::withMessages([
                'amount' => trans('installments.row_not_open'),
            ]);
        }

        $amount = BigDecimal::of((string) $data['amount'])->toScale(4, RoundingMode::HalfUp);
        $outstanding = app(InstallmentStatusService::class)->outstandingFor($row);

        if (! $amount->isPositive()) {
            throw ValidationException::withMessages([
                'amount' => trans('installments.collect_amount_positive'),
            ]);
        }

        if ($amount->isGreaterThan($outstanding)) {
            throw ValidationException::withMessages([
                'amount' => trans('installments.collect_above_outstanding'),
            ]);
        }

        $invoice = $plan->salesInvoice;

        return DB::transaction(function () use ($business, $businessId, $plan, $row, $data, $actor, $amount, $invoice): InstallmentPlan {
            app(RecordPaymentAction::class)($business, [
                'payment_type' => 'receipt',
                'party_type' => 'customer',
                'party_id' => $plan->customer_id,
                'total_amount' => (string) $amount,
                'currency' => (string) $invoice->currency,
                'notes' => trans('installments.collect_note', [
                    'number' => $row->number,
                    'invoice' => $invoice->document_number,
                ]),
            ], [[
                'payment_method_id' => (int) $data['payment_method_id'],
                'cash_account_id' => (int) $data['cash_account_id'],
                'amount' => (string) $amount,
            ]], [[
                'allocatable_type' => 'installment',
                'allocatable_id' => (string) $row->getKey(),
                'allocated_amount' => (string) $amount,
            ]], 'ins-collect-'.(string) Str::uuid(), $actor);

            $refreshed = app(InstallmentPlanRefresher::class)->refresh($plan->fresh());

            AuditLogger::record('installments.row_collected', $refreshed, [
                'sales_invoice_id' => $invoice->getKey(),
                'document_number' => $invoice->document_number,
                'installment_row_id' => $row->getKey(),
                'row_number' => $row->number,
                'collected_amount' => (string) $amount,
            ], $actor, $businessId);

            return $refreshed;
        });
    }
}
