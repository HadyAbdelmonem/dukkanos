<?php

declare(strict_types=1);

namespace App\Shared\Money;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The one money format for Blade print/receipt views (fix-v2 item 5),
 * mirroring `money()` in resources/js/utils/format.ts: exactly two
 * decimals, half-up, thousands grouped. Storage stays DECIMAL(18,4)
 * — this is display only, so a stored "45.0000" prints "45.00".
 *
 * Used through the `@money` Blade directive registered in
 * AppServiceProvider: `@money($invoice->total_amount, $invoice->currency)`.
 */
final class MoneyFormatter
{
    public static function format(
        string|int|float|BigDecimal|Money|null $value,
        ?string $currency = null,
    ): string {
        if ($value === null || $value === '') {
            return '—';
        }

        $decimal = match (true) {
            $value instanceof Money => $value->amount(),
            $value instanceof BigDecimal => $value,
            // Floats only arrive from computed print totals; pin them
            // to storage scale before the display rounding.
            is_float($value) => BigDecimal::of(sprintf('%.4F', $value)),
            default => BigDecimal::of((string) $value),
        };

        $rounded = $decimal->toScale(Money::DISPLAY_SCALE, RoundingMode::HalfUp);
        $sign = $rounded->isNegative() ? '-' : '';
        [$integer, $fraction] = array_pad(
            explode('.', ltrim((string) $rounded, '-'), 2),
            2,
            '00',
        );

        $grouped = strrev(implode(',', str_split(strrev($integer), 3)));
        $formatted = $sign.$grouped.'.'.str_pad($fraction, 2, '0');

        if ($currency === null || $currency === '') {
            return $formatted;
        }

        return $formatted.' '.self::symbol($currency);
    }

    /**
     * The currency as the Arabic UI writes it (report defect 8): an
     * Arabic screen shows «ج.م», never the ISO code. Other locales
     * keep the code.
     */
    private static function symbol(string $currency): string
    {
        if (app()->getLocale() !== 'ar') {
            return $currency;
        }

        return match (strtoupper($currency)) {
            'EGP' => 'ج.م',
            'SAR' => 'ر.س',
            'AED' => 'د.إ',
            'USD' => 'دولار',
            'EUR' => 'يورو',
            default => $currency,
        };
    }
}
