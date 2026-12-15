<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The VAT calculation function (F3.9, E3.12): per line,
 * rounded half-up to 2 decimals (Section 2). Pure —
 * no database, no dates — so sales (F8.1) and purchases
 * (F7) share the exact same arithmetic.
 *
 * Tax classes: `standard` charges the rate;
 * `exempt` and `zero_rated` charge 0 (and are kept
 * distinct — see the products migration).
 */
final class TaxCalculator
{
    public const CLASS_STANDARD = 'standard';

    public const CLASS_EXEMPT = 'exempt';

    public const CLASS_ZERO_RATED = 'zero_rated';

    /** @var list<string> */
    public const CLASSES = [
        self::CLASS_STANDARD,
        self::CLASS_EXEMPT,
        self::CLASS_ZERO_RATED,
    ];

    /**
     * @param  string  $amount  The line amount: the NET
     *                          amount when $inclusive is
     *                          false, the GROSS amount
     *                          when it is true.
     * @param  string  $ratePercent  e.g. "14.00" for 14%.
     * @return array{net: string, tax: string, gross: string}
     *                                                        All three to 2 decimals, and net + tax == gross
     *                                                        exactly (the invoice-total invariant).
     */
    public function calculate(string $amount, string $ratePercent, bool $inclusive, string $taxClass): array
    {
        $amount = BigDecimal::of($amount);

        if ($taxClass !== self::CLASS_STANDARD
            || BigDecimal::of($ratePercent)->isZero()
        ) {
            $net = $amount->toScale(2, RoundingMode::HalfUp);

            return [
                'net' => (string) $net,
                'tax' => '0.00',
                'gross' => (string) $net,
            ];
        }

        $rate = BigDecimal::of($ratePercent)->dividedBy('100', 8, RoundingMode::HalfUp);

        if ($inclusive) {
            $net = $amount
                ->dividedBy(BigDecimal::one()->plus($rate), 2, RoundingMode::HalfUp);
            $tax = $amount->minus($net)->toScale(2, RoundingMode::HalfUp);

            return [
                'net' => (string) $net,
                'tax' => (string) $tax,
                'gross' => (string) $amount->toScale(2, RoundingMode::HalfUp),
            ];
        }

        $tax = $amount->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);
        $gross = $amount->plus($tax)->toScale(2, RoundingMode::HalfUp);

        return [
            'net' => (string) $amount->toScale(2, RoundingMode::HalfUp),
            'tax' => (string) $tax,
            'gross' => (string) $gross,
        ];
    }
}
