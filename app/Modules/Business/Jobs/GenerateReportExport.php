<?php

declare(strict_types=1);

namespace App\Modules\Business\Jobs;

use App\Modules\Business\Models\ReportExport;
use App\Modules\Business\Services\ReportExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Generate a queued report export (F10.4, E10.9). Idempotent
 * by construction: the file path is derived from the export
 * record's token, so a retry overwrites the same file with the
 * same bytes (the runner is deterministic for a fixed period)
 * — no duplicate files, no second record, no cross-tenant
 * path. A failure marks the record failed AND rethrows, so the
 * queue retries it (3 tries, 60s backoff); the record keeps
 * the last error for inspection.
 */
final class GenerateReportExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $exportId,
    ) {}

    public function handle(): void
    {
        $export = ReportExport::query()->findOrFail($this->exportId);

        try {
            app(ReportExportService::class)->generate($export);
        } catch (Throwable $e) {
            $export->update([
                'status' => ReportExport::STATUS_FAILED,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
