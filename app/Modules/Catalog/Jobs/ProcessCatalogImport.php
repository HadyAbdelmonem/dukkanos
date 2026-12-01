<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Actions\ApplyCatalogImportRowAction;
use App\Modules\Catalog\Models\CatalogImport;
use App\Modules\Catalog\Support\CatalogSpreadsheetService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Apply a confirmed catalog import (F3.7). Rows are
 * processed in chunks of 100; each ROW runs in its own
 * DB transaction, so a failing row rolls back only
 * itself and the other rows stay intact. Progress and
 * outcome counts are saved after every chunk, so the
 * record always shows where the job is — and if the job
 * dies mid-way, the record keeps `status: applying`
 * with its progress, and re-applying is safe (matching
 * is idempotent by SKU/barcode).
 */
final class ProcessCatalogImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const CHUNK_SIZE = 100;

    public function __construct(
        public readonly int $importId,
    ) {}

    public function handle(): void
    {
        $import = CatalogImport::query()->findOrFail($this->importId);
        $business = $import->business;
        $actor = $import->user;

        $import->update(['status' => CatalogImport::STATUS_APPLYING]);

        $service = app(CatalogSpreadsheetService::class);
        $path = Storage::disk('local')->path($import->stored_path);

        $errors = [];
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $processed = 0;

        try {
            // The read is inside the try: an unreadable file at
            // apply time (deleted, corrupted) must fail the
            // import record instead of leaving it stuck in
            // 'applying' forever.
            $rows = $service->readRows($path);

            foreach (array_chunk($rows, self::CHUNK_SIZE, true) as $chunk) {
                foreach ($chunk as $rowNumber => $row) {
                    try {
                        $outcome = DB::transaction(
                            fn () => app(ApplyCatalogImportRowAction::class)(
                                $business, $row, (string) $import->duplicate_mode, $actor,
                            ),
                        );
                        $counts[$outcome]++;
                    } catch (ValidationException $e) {
                        $counts['failed']++;
                        $errors[$rowNumber] = $this->flattenMessages($e->errors());
                    }

                    $processed++;
                }

                $import->update([
                    'processed_rows' => $processed,
                    'created_count' => $counts['created'],
                    'updated_count' => $counts['updated'],
                    'skipped_count' => $counts['skipped'],
                    'failed_count' => $counts['failed'],
                ]);
            }
        } catch (\Throwable $e) {
            // Interrupted mid-way: keep the progress, record
            // the failure, and let the owner re-apply.
            $import->update([
                'status' => CatalogImport::STATUS_FAILED,
                'processed_rows' => $processed,
                'created_count' => $counts['created'],
                'updated_count' => $counts['updated'],
                'skipped_count' => $counts['skipped'],
                'failed_count' => $counts['failed'],
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        $errorFilePath = null;
        if ($errors !== []) {
            $errorFilePath = 'catalog-imports/'.$import->getKey().'-errors.csv';
            $tempPath = $service->writeErrorFile($errors);
            Storage::disk('local')->put($errorFilePath, file_get_contents($tempPath) ?: '');
            @unlink($tempPath);
        }

        $import->update([
            'status' => CatalogImport::STATUS_COMPLETED,
            'processed_rows' => $processed,
            'created_count' => $counts['created'],
            'updated_count' => $counts['updated'],
            'skipped_count' => $counts['skipped'],
            'failed_count' => $counts['failed'],
            'error_file_path' => $errorFilePath,
        ]);
    }

    /**
     * @param  array<string, mixed>  $errors
     * @return array<int, string>
     */
    private function flattenMessages(array $errors): array
    {
        $messages = [];
        foreach ($errors as $fieldMessages) {
            foreach ((array) $fieldMessages as $message) {
                $messages[] = (string) $message;
            }
        }

        return $messages;
    }
}
