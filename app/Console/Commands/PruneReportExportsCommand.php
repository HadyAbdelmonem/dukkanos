<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Business\Models\ReportExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Prune expired report exports (F10.4, E10.9): delete the
 * stored file of every `ready` export past `expires_at` and
 * mark the record `expired` (the record stays as the audit
 * trail), then sweep orphan files under `report-exports/`
 * whose token has no record. Safe to run twice: the second
 * run finds nothing to delete. Scheduled hourly.
 */
final class PruneReportExportsCommand extends Command
{
    protected $signature = 'report-exports:prune';

    protected $description = 'Delete expired report export files and mark their records expired (F10.4).';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $removed = 0;

        foreach (ReportExport::query()->where('status', ReportExport::STATUS_READY)->cursor() as $export) {
            /** @var ReportExport $export */
            if (! $export->isExpired()) {
                continue;
            }

            if ($export->stored_path !== null && $disk->exists($export->stored_path)) {
                $disk->delete($export->stored_path);
            }

            $export->update([
                'status' => ReportExport::STATUS_EXPIRED,
                'stored_path' => null,
            ]);
            $removed++;
        }

        $knownTokens = ReportExport::query()->pluck('token')->all();

        foreach ($disk->allFiles('report-exports') as $file) {
            $token = pathinfo($file, PATHINFO_FILENAME);

            if (! in_array($token, $knownTokens, true)) {
                $disk->delete($file);
                $removed++;
            }
        }

        $this->info("Pruned {$removed} expired report export file(s).");

        return self::SUCCESS;
    }
}
