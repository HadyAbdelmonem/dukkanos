<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Identity\Services\LoginHistoryRecorder;
use Illuminate\Console\Command;

/**
 * Phase 21 (F21.3): prune login/device history past the retention
 * window (90 days by default, `LOGIN_HISTORY_RETENTION_DAYS`).
 * Scheduled daily; idempotent.
 */
final class PruneLoginHistoryCommand extends Command
{
    protected $signature = 'login-history:prune';

    protected $description = 'Delete login history older than the retention window (Phase 21, F21.3).';

    public function handle(LoginHistoryRecorder $recorder): int
    {
        $deleted = $recorder->prune();
        $days = max(1, (int) config('platform.login_history_retention_days', 90));

        $this->info("Pruned {$deleted} login-history row(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
