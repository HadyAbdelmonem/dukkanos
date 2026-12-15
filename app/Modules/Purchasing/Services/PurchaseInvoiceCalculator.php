<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\TaxLineCalculator;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * The one place a purchase invoice's money is
 * computed (F7.1). The draft create/update
 * actions and the posting action all call
 * `compute()` — the posted values are the
 * recomputation at posting time, never a
 * client-supplied total.
 *
 * Per line: gross = qty × unit cost; the
 * line adjustment and the invoice adjustment
 * (allocated pro-rata, largest-line remainder)
 * come off the gross — signed, so an addition
 * (زيادة, negative discount) increases the net
 * before tax, mirroring sales; the freight (by value
 * or by quantity, largest-line remainder)
 * is added to the line's landed cost; the
 * tax comes from the F3.9 seam. The landed
 * cost (net + freight) is the inventory
 * value; the tax is the VAT input; the
 * payable is net + tax + freight — so the
 * journal (Dr inventory + Dr VAT input /
 * Cr payables) always balances.
 */
final class PurchaseInvoiceCalculator
{
    public function __construct(
        private readonly TaxLineCalculator $tax,
    ) {}

    /**
     * @param  list<array{product: Product, variant_id: int|null, unit_id: int|null, unit_quantity: string, conversion_factor: string, base_quantity: string, unit_cost: string, discount_amount: string, discount_type?: string, discount_percent?: string, adjustment_direction?: string}>  $lines
     * @return array{lines: list<array{product: Product, variant_id: int|null, unit_id: int|null, unit_quantity: string, conversion_factor: string, base_quantity: string, unit_cost: string, discount_amount: string, discount_type: string, discount_percent: string, adjustment_direction: string, allocated_discount_amount: string, allocated_freight_amount: string, tax_amount: string, tax_class: string, line_total: string, cost_snapshot: string}>, inventory_value: string, tax_total: string, total: string}
     */
    public function compute(
        Business $business,
        array $lines,
        string $freightAmount,
        string $freightAllocation,
        string $invoiceDiscount,
        bool $isTaxInclusive,
        CarbonImmutable $date,
    ): array {
        $grosses = [];
        $nets = [];

        foreach ($lines as $line) {
            $gross = BigDecimal::of($line['unit_quantity'])
                ->multipliedBy($line['unit_cost'])
                ->toScale(4, RoundingMode::HalfUp);
            $grosses[] = $gross;
            $nets[] = $gross->minus($line['discount_amount']);
        }

        // An invoice addition on zero-value lines
        // has no net weights to split by — fall
        // back to quantity weights (like freight)
        // so the addition is never silently lost.
        $discountWeights = $this->sum($nets)->isZero() && ! BigDecimal::of($invoiceDiscount)->isZero()
            ? array_map(fn (array $line) => BigDecimal::of($line['base_quantity']), $lines)
            : $nets;

        $discountShares = $this->allocate($invoiceDiscount, $discountWeights);

        $discountedGrosses = [];
        foreach ($lines as $index => $line) {
            $discountedGrosses[] = $grosses[$index]
                ->minus($line['discount_amount'])
                ->minus($discountShares[$index]);
        }

        $freightWeights = $freightAllocation === PurchaseInvoice::FREIGHT_BY_QUANTITY
            ? array_map(fn (array $line) => BigDecimal::of($line['base_quantity']), $lines)
            : $discountedGrosses;

        // A by-value freight with zero total
        // value has no weights to split by —
        // fall back to quantity weights.
        if ($freightAllocation === PurchaseInvoice::FREIGHT_BY_VALUE
            && $this->sum($discountedGrosses)->isZero()
        ) {
            $freightWeights = array_map(fn (array $line) => BigDecimal::of($line['base_quantity']), $lines);
        }

        $freightShares = $this->allocate($freightAmount, $freightWeights);

        $computed = [];
        $inventoryValue = BigDecimal::zero();
        $taxTotal = BigDecimal::zero();
        $total = BigDecimal::zero();

        foreach ($lines as $index => $line) {
            $breakdown = $this->tax->forLine(
                $business,
                $line['product'],
                (string) $discountedGrosses[$index]->toScale(2, RoundingMode::HalfUp),
                $isTaxInclusive,
                $date,
            );

            $net = BigDecimal::of($breakdown['net']);
            $tax = BigDecimal::of($breakdown['tax']);
            $freight = $freightShares[$index];

            $lineTotal = $net->plus($tax)->plus($freight)->toScale(4, RoundingMode::HalfUp);
            $landed = $net->plus($freight);
            $costSnapshot = $landed
                ->dividedBy($line['base_quantity'], 4, RoundingMode::HalfUp);

            $computed[] = [
                'product' => $line['product'],
                'variant_id' => $line['variant_id'],
                'unit_id' => $line['unit_id'],
                'unit_quantity' => $line['unit_quantity'],
                'conversion_factor' => $line['conversion_factor'],
                'base_quantity' => $line['base_quantity'],
                'unit_cost' => $line['unit_cost'],
                'discount_amount' => $line['discount_amount'],
                'discount_type' => $line['discount_type'] ?? 'amount',
                'discount_percent' => $line['discount_percent'] ?? '0',
                'adjustment_direction' => ($line['adjustment_direction'] ?? 'discount') === 'addition' ? 'addition' : 'discount',
                'allocated_discount_amount' => (string) $discountShares[$index]->toScale(4, RoundingMode::HalfUp),
                'allocated_freight_amount' => (string) $freight->toScale(4, RoundingMode::HalfUp),
                'tax_amount' => (string) $tax->toScale(4, RoundingMode::HalfUp),
                'tax_class' => (string) $breakdown['tax_class'],
                'line_total' => (string) $lineTotal,
                'cost_snapshot' => (string) $costSnapshot,
            ];

            $inventoryValue = $inventoryValue->plus($landed);
            $taxTotal = $taxTotal->plus($tax);
            $total = $total->plus($lineTotal);
        }

        return [
            'lines' => $computed,
            'inventory_value' => (string) $inventoryValue->toScale(4, RoundingMode::HalfUp),
            'tax_total' => (string) $taxTotal->toScale(4, RoundingMode::HalfUp),
            'total' => (string) $total->toScale(4, RoundingMode::HalfUp),
        ];
    }

    /**
     * The invoice adjustment money value from
     * the entered type/value/direction: a
     * percent of the lines' net (gross minus
     * signed line adjustments), or the fixed
     * amount. Signed: negative for an addition
     * (زيادة). The entered choice is stored
     * alongside so an edit re-opens with it.
     * A discount percent caps at 100 (and a
     * discount may never exceed the net); an
     * addition percent stays sane (<= 1000).
     */
    public function invoiceDiscountAmount(?string $type, ?string $value, BigDecimal $netSum, ?string $direction = null): string
    {
        $isAddition = $direction === 'addition';

        if ($type === 'percent' && $value !== null) {
            $percentCap = $isAddition ? 1000 : 100;

            if ((float) $value < 0 || (float) $value > $percentCap) {
                throw ValidationException::withMessages([
                    'discount_value' => trans('purchasing.discount_exceeds_total'),
                ]);
            }

            $amount = $netSum
                ->multipliedBy($value)
                ->dividedBy('100', 4, RoundingMode::HalfUp);
        } else {
            $amount = BigDecimal::of($value ?? '0');
        }

        if ($amount->isNegative()) {
            throw ValidationException::withMessages([
                'discount_value' => trans('purchasing.discount_negative'),
            ]);
        }

        if (! $isAddition && $amount->isGreaterThan($netSum)) {
            throw ValidationException::withMessages([
                'discount_amount' => trans('purchasing.discount_exceeds_total'),
            ]);
        }

        return (string) ($isAddition ? $amount->negated() : $amount)
            ->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * Split $total pro-rata by $weights
     * (4dp half-up); the rounding remainder
     * goes to the largest weight, so the
     * shares sum to $total exactly (Section 2).
     *
     * @param  list<BigDecimal>  $weights
     * @return list<BigDecimal>
     */
    private function allocate(string $total, array $weights): array
    {
        $totalAmount = BigDecimal::of($total);
        $count = count($weights);

        if ($count === 0 || $totalAmount->isZero()) {
            return array_map(fn () => BigDecimal::zero(), $weights);
        }

        $weightSum = $this->sum($weights);

        if ($weightSum->isZero()) {
            return array_map(fn () => BigDecimal::zero(), $weights);
        }

        $shares = [];
        $largestIndex = 0;

        foreach ($weights as $index => $weight) {
            if ($weight->isGreaterThan($weights[$largestIndex])) {
                $largestIndex = $index;
            }

            $shares[] = $totalAmount
                ->multipliedBy($weight)
                ->dividedBy($weightSum, 4, RoundingMode::HalfUp);
        }

        $remainder = $totalAmount->minus($this->sum($shares));

        if (! $remainder->isZero()) {
            $shares[$largestIndex] = $shares[$largestIndex]->plus($remainder);
        }

        return $shares;
    }

    /** @param  list<BigDecimal>  $values */
    private function sum(array $values): BigDecimal
    {
        $sum = BigDecimal::zero();

        foreach ($values as $value) {
            $sum = $sum->plus($value);
        }

        return $sum;
    }
}
