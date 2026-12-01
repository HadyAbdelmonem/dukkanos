<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use Carbon\CarbonImmutable;

/**
 * The per-line tax entry point (F3.9): resolves the tax
 * class (the product's, falling back to the business
 * default) and the rate in force on the line's date,
 * then runs the pure calculator. Sales (F8.1) and
 * purchases (F7) call this — one function, one
 * arithmetic, for both.
 *
 * A standard-class line with no rate configured computes
 * 0 tax: the rate page warns about the missing rate,
 * and F8.1 must surface the same warning at posting
 * time. The calculator never invents a rate.
 */
final class TaxLineCalculator
{
    public function __construct(
        private readonly TaxCalculator $calculator,
        private readonly TaxRateResolver $resolver,
    ) {}

    /**
     * @param  string  $amount  The line amount: NET when
     *                          $inclusive is false, GROSS
     *                          when it is true.
     * @return array{net: string, tax: string, gross: string, tax_class: string, rate: string|null}
     */
    public function forLine(
        Business $business,
        ?Product $product,
        string $amount,
        bool $inclusive,
        ?CarbonImmutable $date = null,
    ): array {
        $settings = $business->settings;
        $taxClass = TaxCalculator::CLASS_EXEMPT;
        if ($product !== null && $product->tax_class !== '') {
            $taxClass = $product->tax_class;
        } elseif ($settings !== null) {
            $taxClass = $settings->default_tax_class;
        }

        if (! in_array($taxClass, TaxCalculator::CLASSES, true)) {
            $taxClass = TaxCalculator::CLASS_EXEMPT;
        }

        $rate = null;
        if ($taxClass === TaxCalculator::CLASS_STANDARD) {
            $rate = $this->resolver->rateFor($business, $date ?? CarbonImmutable::today());
        }

        $result = $this->calculator->calculate(
            $amount,
            $rate !== null ? $rate->rate : '0.00',
            $inclusive,
            $taxClass,
        );

        return array_merge($result, [
            'tax_class' => $taxClass,
            'rate' => $rate?->rate,
        ]);
    }
}
