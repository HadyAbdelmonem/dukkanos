<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Accounting\Support\PostingMatrix;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Tax\Models\WithholdingDeduction;
use Brick\Math\BigDecimal;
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

        return app(MatrixPostingService::class)->postMultiLine(
            $business,
            $this->linesFor($payment, $movement, $deduction),
            $payment->currency,
            $payment->exchange_rate,
            $at,
            'payment',
            (int) $payment->getKey(),
            $payment->document_number,
            $actor,
            $payment->branch_id,
        );
    }

    /**
     * Posts the reversal journal (E5.10): the original payment's lines
     * with every side flipped — a reversal is an undo, not a refund.
     * Deriving the movement from the reversal's own (opposite) type
     * would post the wrong accounts.
     */
    public function postReversalForPayment(Business $business, Payment $original, Payment $reversal, User $actor, CarbonImmutable $at): JournalEntry
    {
        $movement = $this->movementFor($original);

        $flipped = array_map(fn (array $line) => [
            'role' => $line['role'],
            'side' => $line['side'] === 'debit' ? 'credit' : 'debit',
            'amount' => $line['amount'],
        ], $this->linesFor($original, $movement, $original->withholdingDeduction));

        return app(MatrixPostingService::class)->postMultiLine(
            $business,
            $flipped,
            $reversal->currency,
            $reversal->exchange_rate,
            $at,
            'payment',
            (int) $reversal->getKey(),
            $reversal->document_number,
            $actor,
            $reversal->branch_id,
        );
    }

    /**
     * @return array<int, array{role: string, side: string, amount: string}>
     */
    public function linesFor(Payment $payment, string $movement, ?WithholdingDeduction $deduction = null): array
    {
        $payment->loadMissing(['splits.account', 'splits.method']);

        $allocated = (string) $payment->allocations()->where('status', PaymentAllocation::STATUS_ACTIVE)->sum('allocated_amount');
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
}
