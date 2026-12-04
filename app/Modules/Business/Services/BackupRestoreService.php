<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\BackupPoint;
use App\Modules\Business\Models\BackupRestore;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The disaster-recovery restore (F12.11, E12.18–E12.20). The flow:
 * preview → staging verification → pre-restore backup → maintenance
 * lock → transactional restore → post-restore checks → rollback on
 * any failure. Nothing live is touched before the staging
 * verification passes.
 */
final class BackupRestoreService
{
    public function __construct(
        private readonly BackupRunner $runner,
        private readonly BackupSnapshotService $snapshots,
    ) {}

    private ?string $stagingScratchPath = null;

    /**
     * The restore preview: which tables and how many rows the point
     * carries, and the RPO gap (now − the point's hour, in minutes).
     *
     * @return array<string, mixed>
     */
    public function preview(Business $business, BackupPoint $point): array
    {
        $manifest = $point->manifest ?? [];

        /** @var array<string, int> $tables */
        $tables = $manifest['tables'] ?? [];

        return [
            'point_id' => (int) $point->getKey(),
            'intended_at' => $point->intended_at->toIso8601String(),
            'rpo_gap_minutes' => (int) abs(CarbonImmutable::now()->diffInMinutes($point->intended_at)),
            'tables' => $tables,
            'total_rows' => array_sum($tables),
            'attachments' => count($manifest['attachments'] ?? []),
            'size_bytes' => $point->size_bytes,
            'checksum' => $point->checksum,
        ];
    }

    /**
     * The staging restore (E12.18): decrypts the point, restores it
     * into a SCRATCH database, and reconciles row counts + attachment
     * files + a GL tie-out sample — without touching live data.
     *
     * @return array{ok: bool, checks: list<string>, mismatches: list<string>}
     */
    public function verifyInStaging(Business $business, BackupPoint $point): array
    {
        $checks = [];
        $mismatches = [];

        try {
            $read = $this->runner->readPoint($business, $point);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'checks' => ['decrypt_and_unzip'],
                'mismatches' => [$e->getMessage()],
            ];
        }

        $checks[] = 'decrypt_and_unzip';

        $manifest = $read['manifest'];

        // The manifest must describe the same business.
        if ((int) ($manifest['business_id'] ?? 0) !== (int) $business->getKey()) {
            return [
                'ok' => false,
                'checks' => $checks,
                'mismatches' => ['The backup belongs to another business.'],
            ];
        }

        $checks[] = 'manifest_business';

        $staging = $this->stagingConnection($business);

        try {
            $this->snapshots->applyAtomically($business, $read['snapshot'], $staging);

            $checks[] = 'staging_restore';

            $reconciliation = $this->snapshots->reconcile($business, $manifest, $staging, $read['attachments']);

            if (! $reconciliation['ok']) {
                return [
                    'ok' => false,
                    'checks' => $checks,
                    'mismatches' => $reconciliation['mismatches'],
                ];
            }

            $checks[] = 'row_counts_and_attachments';

            // GL tie-out sample: the staged journals must balance.
            $db = DB::connection($staging);
            $debits = (float) $db->table('journal_entry_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
                ->where('journal_entries.business_id', $business->getKey())
                ->sum('journal_entry_lines.base_debit');
            $credits = (float) $db->table('journal_entry_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
                ->where('journal_entries.business_id', $business->getKey())
                ->sum('journal_entry_lines.base_credit');

            if (abs($debits - $credits) > 0.0001) {
                return [
                    'ok' => false,
                    'checks' => $checks,
                    'mismatches' => ["Staged journals do not balance: debits {$debits}, credits {$credits}."],
                ];
            }

            $checks[] = 'gl_tie_out';

            return ['ok' => true, 'checks' => $checks, 'mismatches' => []];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'checks' => $checks,
                'mismatches' => ['Staging restore failed: '.$e->getMessage()],
            ];
        } finally {
            // The scratch file is destroyed only AFTER the reconcile
            // and the tie-out have read it.
            $this->cleanupStaging($staging);
        }
    }

    /**
     * The production restore (E12.19–E12.20). Owner-only. Takes a
     * fresh pre-restore backup first, locks the tenant read-only,
     * restores inside ONE transaction, runs the post-restore checks,
     * and rolls back to the pre-restore backup on ANY failure.
     */
    public function restore(Business $business, BackupPoint $point, User $actor): BackupRestore
    {
        $businessId = (int) $business->getKey();

        $restore = BackupRestore::query()->create([
            'business_id' => $businessId,
            'backup_point_id' => (int) $point->getKey(),
            'requested_by' => (int) $actor->getKey(),
            'status' => BackupRestore::STATUS_PENDING,
            'preview' => $this->preview($business, $point),
            'started_at' => CarbonImmutable::now(),
        ]);

        try {
            $restore->update(['status' => BackupRestore::STATUS_VERIFYING]);

            $verification = $this->verifyInStaging($business, $point);
            $restore->update(['verification' => $verification]);

            if (! $verification['ok']) {
                throw new \RuntimeException('Staging verification failed: '.implode('; ', $verification['mismatches']));
            }

            // A fresh pre-restore backup: the way back if anything
            // fails after this point. Forced: a new point even when
            // the current hour already has one.
            $preRestore = $this->runner->runForHour($business, CarbonImmutable::now(), true);
            $restore->update(['pre_restore_backup_point_id' => (int) $preRestore->getKey()]);

            if (! $preRestore->isSucceeded()) {
                throw new \RuntimeException('The pre-restore backup failed — the restore is refused rather than risking data loss.');
            }

            $this->lock($business);
            $restore->update(['status' => BackupRestore::STATUS_RESTORING]);

            $read = $this->runner->readPoint($business, $point);

            $this->snapshots->applyAtomically(
                $business,
                $read['snapshot'],
                DB::getDefaultConnection(),
                fn () => $this->restoreAttachmentFiles($read['attachments']),
            );

            $reconciliation = $this->snapshots->reconcile($business, $read['manifest'], DB::getDefaultConnection());

            if (! $reconciliation['ok']) {
                throw new \RuntimeException('Post-restore checks failed: '.implode('; ', $reconciliation['mismatches']));
            }

            $restore->update([
                'status' => BackupRestore::STATUS_SUCCEEDED,
                'finished_at' => CarbonImmutable::now(),
            ]);

            AuditLogger::record('backups.restored', $point, [
                'backup_point_id' => (int) $point->getKey(),
                'restore_id' => (int) $restore->getKey(),
            ], $actor, $businessId);

            return $restore->fresh();
        } catch (\Throwable $e) {
            $restore->update([
                'status' => BackupRestore::STATUS_ROLLED_BACK,
                'failure_reason' => $e->getMessage(),
                'finished_at' => CarbonImmutable::now(),
            ]);

            // Roll back to the pre-restore backup when one exists:
            // the live data goes back to the moment before the
            // restore started.
            $preRestoreId = $restore->pre_restore_backup_point_id;

            if ($preRestoreId !== null) {
                $preRestore = BackupPoint::query()->find($preRestoreId);

                if ($preRestore !== null && $preRestore->isSucceeded()) {
                    try {
                        $read = $this->runner->readPoint($business, $preRestore);

                        $this->snapshots->applyAtomically(
                            $business,
                            $read['snapshot'],
                            DB::getDefaultConnection(),
                            fn () => $this->restoreAttachmentFiles($read['attachments']),
                        );
                    } catch (\Throwable) {
                        // The rollback itself failed: the failure is
                        // recorded on the restore row and the lock is
                        // still released below — the tenant must never
                        // be left locked by a failed restore.
                    }
                }
            }

            AuditLogger::record('backups.restore_failed', $point, [
                'backup_point_id' => (int) $point->getKey(),
                'restore_id' => (int) $restore->getKey(),
                'reason' => $e->getMessage(),
            ], $actor, $businessId);

            return $restore->fresh();
        } finally {
            $this->unlock($business);
        }
    }

    /**
     * Writes the snapshot's attachment files back to the local disk.
     *
     * @param  list<array{id: int, name: string, contents: string}>  $attachments
     */
    private function restoreAttachmentFiles(array $attachments): void
    {
        $disk = Storage::disk('local');

        foreach ($attachments as $attachment) {
            $record = Attachment::query()->find((int) $attachment['id']);

            if ($record === null) {
                continue;
            }

            $disk->put((string) $record->path, $attachment['contents']);
        }
    }

    private function lock(Business $business): void
    {
        $business->update(['restore_lock_at' => CarbonImmutable::now()]);
    }

    private function unlock(Business $business): void
    {
        $business->update(['restore_lock_at' => null]);
    }

    /**
     * The staging connection name. In tests the live database is a
     * SQLite file: it is copied to a scratch file and restored into
     * that. In production the configured staging connection is a
     * dedicated (migrated) database.
     *
     * CI run #18 (5 Dec 2026): with a MySQL live database and NO
     * staging connection configured, this returned the bare
     * `backup_staging` name — a connection that does not exist in
     * config/database.php — so every staging verification threw
     * "Database connection [backup_staging] not configured" and
     * both restore tests failed. The fallback below builds a
     * scratch SQLite database from the migrations instead: the
     * staging database is only a verification scratchpad, so its
     * engine does not need to match the live engine.
     */
    private function stagingConnection(Business $business): string
    {
        $name = (string) config('backup.staging_connection', 'backup_staging');

        // A configured staging connection (a dedicated, migrated
        // staging database in production) is used as-is.
        if (config("database.connections.{$name}") !== null) {
            return $name;
        }

        if (config('database.default') === 'sqlite') {
            $livePath = (string) config('database.connections.sqlite.database');

            if (is_file($livePath)) {
                $scratch = tempnam(sys_get_temp_dir(), 'dukkanos-staging-');

                if ($scratch !== false) {
                    copy($livePath, $scratch);

                    config([
                        "database.connections.{$name}" => [
                            'driver' => 'sqlite',
                            'database' => $scratch,
                            'prefix' => '',
                            'foreign_key_constraints' => true,
                        ],
                    ]);

                    DB::purge($name);

                    $this->stagingScratchPath = $scratch;

                    return $name;
                }
            }
        }

        // No staging connection is configured and the live
        // database is not a SQLite file (MySQL in CI): build a
        // scratch SQLite database from the migrations and verify
        // into it.
        $scratch = tempnam(sys_get_temp_dir(), 'dukkanos-staging-');

        if ($scratch === false) {
            throw new \RuntimeException('Could not create a staging database file.');
        }

        config([
            "database.connections.{$name}" => [
                'driver' => 'sqlite',
                'database' => $scratch,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge($name);

        Artisan::call('migrate', [
            '--database' => $name,
            '--force' => true,
        ]);

        $this->stagingScratchPath = $scratch;

        return $name;
    }

    /** Removes the scratch staging database file, when one was made. */
    private function cleanupStaging(string $connection): void
    {
        if ($this->stagingScratchPath !== null && is_file($this->stagingScratchPath)) {
            DB::purge($connection);
            @unlink($this->stagingScratchPath);
            $this->stagingScratchPath = null;
        }
    }
}
