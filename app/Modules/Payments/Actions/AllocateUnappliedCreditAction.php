<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Allocates a posted payment's unapplied
 * credit explicitly (F5.6, E5.4): the
 * overpayment stays as credit until the
 * owner applies it to a document. The
 * allocation cannot exceed the unapplied
 * amount, and the settlement journal
 * (advances → receivables/payables) posts
 * in the same transaction.
 *
 * @param  array<int, array{allocatable_type: string, allocatable_id: string|int, allocated_amount: string}>  $allocations
 */
final class AllocateUnappliedCreditAction extends Action
{
    protected function handle(mixed ...$args): Payment
    {
        /** @var Business $business */
        /** @var Payment $payment */
        /** @var User $actor */
        [$business, $payment, $allocations, $actor] = $args;

        if ($payment->status !== Payment::STATUS_POSTED) {
            throw ValidationException::withMessages([
                'payment' => trans('payments.payment_not_posted'),
            ]);
        }

        return DB::transaction(function () use ($business, $payment, $allocations, $actor): Payment {
            $unapplied = BigDecimal::of($payment->unappliedAmount());
            $requested = BigDecimal::zero();

            foreach ($allocations as $allocation) {
                $amount = BigDecimal::of($allocation['allocated_amount']);

                if (! $amount->isPositive()) {
                    throw ValidationException::withMessages([
                        'allocations' => trans('payments.allocation_amount_positive'),
                    ]);
                }

                $requested = $requested->plus($amount);

                $document = AllocatableDocumentRegistry::resolve(
                    $business,
                    $allocation['allocatable_type'],
                    $allocation['allocatable_id'],
                );

                if ($document === null) {
                    throw ValidationException::withMessages([
                        'allocations' => trans('payments.document_unknown'),
                    ]);
                }

                if ($document['currency'] !== $payment->currency) {
                    throw ValidationException::withMessages([
                        'allocations' => trans('payments.allocation_currency_mismatch'),
                    ]);
                }

                if ($document['party_type'] !== $payment->party_type || $document['party_id'] !== $payment->party_id) {
                    throw ValidationException::withMessages([
                        'allocations' => trans('payments.allocation_party_mismatch'),
                    ]);
                }

                if ($amount->compareTo(BigDecimal::of($document['outstanding'])) > 0) {
                    throw ValidationException::withMessages([
                        'allocations' => trans('payments.allocation_above_outstanding'),
                    ]);
                }
            }

            if ($requested->compareTo($unapplied) > 0) {
                throw ValidationException::withMessages([
                    'allocations' => trans('payments.allocation_above_unapplied'),
                ]);
            }

            foreach ($allocations as $allocation) {
                $existing = PaymentAllocation::query()
                    ->where('payment_id', $payment->getKey())
                    ->where('allocatable_type', $allocation['allocatable_type'])
                    ->where('allocatable_id', (string) $allocation['allocatable_id'])
                    ->where('status', PaymentAllocation::STATUS_ACTIVE)
                    ->first();

                if ($existing !== null) {
                    $existing->update([
                        'allocated_amount' => (string) BigDecimal::of($existing->allocated_amount)
                            ->plus(BigDecimal::of($allocation['allocated_amount']))
                            ->toScale(4),
                    ]);
                } else {
                    $payment->allocations()->create([
                        'allocatable_type' => $allocation['allocatable_type'],
                        'allocatable_id' => (string) $allocation['allocatable_id'],
                        'allocated_amount' => (string) BigDecimal::of($allocation['allocated_amount'])->toScale(4),
                        'status' => PaymentAllocation::STATUS_ACTIVE,
                    ]);
                }
            }

            // Settlement journal: the advance becomes a receivable
            // (or a payable) as the credit is applied. The amounts
            // move between control accounts; no cash moves.
            $this->postSettlement($business, $payment, (string) $requested->toScale(4), $actor);

            AuditLogger::record('payments.credit_allocated', $payment, [
                'allocated_amount' => (string) $requested->toScale(4),
            ], $actor, (int) $business->getKey());

            return $payment->fresh();
        });
    }

    private function postSettlement(Business $business, Payment $payment, string $amount, User $actor): void
    {
        $isCustomerReceipt = $payment->payment_type === Payment::TYPE_RECEIPT && $payment->party_type === 'customer';
        $isSupplierPayment = $payment->payment_type === Payment::TYPE_PAYMENT && $payment->party_type === 'supplier';

        if ($isCustomerReceipt) {
            $lines = [
                ['role' => 'customer_advances', 'side' => 'debit', 'amount' => $amount],
                ['role' => 'receivables', 'side' => 'credit', 'amount' => $amount],
            ];
        } elseif ($isSupplierPayment) {
            $lines = [
                ['role' => 'payables', 'side' => 'debit', 'amount' => $amount],
                ['role' => 'supplier_advances', 'side' => 'credit', 'amount' => $amount],
            ];
        } else {
            return;
        }

        [$sequence] = app(DocumentNumberService::class)->nextRaw(
            (int) $business->getKey(),
            null,
            'payment_settlement',
            'PST-',
        );

        app(MatrixPostingService::class)->postMultiLine(
            $business,
            $lines,
            $payment->currency,
            $payment->exchange_rate,
            CarbonImmutable::now(),
            'payment_settlement',
            $sequence,
            $payment->document_number,
            $actor,
            $payment->branch_id,
        );
    }
}
