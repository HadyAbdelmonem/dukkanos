<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Checks out a DRAFT sales invoice (F8.2):
 * posts it (stock + journals, the
 * PostSalesInvoiceAction) and records the
 * receipt against it (the F5.6 engine) in
 * ONE transaction. A failure anywhere —
 * oversell, unmapped account, a refused
 * payment — rolls everything back: no
 * movement, no journal, no payment, the
 * invoice stays a draft.
 *
 * Splits sum to the amount paid. The
 * allocation to the invoice is min(paid,
 * total): a payment above the total leaves
 * the excess as explicit unapplied credit
 * (the F5.6 rule). No splits at all is a
 * credit sale — the invoice posts with the
 * full outstanding. A walk-in sale must be
 * paid in full (the walk-in customer is
 * cash-only, F5.3).
 *
 * Change due is display only, never a
 * payment: the cash split is the amount
 * applied; `cash_tendered` minus the
 * cashbox splits is the change handed back,
 * and it never enters the ledger.
 *
 * @param  array{idempotency_key: string, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>, cash_tendered?: string|null, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, offset_amount?: string}  $data
 * @return array{invoice: SalesInvoice, payment: Payment|null, change_due: string}
 */
final class CheckoutSaleAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesInvoice $invoice */
        /** @var array{idempotency_key: string, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>, cash_tendered?: string|null, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, offset_amount?: string} $data */
        /** @var User $actor */
        [$business, $invoice, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $idempotencyKey = (string) $data['idempotency_key'];

        if ((int) $invoice->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'invoice' => trans('sales.invoice_foreign'),
            ]);
        }

        if ($invoice->isPosted()) {
            if ($invoice->idempotency_key === $idempotencyKey) {
                return $this->postedResult($invoice);
            }

            throw ValidationException::withMessages([
                'idempotency_key' => trans('sales.post_conflict'),
            ]);
        }

        if (! $invoice->isDraft()) {
            throw ValidationException::withMessages([
                'invoice' => trans('sales.not_draft'),
            ]);
        }

        $splits = $data['splits'] ?? [];

        $paid = BigDecimal::zero();

        foreach ($splits as $split) {
            $amount = BigDecimal::of((string) $split['amount']);

            if (! $amount->isPositive()) {
                throw ValidationException::withMessages([
                    'splits' => trans(! BigDecimal::of((string) $invoice->total_amount)->isPositive()
                        ? 'sales.checkout_zero_total'
                        : 'sales.split_positive'),
                ]);
            }

            $paid = $paid->plus($amount);
        }

        return DeadlockRetry::run(function () use ($business, $invoice, $data, $actor, $businessId, $idempotencyKey, $splits, $paid): array {
            return DB::transaction(function () use ($business, $invoice, $data, $actor, $businessId, $idempotencyKey, $splits, $paid): array {
                $posted = app(PostSalesInvoiceAction::class)(
                    $business,
                    $invoice,
                    $idempotencyKey,
                    $actor,
                    $data['approval'] ?? null,
                    // F8.6: the credit created is the
                    // total minus what is paid here.
                    (string) $paid->toScale(4, RoundingMode::HalfUp),
                    // F8.9: an exchange offset settles
                    // credit in the same operation.
                    (string) ($data['offset_amount'] ?? '0.0000'),
                );

                $total = BigDecimal::of($posted->total_amount);

                // The walk-in customer is cash-only:
                // an outstanding balance on it is
                // a credit sale to a walk-in, refused.
                if ($posted->customer->is_walk_in && $paid->isLessThan($total)) {
                    throw ValidationException::withMessages([
                        'splits' => trans('sales.walkin_credit_refused'),
                    ]);
                }

                $payment = null;
                $changeDue = BigDecimal::zero();

                if ($paid->isPositive()) {
                    $allocated = $paid->isLessThan($total) ? $paid : $total;

                    $payment = app(RecordPaymentAction::class)(
                        $business,
                        [
                            'payment_type' => Payment::TYPE_RECEIPT,
                            'party_type' => 'customer',
                            'party_id' => (int) $posted->customer_id,
                            'branch_id' => $posted->branch_id !== null ? (int) $posted->branch_id : null,
                            'total_amount' => (string) $paid->toScale(4, RoundingMode::HalfUp),
                            'currency' => $posted->currency,
                            'notes' => $data['notes'] ?? null,
                        ],
                        $splits,
                        [
                            [
                                'allocatable_type' => 'sales_invoice',
                                'allocatable_id' => (int) $posted->getKey(),
                                'allocated_amount' => (string) $allocated->toScale(4, RoundingMode::HalfUp),
                            ],
                        ],
                        $idempotencyKey,
                        $actor,
                    );

                    // Change due: the cash the customer
                    // handed over minus the cashbox
                    // splits applied. A split whose
                    // account is not a cashbox is not
                    // cash tendered.
                    if (($data['cash_tendered'] ?? null) !== null) {
                        $tendered = BigDecimal::of((string) $data['cash_tendered']);

                        $cashApplied = BigDecimal::zero();

                        foreach ($splits as $split) {
                            $account = CashAccount::query()
                                ->where('business_id', $businessId)
                                ->find((int) $split['cash_account_id']);

                            if ($account !== null && $account->type === CashAccount::TYPE_CASHBOX) {
                                $cashApplied = $cashApplied->plus(BigDecimal::of((string) $split['amount']));
                            }
                        }

                        if ($tendered->isLessThan($cashApplied)) {
                            throw ValidationException::withMessages([
                                'cash_tendered' => trans('sales.tendered_short'),
                            ]);
                        }

                        $changeDue = $tendered->minus($cashApplied);
                    }
                }

                // The receipt's tendered cash and
                // change due are stored on the
                // invoice — the show page renders
                // the receipt from them.
                $posted->update([
                    'cash_tendered' => ($data['cash_tendered'] ?? null) !== null
                        ? (string) BigDecimal::of((string) $data['cash_tendered'])->toScale(4, RoundingMode::HalfUp)
                        : null,
                    'change_due' => (string) $changeDue->toScale(4, RoundingMode::HalfUp),
                ]);

                return [
                    'invoice' => $posted->fresh(),
                    'payment' => $payment,
                    'change_due' => (string) $changeDue->toScale(4, RoundingMode::HalfUp),
                ];
            });
        });
    }

    /**
     * The replay of an already-posted checkout:
     * the invoice and its receipt, with the
     * change due recomputed from the payment
     * (a replayed checkout hands back the same
     * receipt — the change was already given).
     *
     * @return array{invoice: SalesInvoice, payment: Payment|null, change_due: string}
     */
    private function postedResult(SalesInvoice $invoice): array
    {
        $payment = Payment::query()
            ->where('business_id', $invoice->business_id)
            ->where('party_type', 'customer')
            ->where('party_id', $invoice->customer_id)
            ->whereHas('allocations', function ($query) use ($invoice): void {
                $query->where('allocatable_type', 'sales_invoice')
                    ->where('allocatable_id', (string) $invoice->getKey())
                    ->where('status', 'active');
            })
            ->latest('id')
            ->first();

        return [
            'invoice' => $invoice,
            'payment' => $payment,
            'change_due' => '0.0000',
        ];
    }
}
