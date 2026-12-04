<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The tenant snapshot (F12.11, E12.12). A snapshot is a LOGICAL
 * dump: every tenant row (all tables carrying a `business_id`
 * column) read inside ONE database transaction — a consistent read,
 * so linked rows cannot disagree — plus the attachment manifest.
 * Sessions, caches, OAuth secrets and encryption keys are never in
 * it: they carry no `business_id`, and there is no key table at all
 * (the key is derived at runtime, see BackupKeyService).
 */
final class BackupSnapshotService
{
    /**
     * Every table that carries tenant rows, minus the exclusions
     * (the backup catalogue itself must never be snapshotted:
     * restoring it would delete the restore being performed).
     *
     * @return list<string>
     */
    public function tenantTables(): array
    {
        /** @var list<string> $excluded */
        $excluded = config('backup.excluded_tables', []);

        $tables = [];

        foreach (Schema::getTables() as $table) {
            // getTables() returns arrays (['name' => ..., 'schema' => ...]),
            // not Table objects.
            $name = $table['name'];

            if (in_array($name, $excluded, true)) {
                continue;
            }

            $columns = Schema::getColumns($name);

            foreach ($columns as $column) {
                if ($column['name'] === 'business_id') {
                    $tables[] = $name;
                    break;
                }
            }
        }

        sort($tables);

        return $tables;
    }

    /**
     * Reads the whole tenant inside one transaction.
     *
     * @return array{snapshot: array<string, list<array<string, mixed>>>, manifest: array<string, mixed>, attachments: list<array{id: int, name: string, contents: string}>}
     */
    public function build(Business $business, CarbonImmutable $intendedAt): array
    {
        $businessId = (int) $business->getKey();

        return DB::transaction(function () use ($businessId, $intendedAt): array {
            $snapshot = [];
            $counts = [];

            foreach ($this->tenantTables() as $table) {
                $rows = DB::table($table)
                    ->where('business_id', $businessId)
                    ->orderBy('id')
                    ->get()
                    ->map(fn ($row): array => (array) $row)
                    ->all();

                $snapshot[$table] = $rows;
                $counts[$table] = count($rows);
            }

            $attachments = [];
            $attachmentManifest = [];

            $records = Attachment::query()
                ->where('business_id', $businessId)
                ->orderBy('id')
                ->get(['id', 'original_name', 'path', 'size']);

            foreach ($records as $record) {
                $disk = Storage::disk($record->disk ?? 'local');
                $path = (string) $record->path;

                if (! $disk->exists($path)) {
                    continue;
                }

                $contents = (string) $disk->get($path);

                $attachments[] = [
                    'id' => (int) $record->getKey(),
                    'name' => (string) $record->original_name,
                    'contents' => $contents,
                ];

                $attachmentManifest[] = [
                    'id' => (int) $record->getKey(),
                    'path' => $path,
                    'size' => strlen($contents),
                    'sha256' => hash('sha256', $contents),
                ];
            }

            $manifest = [
                'business_id' => $businessId,
                'intended_at' => $intendedAt->toIso8601String(),
                'created_at' => CarbonImmutable::now()->toIso8601String(),
                'tables' => $counts,
                'attachments' => $attachmentManifest,
            ];

            return [
                'snapshot' => $snapshot,
                'manifest' => $manifest,
                'attachments' => $attachments,
            ];
        });
    }

    /**
     * Applies a snapshot to a database connection: deletes the
     * tenant's rows in every tenant table, then re-inserts the
     * snapshot rows. The caller MUST have disabled foreign keys on
     * the connection first (see applyAtomically): SQLite ignores a
     * `PRAGMA foreign_keys = OFF` issued inside a transaction, so
     * disabling here would silently do nothing.
     *
     * @param  array<string, list<array<string, mixed>>>  $snapshot
     */
    public function applyToConnection(Business $business, array $snapshot, string $connection): void
    {
        $businessId = (int) $business->getKey();
        $db = DB::connection($connection);

        foreach ($this->tenantTables() as $table) {
            $db->table($table)->where('business_id', $businessId)->delete();
        }

        foreach ($snapshot as $table => $rows) {
            if ($rows === []) {
                continue;
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                $db->table($table)->insert($chunk);
            }
        }
    }

    /**
     * Applies a snapshot atomically: foreign keys are disabled on
     * the connection BEFORE the transaction starts (SQLite ignores
     * the pragma inside one), the apply runs inside one transaction
     * together with the optional $after callback, and the keys are
     * re-enabled afterwards. The snapshot is internally consistent;
     * the caller verifies afterwards.
     *
     * When the connection is already inside a transaction — the
     * test suite's RefreshDatabase wrapper — SQLite ignores the
     * pragma, so the apply falls back to a fixpoint pass: tables
     * and rows are deleted/inserted in dependency order by
     * retrying whatever the foreign keys refused, until nothing
     * is left or nothing more can move.
     *
     * @param  array<string, list<array<string, mixed>>>  $snapshot
     */
    public function applyAtomically(Business $business, array $snapshot, string $connection, ?callable $after = null): void
    {
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);

        $canDisable = $db->transactionLevel() === 0;

        if ($canDisable) {
            $schema->disableForeignKeyConstraints();
        }

        try {
            $db->transaction(function () use ($business, $snapshot, $connection, $after, $canDisable): void {
                if ($canDisable) {
                    $this->applyToConnection($business, $snapshot, $connection);
                } else {
                    $this->applyWithFixpoint($business, $snapshot, $connection);
                }

                if ($after !== null) {
                    $after();
                }
            });
        } finally {
            if ($canDisable) {
                $schema->enableForeignKeyConstraints();
            }
        }
    }

    /**
     * The fixpoint apply: deletes each tenant table, retrying the
     * ones the foreign keys refused, then inserts row by row,
     * retrying the rows whose foreign-key targets are not in place
     * yet. A failure that is not a foreign-key violation is
     * rethrown at once; a pass with no progress means the snapshot
     * is inconsistent.
     *
     * @param  array<string, list<array<string, mixed>>>  $snapshot
     */
    private function applyWithFixpoint(Business $business, array $snapshot, string $connection): void
    {
        $businessId = (int) $business->getKey();
        $db = DB::connection($connection);

        // Delete row by row, retrying whatever the foreign keys
        // refused: a self-referencing table (the chart of accounts
        // has parent accounts) cannot be emptied in one statement
        // with the keys on — the leaves have to go first.
        $remaining = [];

        foreach ($this->tenantTables() as $table) {
            $ids = $db->table($table)->where('business_id', $businessId)->pluck('id')->all();

            if ($ids !== []) {
                $remaining[$table] = $ids;
            }
        }

        while ($remaining !== []) {
            $progress = false;

            foreach ($remaining as $table => $ids) {
                $still = [];

                foreach ($ids as $id) {
                    try {
                        $db->table($table)->where('id', $id)->delete();
                        $progress = true;
                    } catch (QueryException $e) {
                        if (! $this->isForeignKeyViolation($e)) {
                            throw $e;
                        }

                        $still[] = $id;
                    }
                }

                if ($still === []) {
                    unset($remaining[$table]);
                } else {
                    $remaining[$table] = $still;
                }
            }

            if (! $progress) {
                throw new \RuntimeException('Could not clear the tenant tables: '.implode(', ', array_keys($remaining)));
            }
        }

        $remaining = $snapshot;

        while ($remaining !== []) {
            $progress = false;

            foreach ($remaining as $table => $rows) {
                $still = [];

                foreach ($rows as $row) {
                    try {
                        $db->table($table)->insert($row);
                        $progress = true;
                    } catch (QueryException $e) {
                        if (! $this->isForeignKeyViolation($e)) {
                            throw $e;
                        }

                        $still[] = $row;
                    }
                }

                if ($still === []) {
                    unset($remaining[$table]);
                } else {
                    $remaining[$table] = $still;
                }
            }

            if (! $progress) {
                $stuck = implode(', ', array_keys($remaining));

                throw new \RuntimeException("Could not restore the snapshot rows: {$stuck}");
            }
        }
    }

    private function isForeignKeyViolation(QueryException $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'foreign key constraint')
            || str_contains($message, 'foreign key');
    }

    /**
     * Reconciles a connection against a manifest: the row count of
     * every table must match, and every manifest attachment must
     * match its recorded checksum. Where the attachment bytes are
     * checked depends on the moment: in staging nothing has been
     * written to disk yet, so the check runs against the snapshot's
     * own embedded contents (`$snapshotAttachments` — the zip is
     * the source of truth, and a file deleted after the backup must
     * NOT fail the verification, because restoring it is the
     * point); after a production restore the files were just
     * written, so the check runs against the live disk instead.
     *
     * @param  array<string, mixed>  $manifest
     * @param  list<array{id: int, name: string, contents: string}>|null  $snapshotAttachments
     * @return array{ok: bool, mismatches: list<string>}
     */
    public function reconcile(Business $business, array $manifest, string $connection, ?array $snapshotAttachments = null): array
    {
        $businessId = (int) $business->getKey();
        $db = DB::connection($connection);
        $mismatches = [];

        /** @var array<string, int> $tables */
        $tables = $manifest['tables'] ?? [];

        foreach ($tables as $table => $expected) {
            $actual = (int) $db->table($table)->where('business_id', $businessId)->count();

            if ($actual !== (int) $expected) {
                $mismatches[] = "{$table}: expected {$expected} rows, found {$actual}";
            }
        }

        /** @var list<array{id: int, path: string, sha256: string}> $attachments */
        $attachments = $manifest['attachments'] ?? [];

        if ($snapshotAttachments !== null) {
            $byId = [];

            foreach ($snapshotAttachments as $file) {
                $byId[(int) $file['id']] = $file['contents'];
            }

            foreach ($attachments as $attachment) {
                if (! array_key_exists((int) $attachment['id'], $byId)) {
                    $mismatches[] = "attachment {$attachment['id']}: missing from the snapshot";

                    continue;
                }

                if (hash('sha256', $byId[(int) $attachment['id']]) !== $attachment['sha256']) {
                    $mismatches[] = "attachment {$attachment['id']}: checksum mismatch";
                }
            }
        } else {
            foreach ($attachments as $attachment) {
                $disk = Storage::disk('local');

                if (! $disk->exists($attachment['path'])) {
                    $mismatches[] = "attachment {$attachment['id']}: file missing";

                    continue;
                }

                $contents = (string) $disk->get($attachment['path']);

                if (hash('sha256', $contents) !== $attachment['sha256']) {
                    $mismatches[] = "attachment {$attachment['id']}: checksum mismatch";
                }
            }
        }

        return ['ok' => $mismatches === [], 'mismatches' => $mismatches];
    }
}
