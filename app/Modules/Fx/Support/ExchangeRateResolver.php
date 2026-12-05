<?php

declare(strict_types=1);

namespace App\Modules\Fx\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Fx\Models\ExchangeRate;
use Carbon\CarbonImmutable;

/**
 * Finds the exchange rate in force for a business and a
 * foreign currency on a date (F14.1): active,
 * `effective_from <= date`, and either open-ended or
 * `effective_to >= date`; the latest `effective_from`
 * wins. Mirrors TaxRateResolver (F3.9). A document dated
 * before a rate change keeps the old rate — posted
 * documents never change retroactively.
 */
final class ExchangeRateResolver
{
    public function rateFor(Business $business, string $currency, CarbonImmutable $date): ?ExchangeRate
    {
        // The date cast stores midnight datetimes, so the
        // comparison must use day bounds: a rate effective
        // through 2026-06-30 covers the whole of June 30.
        return ExchangeRate::query()
            ->where('business_id', $business->getKey())
            ->where('currency', strtoupper($currency))
            ->where('is_active', true)
            ->where('effective_from', '<=', $date->endOfDay()->toDateTimeString())
            ->where(function ($query) use ($date): void {
                $query->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $date->startOfDay()->toDateTimeString());
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }
}
