<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\BackupPoint;
use App\Modules\Business\Models\Business;
use Carbon\CarbonImmutable;

/**
 * Retention (F12.11, E12.17). Every succeeded point is classified:
 * the last point of a day is the day's point, the last point of a
 * month is the month's point, everything else is hourly. Beyond the
 * configured limits (24 hourly / 30 daily / 12 monthly) the oldest
 * eligible points are deleted — but NEVER the newest known-good
 * point, and never a point another point depends on (the format is
 * self-contained, so there are no incremental chains to break).
 */
final class BackupRetentionService
{
    /**
     * @return list<int> The deleted point ids.
     */
    public function prune(Business $business): array
    {
        $settings = $business->settings;

        $hourlyLimit = (int) ($settings->backup_retention_hourly ?? 24);
        $dailyLimit = (int) ($settings->backup_retention_daily ?? 30);
        $monthlyLimit = (int) ($settings->backup_retention_monthly ?? 12);

        $points = BackupPoint::query()
            ->where('business_id', $business->getKey())
            ->where('status', BackupPoint::STATUS_SUCCEEDED)
            ->orderBy('intended_at', 'desc')
            ->get();

        if ($points->isEmpty()) {
            return [];
        }

        $newestId = (int) $points->first()->getKey();

        // Classify: the newest point of each day is the daily point,
        // the newest point of each month is the monthly point.
        $dailyIds = [];
        $monthlyIds = [];

        foreach ($points as $point) {
            $at = CarbonImmutable::parse($point->intended_at);
            $dailyIds[$at->format('Y-m-d')] ??= (int) $point->getKey();
            $monthlyIds[$at->format('Y-m')] ??= (int) $point->getKey();
        }

        $daily = array_values($dailyIds);
        $monthly = array_values($monthlyIds);

        $keep = [$newestId];

        // Keep the newest N daily points and the newest M monthly
        // points; everything else is hourly and keeps the newest H.
        $keep = array_merge($keep, array_slice($daily, 0, $dailyLimit));
        $keep = array_merge($keep, array_slice($monthly, 0, $monthlyLimit));

        $hourlyCandidates = $points
            ->reject(fn ($point): bool => in_array((int) $point->getKey(), $daily, true) || in_array((int) $point->getKey(), $monthly, true))
            ->values();

        foreach ($hourlyCandidates->take($hourlyLimit) as $point) {
            $keep[] = (int) $point->getKey();
        }

        $keep = array_unique($keep);
        $deleted = [];

        foreach ($points as $point) {
            $id = (int) $point->getKey();

            if (in_array($id, $keep, true)) {
                continue;
            }

            if ($point->storage_path !== null) {
                app(BackupDestination::class)->delete($point->storage_path);
            }

            $point->delete();
            $deleted[] = $id;
        }

        return $deleted;
    }
}
