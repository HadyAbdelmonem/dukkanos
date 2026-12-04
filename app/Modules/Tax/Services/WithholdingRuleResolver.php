<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Tax\Models\WithholdingRule;
use Carbon\CarbonImmutable;

/**
 * Finds the withholding rule in force for a business, a
 * category and a date (the F3.9 TaxRateResolver pattern):
 * active, `effective_from <= date`, and either open-ended or
 * `effective_to >= date`; the latest `effective_from` wins.
 * A payment dated before a rule change keeps the old rate —
 * posted documents never change retroactively.
 */
final class WithholdingRuleResolver
{
    public function ruleFor(Business $business, string $category, CarbonImmutable $date): ?WithholdingRule
    {
        // The date cast stores midnight datetimes, so the
        // comparison must use day bounds: a rule effective
        // through 2026-06-30 covers the whole of June 30.
        return WithholdingRule::query()
            ->where('business_id', $business->getKey())
            ->where('category', $category)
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
