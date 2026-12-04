<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Application health (F1.4, extended F12.13). No authentication:
 * load balancers and monitors call it. The database is checked
 * with a real PDO ping; the cache, the queue table and the disk
 * are checked the same way. A down database/cache/queue/disk
 * reports `degraded` with HTTP 503 instead of pretending
 * everything is fine. The backups check only REPORTS — a stale
 * backup must not take the app out of rotation; the field is for
 * monitors (`health:last_backup_run` is touched by `backups:run`
 * after every run).
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $database = 'ok';

        try {
            DB::connection()->getPdo();
        } catch (\Throwable) {
            $database = 'down';
        }

        $cache = 'ok';

        try {
            Cache::put('health-probe', 'ok', 60);

            if (Cache::get('health-probe') !== 'ok') {
                $cache = 'down';
            }
        } catch (\Throwable) {
            $cache = 'down';
        }

        $queue = 'ok';

        try {
            DB::connection()->table('jobs')->limit(1)->exists();
        } catch (\Throwable) {
            $queue = 'down';
        }

        $diskFreeBytes = disk_free_space(storage_path());
        $minFree = (int) config('performance.health_disk_min_free_bytes', 1024 * 1024 * 1024);
        $disk = $diskFreeBytes !== false && $diskFreeBytes >= $minFree ? 'ok' : 'down';

        $lastBackupRun = Cache::get('health:last_backup_run');
        $backups = 'never';

        if (is_string($lastBackupRun)) {
            $ageMinutes = (int) abs(CarbonImmutable::now()->diffInMinutes(CarbonImmutable::parse($lastBackupRun)));
            $backups = $ageMinutes <= (int) config('performance.health_backup_max_age_minutes', 120) ? 'ok' : 'stale';
        }

        $serving = $database === 'ok' && $cache === 'ok' && $queue === 'ok' && $disk === 'ok';
        $status = $serving ? 'ok' : 'degraded';

        return response()->json([
            'status' => $status,
            'app' => config('app.name'),
            'version' => app()->version(),
            'database' => $database,
            'checks' => [
                'database' => $database,
                'cache' => $cache,
                'queue' => $queue,
                'disk' => $disk,
                'backups' => $backups,
            ],
            'disk_free_bytes' => $diskFreeBytes === false ? null : (int) $diskFreeBytes,
            'last_backup_run' => is_string($lastBackupRun) ? $lastBackupRun : null,
            'time' => now()->toIso8601String(),
        ], $status === 'ok' ? 200 : 503);
    }
}
