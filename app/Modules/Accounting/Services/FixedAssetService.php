<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\FixedAsset;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Fixed-asset math (F11.5). Straight-line, monthly, starting the
 * month AFTER acquisition (full months only, no pro-rata). The
 * monthly slice is (cost − salvage) / life, 4dp half-up; the LAST
 * month takes the depreciable base minus every previous slice, so
 * the total posted equals cost − salvage EXACTLY.
 *
 * Book value is computed from posted depreciation rows, never
 * stored — a stored book value would drift from the journals.
 */
final class FixedAssetService
{
    /** Category => GL account code (the D1 fixed map). */
    public const CATEGORY_ACCOUNTS = [
        FixedAsset::CATEGORY_VEHICLES => '1610',
        FixedAsset::CATEGORY_EQUIPMENT => '1620',
        FixedAsset::CATEGORY_FURNITURE => '1630',
        FixedAsset::CATEGORY_COMPUTERS => '1640',
    ];

    /** The first depreciable month: the month after acquisition. */
    public static function firstDepreciationPeriod(FixedAsset $asset): string
    {
        return CarbonImmutable::parse((string) $asset->acquisition_date)
            ->addMonthNoOverflow()
            ->format('Y-m');
    }

    /** The last depreciable month (life months after the first). */
    public static function lastDepreciationPeriod(FixedAsset $asset): string
    {
        return CarbonImmutable::parse(self::firstDepreciationPeriod($asset))
            ->addMonthsNoOverflow((int) $asset->useful_life_months - 1)
            ->format('Y-m');
    }

    /** Depreciable base: cost minus salvage value. */
    public static function depreciableBase(FixedAsset $asset): BigDecimal
    {
        return BigDecimal::of((string) $asset->cost)
            ->minus(BigDecimal::of((string) $asset->salvage_value));
    }

    /** The regular monthly slice (every month except the last). */
    public static function monthlyAmount(FixedAsset $asset): BigDecimal
    {
        return self::depreciableBase($asset)
            ->dividedBy((int) $asset->useful_life_months, 4, RoundingMode::HalfUp);
    }

    /** Sum of posted depreciation rows for the asset. */
    public static function depreciatedAmount(FixedAsset $asset): BigDecimal
    {
        $total = BigDecimal::zero();

        foreach ($asset->depreciations()->pluck('amount') as $amount) {
            $total = $total->plus(BigDecimal::of((string) $amount));
        }

        return $total;
    }

    /** Book value: cost minus posted depreciation. */
    public static function bookValue(FixedAsset $asset): BigDecimal
    {
        return BigDecimal::of((string) $asset->cost)
            ->minus(self::depreciatedAmount($asset));
    }

    /** How many months have been depreciated so far. */
    public static function depreciatedMonths(FixedAsset $asset): int
    {
        return (int) $asset->depreciations()->count();
    }

    /**
     * The amount to post for one period: the regular slice, or the
     * remainder when this is the last month.
     */
    public static function amountForPeriod(FixedAsset $asset, string $period): BigDecimal
    {
        if ($period === self::lastDepreciationPeriod($asset)) {
            return self::depreciableBase($asset)
                ->minus(self::depreciatedAmount($asset));
        }

        return self::monthlyAmount($asset);
    }

    /** Whether the asset may be depreciated for this period. */
    public static function isDepreciable(FixedAsset $asset, string $period): bool
    {
        if ($asset->status !== FixedAsset::STATUS_ACTIVE) {
            return false;
        }

        if ($period < self::firstDepreciationPeriod($asset)) {
            return false;
        }

        if ($period > self::lastDepreciationPeriod($asset)) {
            return false;
        }

        return ! $asset->depreciations()->where('period', $period)->exists();
    }
}
