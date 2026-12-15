<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Business\Models\BackupPoint;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\BackupRunner;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * The hourly backup run (F12.11, E12.9–E12.11). For every business
 * with backups enabled: runs the current hour's backup; for hours
 * missed since the last successful point, writes a `missed` point
 * per missed hour (no file — you cannot snapshot the past) and the
 * catch-up is the current hour's backup itself. A missed run is
 * never displayed as successful.
 */
final class RunBackupsCommand extends Command
{
    protected $signature = 'backups:run';

    protected $description = 'Run the hourly backup for every enabled tenant, with catch-up for missed hours (F12.11).';

    public function handle(BackupRunner $runner): int
    {
        $now = CarbonImmutable::now();
        $currentHour = $now->startOfHour();

        $ran = 0;
        $missed = 0;

        foreach (Business::query()->where('status', Business::STATUS_ACTIVE)->cursor() as $business) {
            /** @var Business $business */
            $settings = $business->settings;

            if ($settings === null || ! (bool) $settings->backups_enabled) {
                continue;
            }

            $last = BackupPoint::query()
                ->where('business_id', $business->getKey())
                ->where('status', BackupPoint::STATUS_SUCCEEDED)
                ->orderBy('intended_at', 'desc')
                ->first();

            if ($last !== null) {
                $lastHour = CarbonImmutable::parse($last->intended_at)->startOfHour();
                $cursor = $lastHour->addHour();

                while ($cursor->lessThan($currentHour)) {
                    BackupPoint::query()->firstOrCreate(
                        ['business_id' => $business->getKey(), 'intended_at' => $cursor->toDateTimeString()],
                        [
                            'status' => BackupPoint::STATUS_MISSED,
                            'retention_class' => BackupPoint::RETENTION_HOURLY,
                            'failure_reason' => 'The scheduler did not run during this hour.',
                        ],
                    );

                    $missed++;
                    $cursor = $cursor->addHour();
                }
            }

            $runner->runForHour($business, $currentHour);
            $ran++;
        }

        // The backups health signal (F12.13): /health reports the
        // age of this key; a stale backup is reported but never
        // flips the serving status.
        Cache::put('health:last_backup_run', CarbonImmutable::now()->toIso8601String(), 86400);

        $this->info("Backups run for {$ran} businesses ({$missed} missed hours recorded).");

        return self::SUCCESS;
    }
}
