<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Tax\Models\StampDutyRule;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The stamp duty for one document (F13.3).
 *
 * The rule is resolved at the document's date (one rule per
 * business per document type per date — the TaxRate pattern:
 * the latest effective_from on or before the date, with an
 * open or still-running effective_to). A document total below
 * the rule's minimum is not dutiable. A fixed rule charges
 * its amount per document; a percentage rule charges base ×
 * rate, half-up 2dp, capped at the rule's maximum when one is
 * set.
 */
final class StampDutyCalculator
{
    public function ruleFor(Business $business, string $documentType, CarbonImmutable $date): ?StampDutyRule
    {
        $day = $date->format('Y-m-d');

        return StampDutyRule::query()
            ->where('business_id', $business->getKey())
            ->where('document_type', $documentType)
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $day)
            ->where(function ($query) use ($day): void {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $day);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    public function duty(BigDecimal $base, StampDutyRule $rule): BigDecimal
    {
        if (BigDecimal::of($base)->isLessThan(BigDecimal::of($rule->minimum_amount))) {
            return BigDecimal::zero();
        }

        if ($rule->calculation === StampDutyRule::CALCULATION_FIXED) {
            $duty = BigDecimal::of((string) $rule->amount);
        } else {
            $duty = $base->multipliedBy(BigDecimal::of((string) $rule->rate)->dividedBy('100', 10, RoundingMode::HalfUp))
                ->toScale(2, RoundingMode::HalfUp);
        }

        if ($rule->maximum_amount !== null && $duty->isGreaterThan(BigDecimal::of((string) $rule->maximum_amount))) {
            return BigDecimal::of((string) $rule->maximum_amount)->toScale(2, RoundingMode::HalfUp);
        }

        return $duty->toScale(2, RoundingMode::HalfUp);
    }

    public function monthStart(CarbonImmutable $date): CarbonImmutable
    {
        return $date->firstOfMonth()->startOfDay();
    }
}
