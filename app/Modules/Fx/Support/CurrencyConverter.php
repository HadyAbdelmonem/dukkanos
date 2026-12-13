<?php

declare(strict_types=1);

namespace App\Modules\Fx\Support;

use App\Modules\Business\Models\Business;
use App\Shared\Dates\DisplayDate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Converts amounts between a foreign currency and the
 * business base currency at the rate in force on a date
 * (F14.1). `rate` is base per 1 foreign unit, so
 * base = foreign × rate and foreign = base ÷ rate.
 * The base currency converts at 1. An unknown currency
 * (no rate in force for that date) is REFUSED — never
 * silently converted at 1.
 */
final class CurrencyConverter
{
    public function __construct(
        private readonly ExchangeRateResolver $resolver,
    ) {}

    /**
     * Foreign amount → base amount, at the rate in force
     * on the given date. Returns a base-currency string
     * with 4 decimal places (the money scale).
     */
    public function toBase(Business $business, string $currency, string $amount, CarbonImmutable $date): string
    {
        $rate = $this->rateFor($business, $currency, $date);

        return BigDecimal::of($amount)
            ->multipliedBy($rate)
            ->toScale(4, RoundingMode::HalfUp)
            ->__toString();
    }

    /**
     * Base amount → foreign amount, at the rate in force
     * on the given date. Returns a foreign-currency string
     * with 4 decimal places.
     */
    public function fromBase(Business $business, string $currency, string $amount, CarbonImmutable $date): string
    {
        $rate = $this->rateFor($business, $currency, $date);

        return BigDecimal::of($amount)
            ->dividedBy($rate, 4, RoundingMode::HalfUp)
            ->__toString();
    }

    /**
     * The rate in force as a BigDecimal: 1 for the base
     * currency, the stored rate otherwise. Throws when no
     * rate is in force for the currency on the date.
     */
    public function rateFor(Business $business, string $currency, CarbonImmutable $date): BigDecimal
    {
        $currency = strtoupper($currency);
        $base = $this->baseCurrency($business);

        if ($currency === $base) {
            return BigDecimal::one();
        }

        $record = $this->resolver->rateFor($business, $currency, $date);

        if ($record === null) {
            throw ValidationException::withMessages([
                'currency' => trans('fx.no_rate_for_date', [
                    'currency' => $currency,
                    'date' => DisplayDate::date($date) ?? $date->toDateString(),
                ]),
            ]);
        }

        return BigDecimal::of((string) $record->rate);
    }

    private function baseCurrency(Business $business): string
    {
        $settings = $business->settings;

        return strtoupper($settings !== null && $settings->currency !== '' ? $settings->currency : 'EGP');
    }
}
