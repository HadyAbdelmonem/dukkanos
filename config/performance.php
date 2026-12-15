<?php

declare(strict_types=1);

return [
    /*
    | The slow-query threshold in milliseconds (F12.13, E12.24).
    | Every query at or over this duration is logged as a structured
    | warning (`slow_query`) and counted by the SlowQueryRecorder.
    | The binding VALUES are never logged — only the SQL (with
    | placeholders), the duration and the binding count.
    */
    'slow_query_ms' => (float) env('PERF_SLOW_QUERY_MS', 500),

    /*
    | The health-check minimum free disk space in bytes (F12.13).
    | Below this, /health reports the disk check as `down`.
    */
    'health_disk_min_free_bytes' => (int) env('PERF_HEALTH_DISK_MIN_FREE', 1024 * 1024 * 1024),

    /*
    | The backup-freshness window for /health (F12.13): the newest
    | successful backup run must be younger than this many minutes
    | for the backups check to report `ok`. Stale backups are
    | REPORTED but never flip the serving status.
    */
    'health_backup_max_age_minutes' => (int) env('PERF_HEALTH_BACKUP_MAX_AGE', 120),
];
