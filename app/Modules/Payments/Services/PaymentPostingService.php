<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Accounting\Support\PostingMatrix;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Fx\Services\RealizedFxService;
use App\Modules\Fx\Support\CurrencyConverter;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Tax\Models\WithholdingDeduction;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Posts a payment's journal (F5.6). One journal per payment, with
 * N lines: one per split account plus the counter lines (receivables
 * for the allocated part, advances for the unapplied part). The roles
 * come from the F4.8 matrix rows — never hardcoded account ids.
 * A receipt from a supplier is refused here: the supplier-refund
 * receipt arrives with F7.5 purchase returns.
 */
final class PaymentPostingService
{
    /** @var array<string, string> Cash-account type → matrix method key. */
    private const METHOD_FOR_ACCOUNT_TYPE = [
        CashAccount::TYPE_CASHBOX => 'cash',
        CashAccount::TYPE_BANK => 'bank',
        CashAccount::TYPE_INSTAPAY => 'instapay',
        CashAccount::TYPE_VODAFONE_CASH => 'vodafone_cash',
        CashAccount::TYPE_WALLET => 'wallet',
        CashAccount::TYPE_CARD_CLEARING => 'card_clearing',
    ];

    /** The matrix method key for a cash account's type (F5.8 reuses it). */
    public static function methodKeyFor(CashAccount $account): string
    {
        $key = self::METHOD_FOR_ACCOUNT_TYPE[$account->type] ?? null;

        if ($key === null) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('payments.method_unsupported'),
            ]);
        }

        return $key;
    }

    public function movementFor(Payment $payment): string
    {
        return match ([$payment->payment_type, $payment->party_type]) {
            [Payment::TYPE_RECEIPT, 'customer'] => 'customer_receipt',
            [Payment::TYPE_PAYMENT, 'supplier'] => 'supplier_payment',
            [Payment::TYPE_PAYMENT, 'customer'] => 'refund',
            [Payment::TYPE_PAYMENT, null] => 'expense',
            default => throw ValidationException::withMessages([
                'payment_type' => trans('payments.movement_unsupported'),
            ]),
        };
    }

    public function postForPayment(Business $business, Payment $payment, User $actor, CarbonImmutable $at, ?WithholdingDeduction $deduction = null): JournalEntry
    {
        $movement = $this->movementFor($payment);

        $journal = app(MatrixPostingService::class)->postMultiLine(
            $business,
            $this->linesFor($business, $payment, $movement, $deduction),
            $payment->currency,
            $payment->exchange_rate,
            $at,
            'payment',
            (int) $payment->getKey(),
            $payment->document_number,
            $actor,
            $payment->branch_id,
        );

        // F14.3: the realized FX on the settled foreign portion
        // posts as its own journal, in the same transaction.
        app(RealizedFxService::class)->postForPayment($business, $payment, $actor, $at);

        return $journal;
    }

    /** Cash-role names: the roles whose account a payment moves money in or out of. */
    private const CASH_ROLES = [
        'cashbox',
        'bank_account',
        'instapay',
        'vodafone_cash',
        'wallet',
        'card_clearing',
        'custody_account',
    ];

    /**
     * Posts the reversal journal (E5.10): the original payment's lines
     * with every side flipped — a reversal is an undo, not a refund.
     * Deriving the movement from the reversal's own (opposite) type
     * would post the wrong accounts.
     *
     * The cash legs take their account from the ORIGINAL journal, so a
     * later remapping of a cash role cannot move the money out of a
     * different account than the one it came in through. The control
     * legs (receivables / payables / advances) follow the payment's
     * current allocation state: when the invoice a receipt settled was
     * cancelled, the paid amount was reclassified into customer
     * advances, so the reversal has to clear advances, not receivables.
     */
    public function postReversalForPayment(Business $business, Payment $original, Payment $reversal, User $actor, CarbonImmutable $at): JournalEntry
    {
        $movement = $this->movementFor($original);

        $flipped = array_map(fn (array $line) => [
            'role' => $line['role'],
            'side' => $line['side'] === 'debit' ? 'credit' : 'debit',
            'amount' => $line['amount'],
        ], $this->linesFor($business, $original, $movement, $original->withholdingDeduction));

        $journal = app(PostingService::class)->post(
            $business,
            'payment',
            (int) $reversal->getKey(),
            $reversal->document_number,
            $reversal->currency,
            $reversal->exchange_rate,
            $at,
            $this->reversalLines($business, $original, $movement, $flipped),
            $reversal->branch_id,
            $actor,
        );

        // F14.3: the reversal flips the original's realized FX
        // journal too — the allocations are still active here.
        app(RealizedFxService::class)->reverseForPayment($business, $original, $reversal, $actor, $at);

        return $journal;
    }

    /**
     * Turns the flipped role lines into engine lines, resolving each
     * cash leg to the account the original journal actually used.
     *
     * @param  array<int, array{role: string, side: string, amount: string}>  $flipped
     * @return array<int, array{gl_account_id: int, debit: string, credit: string, party_id: int|null, party_type: string|null}>
     */
    private function reversalLines(Business $business, Payment $original, string $movement, array $flipped): array
    {
        $originalEntry = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'payment')
            ->where('source_id', (int) $original->getKey())
            ->with('lines')
            ->first();

        // The original's cash legs sit on the movement's cash side:
        // the debit side of a receipt, the credit side of a payment out.
        $cashSide = $movement === 'customer_receipt' ? 'debit' : 'credit';

        /** @var array<int, JournalEntryLine> $candidates */
        $candidates = $originalEntry === null
            ? []
            : $originalEntry->lines
                ->filter(fn (JournalEntryLine $line): bool => BigDecimal::of((string) $line->{$cashSide})->isPositive())
                ->values()
                ->all();

        // A line already on a currently mapped cash account is the
        // likeliest cash leg; the amount match alone can also pick up a
        // withholding leg of the same amount, which is not cash.
        $cashAccounts = [];

        foreach (self::CASH_ROLES as $role) {
            $account = AccountMappingResolver::accountFor($business, $role);

            if ($account !== null) {
                $cashAccounts[(int) $account->getKey()] = true;
            }
        }

        // م5: anchor each cash leg to the ORIGINAL cash movement
        // (by movement row, in split order) instead of guessing by
        // amount: two equal splits into different accounts (bank
        // vs InstaPay) must reverse out of their own GL accounts.
        $originalMovements = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'payment')
            ->where('source_id', (string) $original->getKey())
            ->orderBy('id')
            ->get();
        $movementBySplit = [];
        $usedMovements = [];
        foreach ($original->splits as $split) {
            foreach ($originalMovements as $movementRow) {
                if (isset($usedMovements[$movementRow->getKey()])) {
                    continue;
                }
                if ((int) $movementRow->cash_account_id === (int) $split->cash_account_id
                    && BigDecimal::of((string) $movementRow->signed_amount)->abs()->compareTo(BigDecimal::of((string) $split->amount)) === 0) {
                    $usedMovements[$movementRow->getKey()] = true;
                    $movementBySplit[] = $movementRow;
                    break;
                }
            }
        }
        $cashLegIndex = 0;

        $engineLines = [];
        $debits = BigDecimal::zero();
        $credits = BigDecimal::zero();

        foreach ($flipped as $line) {
            $amount = BigDecimal::of($line['amount'])->toScale(4, RoundingMode::HalfUp);
            $accountId = null;
            $partyId = null;
            $partyType = null;

            if (in_array($line['role'], self::CASH_ROLES, true) && $candidates !== []) {
                $match = null;

                // Expected GL account for THIS leg: the role's
                // mapped account (the movement's account type gave
                // the role). Prefer it, then any mapped cash
                // account, then any amount match (legacy rows).
                $expectedAccount = AccountMappingResolver::accountFor($business, $line['role']);
                $expectedId = $expectedAccount === null ? null : (int) $expectedAccount->getKey();
                $movementRow = $movementBySplit[$cashLegIndex] ?? null;
                if ($movementRow !== null) {
                    $movementAccount = CashAccount::query()->where('business_id', $business->getKey())->find($movementRow->cash_account_id);
                    if ($movementAccount !== null) {
                        $roleForMovement = self::METHOD_FOR_ACCOUNT_TYPE[$movementAccount->type] ?? null;
                        // method key -> cash role names differ for
                        // cashbox/bank; map through the matrix row.
                        $row = $roleForMovement === null ? null : PostingMatrix::row($movement, $roleForMovement);
                        if ($row !== null) {
                            $movementRole = $movement === 'customer_receipt' ? (string) $row['debit'] : (string) $row['credit'];
                            $movementGl = AccountMappingResolver::accountFor($business, $movementRole);
                            $expectedId = $movementGl === null ? $expectedId : (int) $movementGl->getKey();
                        }
                    }
                }
                $cashLegIndex++;

                foreach ([0, 1, 2] as $preference) {
                    foreach ($candidates as $index => $candidate) {
                        $value = BigDecimal::of((string) $candidate->debit)
                            ->plus(BigDecimal::of((string) $candidate->credit));

                        if ($value->compareTo($amount) !== 0) {
                            continue;
                        }

                        if ($preference === 0 && (int) $candidate->gl_account_id !== $expectedId) {
                            continue;
                        }

                        if ($preference === 1 && ! isset($cashAccounts[(int) $candidate->gl_account_id])) {
                            continue;
                        }

                        $match = [$index, $candidate];
                        break 2;
                    }
                }

                if ($match !== null) {
                    [$index, $candidate] = $match;
                    $accountId = (int) $candidate->gl_account_id;
                    $partyId = $candidate->party_id === null ? null : (int) $candidate->party_id;
                    $partyType = $candidate->party_type;
                    unset($candidates[$index]);
                }
            }

            // م5: control legs carry the party so the customer /
            // supplier subledger sees the reversal.
            if ($partyId === null && in_array($line['role'], ['receivables', 'payables', 'customer_advances', 'supplier_advances'], true) && $original->party_id !== null) {
                $partyId = (int) $original->party_id;
                $partyType = $original->party_type;
            }

            if ($accountId === null) {
                $account = AccountMappingResolver::accountFor($business, $line['role']);

                if ($account === null) {
                    throw ValidationException::withMessages([
                        'movement' => trans('accounting.opening_unmapped_role', ['role' => $line['role']]),
                    ]);
                }

                $accountId = (int) $account->getKey();
            }

            if ($line['side'] === 'debit') {
                $debits = $debits->plus($amount);
                $engineLines[] = [
                    'gl_account_id' => $accountId,
                    'debit' => (string) $amount,
                    'credit' => '0.0000',
                    'party_id' => $partyId,
                    'party_type' => $partyType,
                ];
            } else {
                $credits = $credits->plus($amount);
                $engineLines[] = [
                    'gl_account_id' => $accountId,
                    'debit' => '0.0000',
                    'credit' => (string) $amount,
                    'party_id' => $partyId,
                    'party_type' => $partyType,
                ];
            }
        }

        if ($debits->compareTo($credits) !== 0) {
            throw ValidationException::withMessages([
                'lines' => trans('accounting.matrix_lines_unbalanced'),
            ]);
        }

        return $engineLines;
    }

    /**
     * @return array<int, array{role: string, side: string, amount: string}>
     */
    public function linesFor(Business $business, Payment $payment, string $movement, ?WithholdingDeduction $deduction = null): array
    {
        $payment->loadMissing(['splits.account', 'splits.method']);

        // F14.2: the allocated part is measured in the payment
        // currency. Same-currency allocations pass through; a
        // foreign document settled by a base-currency payment
        // converts at the rate in force on the payment date
        // (the immutable rate history, so the value is
        // deterministic — a reversal flips these same lines).
        $allocated = BigDecimal::zero();

        foreach ($payment->allocations()->where('status', PaymentAllocation::STATUS_ACTIVE)->get() as $allocation) {
            $document = AllocatableDocumentRegistry::resolve($business, $allocation->allocatable_type, $allocation->allocatable_id);

            if ($document === null) {
                continue;
            }

            $allocated = $allocated->plus($this->allocationInPaymentCurrency(
                $business,
                $payment,
                $document['currency'],
                (string) $allocation->allocated_amount,
            ));
        }

        $allocated = (string) $allocated->toScale(4, RoundingMode::HalfUp);
        $unapplied = (string) BigDecimal::of($payment->total_amount)->minus(BigDecimal::of($allocated))->toScale(4);

        if (($movement === 'refund' || $movement === 'expense') && BigDecimal::of($allocated)->isPositive()) {
            throw ValidationException::withMessages([
                'allocations' => trans('payments.allocations_not_supported'),
            ]);
        }

        $lines = [];

        foreach ($payment->splits as $split) {
            $methodKey = self::METHOD_FOR_ACCOUNT_TYPE[$split->account->type] ?? null;

            if ($methodKey === null) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.account_type_unsupported', ['type' => $split->account->type]),
                ]);
            }

            $row = PostingMatrix::row($movement, $methodKey);

            if ($row === null) {
                throw ValidationException::withMessages([
                    'splits' => trans('accounting.matrix_unknown_movement', ['movement' => $movement]),
                ]);
            }

            // The cash role of the split: the debit side of a receipt
            // row, the credit side of a payment-out row.
            $cashRole = $movement === 'customer_receipt' ? (string) $row['debit'] : (string) $row['credit'];

            $lines[] = [
                'role' => $cashRole,
                'side' => $movement === 'customer_receipt' ? 'debit' : 'credit',
                'amount' => (string) BigDecimal::of($split->amount)->toScale(4),
            ];
        }

        if ($deduction !== null) {
            // F13.2: the withheld part never moves cash — it is
            // a liability to the ETA (a supplier payment) or a
            // tax credit (a customer receipt). The cash splits
            // already carry the net amount, so the journal
            // balances: Dr payables (full) = Cr cash (net) + Cr
            // withholding; Dr cash (net) + Dr withholding =
            // Cr receivables (full).
            $lines[] = [
                'role' => $deduction->direction === WithholdingDeduction::DIRECTION_PAYABLE
                    ? 'withholding_tax_payable'
                    : 'withholding_tax_receivable',
                'side' => $deduction->direction === WithholdingDeduction::DIRECTION_PAYABLE ? 'credit' : 'debit',
                'amount' => (string) BigDecimal::of($deduction->withheld_amount)->toScale(4),
            ];
        }

        if ($movement === 'customer_receipt') {
            if (BigDecimal::of($allocated)->isPositive()) {
                $lines[] = ['role' => 'receivables', 'side' => 'credit', 'amount' => $allocated];
            }

            if (BigDecimal::of($unapplied)->isPositive()) {
                $lines[] = ['role' => 'customer_advances', 'side' => 'credit', 'amount' => $unapplied];
            }
        } elseif ($movement === 'supplier_payment') {
            if (BigDecimal::of($allocated)->isPositive()) {
                $lines[] = ['role' => 'payables', 'side' => 'debit', 'amount' => $allocated];
            }

            if (BigDecimal::of($unapplied)->isPositive()) {
                $lines[] = ['role' => 'supplier_advances', 'side' => 'debit', 'amount' => $unapplied];
            }
        } elseif ($movement === 'refund') {
            // A credit refund has no splits: the whole amount is
            // Dr sales_returns / Cr customer advances — a real
            // journal, no fake cash outflow (E5.7).
            if ($payment->splits->isEmpty()) {
                $lines[] = ['role' => 'sales_returns', 'side' => 'debit', 'amount' => (string) BigDecimal::of($payment->total_amount)->toScale(4)];
                $lines[] = ['role' => 'customer_advances', 'side' => 'credit', 'amount' => (string) BigDecimal::of($payment->total_amount)->toScale(4)];
            } else {
                $lines[] = ['role' => 'sales_returns', 'side' => 'debit', 'amount' => (string) BigDecimal::of($payment->total_amount)->toScale(4)];
            }
        } elseif ($movement === 'expense') {
            $lines[] = ['role' => 'expenses', 'side' => 'debit', 'amount' => (string) BigDecimal::of($payment->total_amount)->toScale(4)];
        }

        return $lines;
    }

    /**
     * One allocation expressed in the payment currency, at the rate
     * in force on the payment date (F14.2 — the mirror of
     * `RecordPaymentAction::allocationInPaymentCurrency`). Same
     * currency passes through; a foreign document against a
     * base-currency payment converts at the payment date's rate.
     * Foreign <-> foreign cannot be recorded (the guard refuses
     * it), so it is refused here too rather than converted.
     */
    private function allocationInPaymentCurrency(Business $business, Payment $payment, string $documentCurrency, string $amount): BigDecimal
    {
        if ($documentCurrency === $payment->currency) {
            return BigDecimal::of($amount);
        }

        if ($payment->currency !== $business->base_currency) {
            throw ValidationException::withMessages([
                'allocations' => trans('payments.allocation_cross_currency_foreign'),
            ]);
        }

        return BigDecimal::of(app(CurrencyConverter::class)->toBase(
            $business,
            $documentCurrency,
            $amount,
            CarbonImmutable::instance($payment->created_at),
        ));
    }
}
