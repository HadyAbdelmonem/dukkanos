<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Actions\Action;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Services\PaymentPostingService;
use App\Modules\Tax\Models\WithholdingDeduction;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reverses a posted payment (F5.6, E5.10):
 * the original is never edited or deleted —
 * a reversal payment is created (opposite
 * type, same total, the splits reversed,
 * the allocations reversed), the opposite
 * journal posts in the same transaction,
 * and the original is marked reversed and
 * linked. Reversing a reversal is refused.
 */
final class ReversePaymentAction extends Action
{
    private function movementTypeFor(Payment $payment): string
    {
        $hasAllocations = $payment->allocations()->where('status', PaymentAllocation::STATUS_ACTIVE)->exists();

        return match ([$payment->payment_type, $payment->party_type]) {
            [Payment::TYPE_RECEIPT, 'customer'] => $hasAllocations ? 'customer_collection' : 'customer_advance',
            [Payment::TYPE_PAYMENT, 'supplier'] => $hasAllocations ? 'supplier_payment' : 'supplier_advance',
            [Payment::TYPE_PAYMENT, 'customer'] => 'customer_refund',
            [Payment::TYPE_PAYMENT, null] => 'expense_payout',
            default => throw ValidationException::withMessages([
                'payment_type' => trans('payments.movement_unsupported'),
            ]),
        };
    }

    protected function handle(mixed ...$args): Payment
    {
        /** @var Business $business */
        /** @var Payment $payment */
        /** @var User $actor */
        [$business, $payment, $actor] = $args;

        if ($payment->status !== Payment::STATUS_POSTED) {
            throw ValidationException::withMessages([
                'payment' => trans('payments.payment_not_posted'),
            ]);
        }

        if ($payment->reverses_payment_id !== null) {
            throw ValidationException::withMessages([
                'payment' => trans('payments.reversal_of_reversal_refused'),
            ]);
        }

        return DB::transaction(function () use ($business, $payment, $actor): Payment {
            $reversal = Payment::create([
                'business_id' => $payment->business_id,
                'branch_id' => $payment->branch_id,
                'document_number' => app(DocumentNumberService::class)->next(
                    (int) $business->getKey(),
                    $payment->branch_id,
                    'payment',
                    'PAY-',
                ),
                'payment_type' => $payment->payment_type === Payment::TYPE_RECEIPT
                    ? Payment::TYPE_PAYMENT
                    : Payment::TYPE_RECEIPT,
                'party_id' => $payment->party_id,
                'party_type' => $payment->party_type,
                'total_amount' => $payment->total_amount,
                'currency' => $payment->currency,
                'exchange_rate' => $payment->exchange_rate,
                'status' => Payment::STATUS_POSTED,
                'idempotency_key' => 'reverse-'.$payment->idempotency_key,
                'request_hash' => hash('sha256', 'reverse:'.$payment->request_hash),
                'has_duplicate_reference' => false,
                'reverses_payment_id' => $payment->getKey(),
                'refunds_payment_id' => null,
                'notes' => null,
                'created_by' => $actor->getKey(),
            ]);

            foreach ($payment->splits as $split) {
                $reversal->splits()->create([
                    'payment_method_id' => $split->payment_method_id,
                    'cash_account_id' => $split->cash_account_id,
                    'amount' => $split->amount,
                    'external_reference' => $split->external_reference,
                    'verification_status' => $split->verification_status,
                ]);
            }

            // The journal posts first: the reversal lines are built from
            // the original's still-active allocations.
            app(PaymentPostingService::class)->postReversalForPayment($business, $payment, $reversal, $actor, CarbonImmutable::now());

            // F13.2: the reversal flips the original's journal —
            // including its withholding line — so the deduction is
            // reversed with it (never edited or deleted).
            $deduction = $payment->withholdingDeduction;

            if ($deduction !== null && $deduction->status === WithholdingDeduction::STATUS_PENDING) {
                $deduction->update(['status' => WithholdingDeduction::STATUS_REVERSED]);
            }

            // The ledger half (F5.7): the reversal payment writes the
            // opposite movements, and the originals are marked reversed
            // with the link — never edited or deleted.
            $reversalMovements = [];

            // F6.9 (ADR-006): the reversal
            // movements are written in ONE
            // ascending account pass, like
            // the original payment's.
            $reversalSplits = $reversal->splits->sortBy('cash_account_id')->values();

            foreach ($reversalSplits as $split) {
                $account = CashAccount::query()->where('business_id', $business->getKey())->where('id', $split->cash_account_id)->firstOrFail();

                $reversalMovements[] = app(RecordCashMovementAction::class)(
                    $business,
                    $account,
                    $reversal->payment_type === Payment::TYPE_RECEIPT
                        ? CashAccountMovement::DIRECTION_IN
                        : CashAccountMovement::DIRECTION_OUT,
                    $split->amount,
                    $reversal->currency,
                    // The type mirrors the original payment: the reversal's
                    // own allocations are already marked reversed, so
                    // deriving it from the reversal would misclassify
                    // an allocated receipt as an advance.
                    $this->movementTypeFor($payment),
                    'payment',
                    $reversal->getKey(),
                    $reversal->document_number,
                    [
                        'counterparty_id' => $reversal->party_id,
                        'counterparty_type' => $reversal->party_type,
                        'payment_method_id' => $split->payment_method_id,
                        'external_reference' => $split->external_reference,
                    ],
                    $actor,
                );
            }

            // م5: link each original movement to the reversal
            // movement of the SAME cash account and amount (by
            // movement identity), never by list position.
            $originals = CashAccountMovement::query()
                ->where('business_id', $business->getKey())
                ->where('source_type', 'payment')
                ->where('source_id', (string) $payment->getKey())
                ->where('posting_status', CashAccountMovement::STATUS_POSTED)
                ->orderBy('id')
                ->get();

            $unlinked = $reversalMovements;
            foreach ($originals as $original) {
                $link = null;
                foreach ($unlinked as $i => $candidate) {
                    if ((int) $candidate->cash_account_id === (int) $original->cash_account_id
                        && BigDecimal::of((string) $candidate->signed_amount)->abs()->compareTo(BigDecimal::of((string) $original->signed_amount)->abs()) === 0) {
                        $link = $candidate;
                        unset($unlinked[$i]);
                        break;
                    }
                }
                $original->update([
                    'posting_status' => CashAccountMovement::STATUS_REVERSED,
                    'reversal_id' => $link?->getKey(),
                ]);
            }

            foreach ($payment->allocations()->where('status', PaymentAllocation::STATUS_ACTIVE)->get() as $allocation) {
                $reversalAllocation = $reversal->allocations()->create([
                    'allocatable_type' => $allocation->allocatable_type,
                    'allocatable_id' => $allocation->allocatable_id,
                    'allocated_amount' => $allocation->allocated_amount,
                    'status' => PaymentAllocation::STATUS_REVERSED,
                ]);

                $allocation->update([
                    'status' => PaymentAllocation::STATUS_REVERSED,
                    'reversed_by_id' => $reversalAllocation->getKey(),
                ]);
            }

            $payment->update([
                'status' => Payment::STATUS_REVERSED,
                'reversed_by_id' => $reversal->getKey(),
            ]);

            AuditLogger::record('payments.reversed', $payment, [
                'reversal_document_number' => $reversal->document_number,
            ], $actor, (int) $business->getKey());

            return $reversal;
        });
    }
}
