<?php

declare(strict_types=1);

namespace App\Shared\Money;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Pro-rata money allocation (F1.5, §2 invoice-level discount rule).
 *
 * Splits a non-negative total across weighted lines so the shares sum
 * EXACTLY to the total: each share is the exact pro-rata amount truncated
 * to whole cents, and all leftover cents go to the largest line (ties:
 * the first largest line). This is the §2 rule for invoice-level
 * discounts — tax-exclusive lines are weighted by net before tax,
 * tax-inclusive lines by gross total — and the caller then subtracts the
 * per-line discount shares. The invariant sum-of-lines == invoice total
 * holds by construction.
 *
 * All inputs are non-negative; discounts are passed as positive amounts
 * and subtracted by the caller. The total is first rounded to display
 * scale (2 decimals, half-up), because allocation happens in whole cents.
 */
final class MoneyAllocator
{
    /**
     * @param  Money  $total  Non-negative total to distribute.
     * @param  array<int, Money>  $weights  Non-negative line amounts, all in
     *                                      the same currency as $total.
     * @return array<int, Money> Shares in the same order as $weights,
     *                           summing exactly to $total (at 2 decimals).
     *
     * @throws InvalidArgumentException on negative inputs, currency
     *                                  mismatch, or a positive total with
     *                                  all-zero weights.
     */
    public static function allocate(Money $total, array $weights): array
    {
        if ($total->isNegative()) {
            throw new InvalidArgumentException('Cannot allocate a negative total: pass discounts as positive amounts and subtract the shares.');
        }

        $currency = $total->currency();
        $sumWeights = BigDecimal::zero();

        foreach ($weights as $weight) {
            if ($weight->currency() !== $currency) {
                throw new InvalidArgumentException("All weights must be in {$currency}.");
            }

            if ($weight->isNegative()) {
                throw new InvalidArgumentException('Cannot allocate across negative weights.');
            }

            $sumWeights = $sumWeights->plus($weight->amount());
        }

        // Whole cents of the (2-decimal-rounded) total.
        $totalCents = (int) $total->amount()
            ->toScale(Money::DISPLAY_SCALE, RoundingMode::HalfUp)
            ->multipliedBy(100)
            ->toScale(0, RoundingMode::Unnecessary)
            ->__toString();

        $shares = array_fill(0, count($weights), 0);

        if ($totalCents === 0 || $weights === []) {
            return array_map(fn () => Money::zero($currency), $weights);
        }

        if ($sumWeights->isZero()) {
            throw new InvalidArgumentException('Cannot allocate a positive total across all-zero weights.');
        }

        // Largest weight wins the leftover cents; first on ties.
        $largestIndex = 0;
        foreach ($weights as $index => $weight) {
            if ($weight->amount()->isGreaterThan($weights[$largestIndex]->amount())) {
                $largestIndex = $index;
            }
        }

        $allocatedCents = 0;

        foreach ($weights as $index => $weight) {
            // Exact share in cents, truncated toward zero (all values are
            // non-negative, so DOWN == floor). Computed at scale 10 so the
            // truncation, not the intermediate rounding, decides the cents.
            $exactCents = BigDecimal::of($totalCents)
                ->multipliedBy($weight->amount())
                ->dividedBy($sumWeights, 10, RoundingMode::HalfUp);

            $cents = (int) $exactCents->toScale(0, RoundingMode::Down)->__toString();
            $shares[$index] = $cents;
            $allocatedCents += $cents;
        }

        // All leftover cents go to the largest line (§2).
        $shares[$largestIndex] += $totalCents - $allocatedCents;

        return array_map(
            fn (int $cents) => Money::fromCents($cents, $currency),
            $shares,
        );
    }
}
