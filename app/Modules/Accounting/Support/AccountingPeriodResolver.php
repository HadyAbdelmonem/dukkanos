<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use Carbon\CarbonImmutable;

/**
 * The period seam F4.4's PostingService will
 * call (F4.3). The period is decided by the
 * LOCAL date in the business timezone — a
 * transaction at 2026-01-01 00:30 in
 * Africa/Cairo belongs to the January period
 * even though it is still 2025-12-31 in UTC.
 */
final class AccountingPeriodResolver
{
    public static function periodFor(Business $business, CarbonImmutable $at): ?AccountingPeriod
    {
        $localDate = $at->setTimezone(self::timezone($business))->toDateString();

        /** @var AccountingPeriod|null $period */
        $period = AccountingPeriod::query()
            ->where('business_id', $business->getKey())
            ->whereDate('period_start', '<=', $localDate)
            ->whereDate('period_end', '>=', $localDate)
            ->first();

        return $period;
    }

    public static function isOpen(Business $business, CarbonImmutable $at): bool
    {
        $period = self::periodFor($business, $at);

        return $period !== null && $period->isOpen();
    }

    public static function timezone(Business $business): string
    {
        /** @var BusinessSettings|null $settings */
        $settings = BusinessSettings::query()
            ->where('business_id', $business->getKey())
            ->first();

        return $settings !== null ? $settings->timezone : 'Africa/Cairo';
    }
}
