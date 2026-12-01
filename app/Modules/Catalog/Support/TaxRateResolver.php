<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\TaxRate;
use Carbon\CarbonImmutable;

/**
 * Finds the tax rate in force for a business on a date
 * (F3.9): active, `effective_from <= date`, and either
 * open-ended or `effective_to >= date`; the latest
 * `effective_from` wins. A line dated before a rate
 * change keeps the old rate — posted documents never
 * change retroactively.
 */
final class TaxRateResolver
{
    public function rateFor(Business $business, CarbonImmutable $date): ?TaxRate
    {
        // The date cast stores midnight datetimes, so the
        // comparison must use day bounds: a rate effective
        // through 2026-06-30 covers the whole of June 30.
        return TaxRate::query()
            ->where('business_id', $business->getKey())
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
