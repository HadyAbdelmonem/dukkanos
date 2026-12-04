<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Models\ChequeAllocation;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Runs one cheque lifecycle transition (F9.5, E9.8). Every
 * transition first checks the current status is in its
 * allowed-from set — a duplicate or out-of-order transition
 * is refused with 422 — then posts its journal (or none, for
 * the deposit: the money has not moved) in the same
 * transaction as the status change. All journals date to the
 * transition date, never backdated.
 *
 * - deposit (in_hand): status only; the deposit bank account
 *   is chosen here.
 * - collect (deposited): Dr bank 1120 / Cr 1430 + a
 *   `cheque_collection` movement IN to the deposit account.
 * - bounce (deposited): Dr receivables / Cr 1430 — the receipt
 *   is reversed, the receivable restored, the sales allocations
 *   reversed; an optional fee posts Dr expenses / Cr bank +
 *   a `bank_fee` movement OUT.
 * - return (in_hand, deposited): Dr receivables / Cr 1430 —
 *   the cheque goes back to the customer; allocations reversed.
 * - endorse (in_hand): Dr payables / Cr 1430 — the cheque goes
 *   to a supplier, with purchase allocations created here.
 * - cancel (in_hand received / issued): the receipt/issue is
 *   reversed; allocations reversed.
 * - clear (issued): Dr 2300 / Cr bank 1120 + a `cheque_payment`
 *   movement OUT of the issuing bank account.
 *
 * @param array{
 *   deposit_account_id?: int|null,
 *   supplier_id?: int|null,
 *   allocations?: array<int, array{invoice_id: int, amount: string}>,
 *   fee_amount?: string|null,
 *   reason?: string|null
 * } $data
 */
final class TransitionChequeAction extends Action
{
    public const TRANSITIONS = ['deposit', 'collect', 'bounce', 'return', 'endorse', 'cancel', 'clear'];

    protected function handle(mixed ...$args): Cheque
    {
        /** @var Business $business */
        /** @var Cheque $cheque */
        /** @var string $transition */
        /** @var array{deposit_account_id?: int|null, supplier_id?: int|null, allocations?: array<int, array{invoice_id: int, amount: string}>, fee_amount?: string|null, reason?: string|null} $data */
        /** @var User $actor */
        [$business, $cheque, $transition, $data, $actor] = $args;

        if ((int) $cheque->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'cheque' => trans('cheques.record_foreign'),
            ]);
        }

        if (! in_array($transition, self::TRANSITIONS, true)) {
            throw ValidationException::withMessages([
                'transition' => trans('cheques.transition_invalid'),
            ]);
        }

        return DB::transaction(function () use ($business, $cheque, $transition, $data, $actor): Cheque {
            $now = CarbonImmutable::now();

            $fresh = match ($transition) {
                'deposit' => $this->deposit($business, $cheque, $data, $actor, $now),
                'collect' => $this->collect($business, $cheque, $actor, $now),
                'bounce' => $this->bounce($business, $cheque, $data, $actor, $now),
                'return' => $this->returnCheque($business, $cheque, $data, $actor, $now),
                'endorse' => $this->endorse($business, $cheque, $data, $actor, $now),
                'cancel' => $this->cancel($business, $cheque, $data, $actor, $now),
                'clear' => $this->clear($business, $cheque, $actor, $now),
            };

            AuditLogger::record('cheques.transition', $fresh->fresh(), [
                'document_number' => $cheque->document_number,
                'transition' => $transition,
                'from_status' => $cheque->status,
                'to_status' => $fresh->status,
                'reason' => $data['reason'] ?? null,
            ], $actor, (int) $business->getKey());

            return $fresh->fresh();
        });
    }

    /** @param array<int, string> $allowed */
    private function assertStatus(Cheque $cheque, array $allowed, string $transition): void
    {
        if (! in_array($cheque->status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => trans('cheques.transition_not_allowed', ['transition' => $transition]),
            ]);
        }
    }

    private function assertReason(?string $reason): void
    {
        if ($reason === null || trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => trans('cheques.reason_required'),
            ]);
        }
    }

    /** @param array{deposit_account_id?: int|null, supplier_id?: int|null, allocations?: array<int, array{invoice_id: int, amount: string}>, fee_amount?: string|null, reason?: string|null} $data */
    private function deposit(Business $business, Cheque $cheque, array $data, User $actor, CarbonImmutable $now): Cheque
    {
        $this->assertStatus($cheque, [Cheque::STATUS_IN_HAND], 'deposit');

        if (! $cheque->isReceived()) {
            throw ValidationException::withMessages([
                'direction' => trans('cheques.transition_direction'),
            ]);
        }

        $account = CashAccount::query()
            ->where('business_id', (int) $business->getKey())
            ->where('id', (int) ($data['deposit_account_id'] ?? 0))
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'deposit_account_id' => trans('cheques.deposit_account_foreign'),
            ]);
        }

        if ($account->type !== CashAccount::TYPE_BANK
            || $account->status !== CashAccount::STATUS_ACTIVE
            || $account->currency !== $business->base_currency
        ) {
            throw ValidationException::withMessages([
                'deposit_account_id' => trans('cheques.deposit_account_invalid'),
            ]);
        }

        // Status only: the money has not moved, so no journal
        // and no movement — 1430 still holds the cheque.
        $cheque->update([
            'status' => Cheque::STATUS_DEPOSITED,
            'deposit_account_id' => $account->getKey(),
            'deposited_at' => $now,
        ]);

        return $cheque->fresh();
    }

    private function collect(Business $business, Cheque $cheque, User $actor, CarbonImmutable $now): Cheque
    {
        $this->assertStatus($cheque, [Cheque::STATUS_DEPOSITED], 'collect');

        $account = $cheque->depositAccount;

        if ($account === null) {
            throw ValidationException::withMessages([
                'status' => trans('cheques.deposit_account_missing'),
            ]);
        }

        $journal = $this->postMatrix($business, $cheque, 'cheque_cleared', 'cheque_collect', $now, $actor);

        app(RecordCashMovementAction::class)(
            $business, $account, CashAccountMovement::DIRECTION_IN,
            (string) $cheque->amount, $account->currency, 'cheque_collection',
            'cheque', $cheque->getKey(), $cheque->document_number,
            ['transaction_at' => $now], $actor,
        );

        $cheque->update([
            'status' => Cheque::STATUS_COLLECTED,
            'collected_at' => $now,
            'settlement_journal_entry_id' => $journal->getKey(),
        ]);

        return $cheque->fresh();
    }

    /** @param array{deposit_account_id?: int|null, supplier_id?: int|null, allocations?: array<int, array{invoice_id: int, amount: string}>, fee_amount?: string|null, reason?: string|null} $data */
    private function bounce(Business $business, Cheque $cheque, array $data, User $actor, CarbonImmutable $now): Cheque
    {
        $this->assertStatus($cheque, [Cheque::STATUS_DEPOSITED], 'bounce');
        $this->assertReason($data['reason'] ?? null);

        $journal = $this->postMatrix($business, $cheque, 'cheque_bounced', 'cheque_bounce', $now, $actor);
        $this->reverseAllocations($cheque);

        $feeJournal = null;
        $fee = BigDecimal::of((string) ($data['fee_amount'] ?? '0'));

        if ($fee->isPositive()) {
            $account = $cheque->depositAccount;

            if ($account === null) {
                throw ValidationException::withMessages([
                    'status' => trans('cheques.deposit_account_missing'),
                ]);
            }

            // The bank charge the shop bears: Dr expenses / Cr
            // bank, plus the cash movement out of the bank.
            $feeJournal = app(MatrixPostingService::class)->post(
                $business, 'fee', 'bank', null,
                (string) $fee->toScale(4), $account->currency, '1', $now,
                'cheque_fee', (int) $cheque->getKey(),
                $cheque->document_number, $actor, $cheque->branch_id,
            );

            app(RecordCashMovementAction::class)(
                $business, $account, CashAccountMovement::DIRECTION_OUT,
                (string) $fee->toScale(4), $account->currency, 'bank_fee',
                'cheque', $cheque->getKey(), $cheque->document_number,
                ['transaction_at' => $now], $actor,
            );
        }

        $cheque->update([
            'status' => Cheque::STATUS_BOUNCED,
            'bounced_at' => $now,
            'bounce_fee_amount' => (string) $fee->toScale(4),
            'settlement_journal_entry_id' => $journal->getKey(),
            'fee_journal_entry_id' => $feeJournal?->getKey(),
        ]);

        return $cheque->fresh();
    }

    /** @param array{deposit_account_id?: int|null, supplier_id?: int|null, allocations?: array<int, array{invoice_id: int, amount: string}>, fee_amount?: string|null, reason?: string|null} $data */
    private function returnCheque(Business $business, Cheque $cheque, array $data, User $actor, CarbonImmutable $now): Cheque
    {
        $this->assertStatus($cheque, [Cheque::STATUS_IN_HAND, Cheque::STATUS_DEPOSITED], 'return');
        $this->assertReason($data['reason'] ?? null);

        $journal = $this->postMatrix($business, $cheque, 'cheque_returned', 'cheque_return', $now, $actor);
        $this->reverseAllocations($cheque);

        $cheque->update([
            'status' => Cheque::STATUS_RETURNED,
            'returned_at' => $now,
            'settlement_journal_entry_id' => $journal->getKey(),
        ]);

        return $cheque->fresh();
    }

    /** @param array{deposit_account_id?: int|null, supplier_id?: int|null, allocations?: array<int, array{invoice_id: int, amount: string}>, fee_amount?: string|null, reason?: string|null} $data */
    private function endorse(Business $business, Cheque $cheque, array $data, User $actor, CarbonImmutable $now): Cheque
    {
        $this->assertStatus($cheque, [Cheque::STATUS_IN_HAND], 'endorse');

        if (! $cheque->isReceived()) {
            throw ValidationException::withMessages([
                'direction' => trans('cheques.transition_direction'),
            ]);
        }

        $supplier = Supplier::query()
            ->where('business_id', (int) $business->getKey())
            ->where('id', (int) ($data['supplier_id'] ?? 0))
            ->first();

        if ($supplier === null) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('cheques.supplier_foreign'),
            ]);
        }

        // The purchase allocations are created here, at the
        // moment the cheque changes hands — the supplier
        // settles when the cheque does. The sales allocations
        // STAY active: the customer did pay (with the cheque).
        $allocations = $this->resolvePurchaseAllocations(
            $business, $supplier, $data['allocations'] ?? [], BigDecimal::of((string) $cheque->amount),
        );

        $journal = $this->postMatrix($business, $cheque, 'cheque_endorsed', 'cheque_endorse', $now, $actor);

        foreach ($allocations as $allocation) {
            $cheque->allocations()->create([
                'allocatable_type' => 'purchase_invoice',
                'allocatable_id' => (string) $allocation['invoice_id'],
                'allocated_amount' => (string) $allocation['amount']->toScale(4),
                'status' => ChequeAllocation::STATUS_ACTIVE,
            ]);
        }

        $cheque->update([
            'status' => Cheque::STATUS_ENDORSED,
            'endorsed_to_supplier_id' => $supplier->getKey(),
            'endorsed_at' => $now,
            'settlement_journal_entry_id' => $journal->getKey(),
        ]);

        return $cheque->fresh();
    }

    /** @param array{deposit_account_id?: int|null, supplier_id?: int|null, allocations?: array<int, array{invoice_id: int, amount: string}>, fee_amount?: string|null, reason?: string|null} $data */
    private function cancel(Business $business, Cheque $cheque, array $data, User $actor, CarbonImmutable $now): Cheque
    {
        if ($cheque->isReceived()) {
            $this->assertStatus($cheque, [Cheque::STATUS_IN_HAND], 'cancel');
            $movement = 'cheque_cancelled';
            $sourceType = 'cheque_cancel_received';
        } else {
            $this->assertStatus($cheque, [Cheque::STATUS_ISSUED], 'cancel');
            $movement = 'cheque_payable_cancelled';
            $sourceType = 'cheque_cancel_issued';
        }

        $this->assertReason($data['reason'] ?? null);

        $journal = $this->postMatrix($business, $cheque, $movement, $sourceType, $now, $actor);
        $this->reverseAllocations($cheque);

        $cheque->update([
            'status' => Cheque::STATUS_CANCELLED,
            'cancelled_at' => $now,
            'settlement_journal_entry_id' => $journal->getKey(),
        ]);

        return $cheque->fresh();
    }

    private function clear(Business $business, Cheque $cheque, User $actor, CarbonImmutable $now): Cheque
    {
        $this->assertStatus($cheque, [Cheque::STATUS_ISSUED], 'clear');

        if (! $cheque->isIssued()) {
            throw ValidationException::withMessages([
                'direction' => trans('cheques.transition_direction'),
            ]);
        }

        $account = $cheque->issuedFromAccount;

        if ($account === null) {
            throw ValidationException::withMessages([
                'status' => trans('cheques.issued_from_account_missing'),
            ]);
        }

        $journal = $this->postMatrix($business, $cheque, 'cheque_payable_cleared', 'cheque_clear', $now, $actor);

        app(RecordCashMovementAction::class)(
            $business, $account, CashAccountMovement::DIRECTION_OUT,
            (string) $cheque->amount, $account->currency, 'cheque_payment',
            'cheque', $cheque->getKey(), $cheque->document_number,
            ['transaction_at' => $now], $actor,
        );

        $cheque->update([
            'status' => Cheque::STATUS_CLEARED,
            'cleared_at' => $now,
            'settlement_journal_entry_id' => $journal->getKey(),
        ]);

        return $cheque->fresh();
    }

    /**
     * Posts one transition journal. The source type is the
     * transition's own name, never `cheque`: the posting engine
     * is idempotent per source + payload hash, so a second
     * journal on the same source with different legs would be
     * refused as "already posted with different content" (the
     * F9.3/F9.4 pattern — accrual `expense` vs cancel
     * `expense_cancel`, record `owner_transaction` vs reverse
     * `owner_transaction_reverse`).
     */
    private function postMatrix(Business $business, Cheque $cheque, string $movement, string $sourceType, CarbonImmutable $at, User $actor): JournalEntry
    {
        return app(MatrixPostingService::class)->post(
            $business, $movement, null, null,
            (string) $cheque->amount, $cheque->currency, '1', $at,
            $sourceType, (int) $cheque->getKey(),
            $cheque->document_number, $actor, $cheque->branch_id,
        );
    }

    /** A bounce/return/cancel un-settles the invoices: the allocations are reversed, never deleted. */
    private function reverseAllocations(Cheque $cheque): void
    {
        $cheque->allocations()
            ->where('status', ChequeAllocation::STATUS_ACTIVE)
            ->update(['status' => ChequeAllocation::STATUS_REVERSED]);
    }

    /**
     * Validates purchase allocations for an endorsement: each
     * invoice belongs to the supplier, is POSTED, and the
     * allocated amount does not exceed its outstanding; the
     * total does not exceed the cheque amount.
     *
     * @param  array<int, array{invoice_id: int, amount: string}>  $requested
     * @return array<int, array{invoice_id: int, amount: BigDecimal}>
     */
    private function resolvePurchaseAllocations(Business $business, Supplier $supplier, array $requested, BigDecimal $chequeAmount): array
    {
        $resolved = [];
        $total = BigDecimal::zero();

        foreach ($requested as $allocation) {
            $invoiceId = (int) $allocation['invoice_id'];
            $allocated = BigDecimal::of((string) $allocation['amount']);

            if (! $allocated->isPositive()) {
                throw ValidationException::withMessages([
                    'allocations' => trans('cheques.allocation_amount_positive'),
                ]);
            }

            $invoice = PurchaseInvoice::query()
                ->where('business_id', (int) $business->getKey())
                ->where('id', $invoiceId)
                ->first();

            if ($invoice === null || (int) $invoice->supplier_id !== (int) $supplier->getKey()) {
                throw ValidationException::withMessages([
                    'allocations' => trans('cheques.allocation_invoice_foreign'),
                ]);
            }

            if ($invoice->status !== PurchaseInvoice::STATUS_POSTED) {
                throw ValidationException::withMessages([
                    'allocations' => trans('cheques.allocation_invoice_not_posted'),
                ]);
            }

            if ($allocated->isGreaterThan(BigDecimal::of($invoice->outstandingAmount()))) {
                throw ValidationException::withMessages([
                    'allocations' => trans('cheques.allocation_exceeds_outstanding'),
                ]);
            }

            $total = $total->plus($allocated);
            $resolved[] = ['invoice_id' => $invoiceId, 'amount' => $allocated];
        }

        if ($total->isGreaterThan($chequeAmount)) {
            throw ValidationException::withMessages([
                'allocations' => trans('cheques.allocation_exceeds_cheque'),
            ]);
        }

        return $resolved;
    }
}
