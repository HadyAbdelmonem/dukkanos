<?php

declare(strict_types=1);

namespace App\Modules\Fx\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Fx\Support\CurrencyConverter;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Realized FX gain/loss at settlement (F14.3, E14.3).
 *
 * A foreign invoice is recorded in the GL at its stored rate; a
 * payment settles it at the payment-date rate. The difference on
 * the settled portion only is realized FX, posted as its own
 * journal (source_type `fx_realized`, source_id = the payment id)
 * in the base currency, right after the payment journal, in the
 * same transaction. After the entry, the payable/receivable GL for
 * the settled portion equals the remaining outstanding at the
 * document rate.
 *
 * The reversal flips the original's realized lines exactly — it
 * recomputes from the original's still-active allocations (the
 * reversal posts before the allocations are marked reversed) and
 * never re-prices at the reversal date's rate.
 */
final class RealizedFxService
{
    /**
     * Post the realized FX journal for a payment, or null when the
     * payment settles nothing foreign (or the difference is zero).
     */
    public function postForPayment(Business $business, Payment $payment, User $actor, CarbonImmutable $at): ?JournalEntry
    {
        $lines = $this->realizedLines($business, $payment);

        if ($lines === []) {
            return null;
        }

        return app(MatrixPostingService::class)->postMultiLine(
            $business,
            $lines,
            $business->base_currency,
            '1.0000',
            $at,
            'fx_realized',
            (int) $payment->getKey(),
            $payment->document_number,
            $actor,
            $payment->branch_id,
        );
    }

    /**
     * Post the reversal of the original payment's realized FX
     * journal, or null when the original had none.
     */
    public function reverseForPayment(Business $business, Payment $original, Payment $reversal, User $actor, CarbonImmutable $at): ?JournalEntry
    {
        $lines = $this->realizedLines($business, $original);

        if ($lines === []) {
            return null;
        }

        $flipped = array_map(fn (array $line) => [
            'role' => $line['role'],
            'side' => $line['side'] === 'debit' ? 'credit' : 'debit',
            'amount' => $line['amount'],
        ], $lines);

        return app(MatrixPostingService::class)->postMultiLine(
            $business,
            $flipped,
            $business->base_currency,
            '1.0000',
            $at,
            'fx_realized',
            (int) $reversal->getKey(),
            $reversal->document_number,
            $actor,
            $reversal->branch_id,
        );
    }

    /**
     * The realized FX role lines for a payment, aggregated per
     * (counter role, gain/loss) pair.
     *
     * @return array<int, array{role: string, side: string, amount: string}>
     */
    private function realizedLines(Business $business, Payment $payment): array
    {
        $baseCurrency = $business->base_currency;
        $paymentDate = CarbonImmutable::instance($payment->created_at);

        // Per counter role: the loss (Dr fx_loss) and gain (Cr fx_gain)
        // totals. Payables and receivables are kept apart so each leg
        // balances on its own.
        $payablesLoss = BigDecimal::zero();
        $payablesGain = BigDecimal::zero();
        $receivablesLoss = BigDecimal::zero();
        $receivablesGain = BigDecimal::zero();

        foreach ($payment->allocations()->where('status', PaymentAllocation::STATUS_ACTIVE)->get() as $allocation) {
            $document = AllocatableDocumentRegistry::resolve($business, $allocation->allocatable_type, $allocation->allocatable_id);

            if ($document === null) {
                continue;
            }

            $currency = (string) $document['currency'];

            if ($currency === $baseCurrency) {
                continue;
            }

            $rate = $this->documentRate($business, $allocation->allocatable_type, $allocation->allocatable_id);

            if ($rate === null) {
                continue;
            }

            $amount = BigDecimal::of((string) $allocation->allocated_amount);
            $paymentRate = $this->paymentRate($business, $payment, $currency, $paymentDate);

            // D = A × (Rp − Rd): positive means we paid (or received)
            // more base than the document was recorded at.
            $difference = $amount->multipliedBy($paymentRate->minus($rate))->toScale(4, RoundingMode::HalfUp);

            if ($difference->isZero()) {
                continue;
            }

            if ($allocation->allocatable_type === 'purchase_invoice') {
                if ($difference->isPositive()) {
                    $payablesLoss = $payablesLoss->plus($difference);
                } else {
                    $payablesGain = $payablesGain->plus($difference->abs());
                }
            } elseif ($allocation->allocatable_type === 'sales_invoice') {
                if ($difference->isPositive()) {
                    $receivablesGain = $receivablesGain->plus($difference);
                } else {
                    $receivablesLoss = $receivablesLoss->plus($difference->abs());
                }
            }
        }

        $lines = [];

        $this->addLeg($lines, 'payables', $payablesLoss, $payablesGain);
        $this->addLeg($lines, 'receivables', $receivablesLoss, $receivablesGain);

        return $lines;
    }

    /**
     * One balanced leg: a loss is Dr fx_loss / Cr the counter role,
     * a gain is Dr the counter role / Cr fx_gain.
     *
     * @param  array<int, array{role: string, side: string, amount: string}>  $lines
     */
    private function addLeg(array &$lines, string $counterRole, BigDecimal $loss, BigDecimal $gain): void
    {
        if ($loss->isPositive()) {
            $lines[] = ['role' => 'fx_loss', 'side' => 'debit', 'amount' => (string) $loss->toScale(4)];
            $lines[] = ['role' => $counterRole, 'side' => 'credit', 'amount' => (string) $loss->toScale(4)];
        }

        if ($gain->isPositive()) {
            $lines[] = ['role' => $counterRole, 'side' => 'debit', 'amount' => (string) $gain->toScale(4)];
            $lines[] = ['role' => 'fx_gain', 'side' => 'credit', 'amount' => (string) $gain->toScale(4)];
        }
    }

    /**
     * The rate the allocation was converted at: the payment's own
     * rate for a same-currency settlement, else the document
     * currency's rate in force on the payment date (the mirror of
     * PaymentPostingService's conversion).
     */
    private function paymentRate(Business $business, Payment $payment, string $documentCurrency, CarbonImmutable $paymentDate): BigDecimal
    {
        if ($documentCurrency === $payment->currency) {
            return BigDecimal::of((string) $payment->exchange_rate);
        }

        return BigDecimal::of(app(CurrencyConverter::class)->rateFor($business, $documentCurrency, $paymentDate));
    }

    /**
     * The document's stored exchange rate, or null when the
     * document type carries none (other allocatable types are
     * skipped — D10).
     */
    private function documentRate(Business $business, string $type, string|int $id): ?BigDecimal
    {
        $rate = match ($type) {
            'purchase_invoice' => PurchaseInvoice::query()
                ->where('business_id', $business->getKey())
                ->whereKey($id)
                ->value('exchange_rate'),
            'sales_invoice' => SalesInvoice::query()
                ->where('business_id', $business->getKey())
                ->whereKey($id)
                ->value('exchange_rate'),
            default => null,
        };

        return $rate !== null ? BigDecimal::of((string) $rate) : null;
    }
}
