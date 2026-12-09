<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Models\Payment;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Records an actual collection payment (Parties/Finance
 * Batch A) from the collections page: one receipt through
 * the F5.6 payment engine, allocated to the selected
 * outstanding sales invoices. The UI distributes the entered
 * amount oldest-invoice-first by default; the cashier can
 * adjust each invoice's share before confirming. This action
 * only validates the shape (customer in the business, the
 * allocations sum to the entered amount) — the engine
 * enforces the per-invoice outstanding bounds, posts the
 * journal and writes the cash movement. No posting logic is
 * duplicated here.
 *
 * @param  array{customer_id: int, amount: string, payment_method_id: int, cash_account_id: int, allocations: list<array{sales_invoice_id: int, amount: string}>, notes?: string|null}  $data
 */
final class RecordCollectionPaymentAction extends Action
{
    protected function handle(mixed ...$args): Payment
    {
        /** @var Business $business */
        /** @var array{customer_id: int, amount: string, payment_method_id: int, cash_account_id: int, allocations: list<array{sales_invoice_id: int, amount: string}>, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $customer = Customer::query()
            ->where('business_id', $businessId)
            ->find((int) $data['customer_id']);

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => trans('collections.customer_not_found'),
            ]);
        }

        $amount = BigDecimal::of((string) $data['amount'])->toScale(4, RoundingMode::HalfUp);

        if (! $amount->isPositive()) {
            throw ValidationException::withMessages([
                'amount' => trans('collections.payment_amount_positive'),
            ]);
        }

        $allocations = [];
        $allocated = BigDecimal::zero();

        foreach ($data['allocations'] as $allocation) {
            $share = BigDecimal::of((string) $allocation['amount'])->toScale(4, RoundingMode::HalfUp);

            if (! $share->isPositive()) {
                continue;
            }

            $allocated = $allocated->plus($share);
            $allocations[] = [
                'allocatable_type' => 'sales_invoice',
                'allocatable_id' => (string) (int) $allocation['sales_invoice_id'],
                'allocated_amount' => (string) $share,
            ];
        }

        if ($allocations === []) {
            throw ValidationException::withMessages([
                'allocations' => trans('collections.payment_no_invoice_selected'),
            ]);
        }

        if ($allocated->compareTo($amount) !== 0) {
            throw ValidationException::withMessages([
                'amount' => trans('collections.payment_allocations_mismatch'),
            ]);
        }

        return DB::transaction(function () use ($business, $businessId, $customer, $data, $actor, $amount, $allocations): Payment {
            $payment = app(RecordPaymentAction::class)($business, [
                'payment_type' => 'receipt',
                'party_type' => 'customer',
                'party_id' => (int) $customer->getKey(),
                'total_amount' => (string) $amount,
                'currency' => (string) $business->base_currency,
                'notes' => $data['notes'] ?? trans('collections.payment_note'),
            ], [[
                'payment_method_id' => (int) $data['payment_method_id'],
                'cash_account_id' => (int) $data['cash_account_id'],
                'amount' => (string) $amount,
            ]], $allocations, 'col-pay-'.(string) Str::uuid(), $actor);

            AuditLogger::record('collections.payment_recorded', $payment, [
                'customer_id' => (int) $customer->getKey(),
                'document_number' => $payment->document_number,
                'collected_amount' => (string) $amount,
                'invoice_ids' => array_map(
                    fn (array $allocation): int => (int) $allocation['allocatable_id'],
                    $allocations,
                ),
            ], $actor, $businessId);

            return $payment;
        });
    }
}
