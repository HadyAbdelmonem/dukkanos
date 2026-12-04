<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\BackupPoint;
use App\Modules\Business\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use ZipArchive;

/**
 * Runs one hourly backup for one tenant (F12.11). The flow:
 * lock → idempotency → snapshot → zip → encrypt → checksum → upload
 * → re-read + verify → persist the point → retention prune. Any
 * failure persists a `failed` point with the reason — a failed run
 * is never displayed as successful.
 */
final class BackupRunner
{
    public function __construct(
        private readonly BackupSnapshotService $snapshots,
        private readonly BackupKeyService $keys,
        private readonly BackupDestination $destination,
        private readonly DriveBackupCopyService $driveCopy,
    ) {}

    /**
     * Runs the backup for the given hour (truncated to the hour).
     * A second worker for the same tenant/hour finds the existing
     * point and returns it — the (business_id, intended_at) unique
     * key is the idempotency guarantee (E12.11). With $force, a NEW
     * point is written for the exact current moment (the restore
     * flow needs a fresh pre-restore backup even when the hour
     * already has one).
     */
    public function runForHour(Business $business, CarbonImmutable $hour, bool $force = false): BackupPoint
    {
        $intendedAt = $force ? $hour : $hour->startOfHour();
        $businessId = (int) $business->getKey();

        if ($force) {
            // A forced point must never overwrite an existing point
            // for the same second — that would destroy the very
            // backup the restore is about to use. Bump forward
            // until the second is free.
            while (BackupPoint::query()
                ->where('business_id', $businessId)
                ->where('intended_at', $intendedAt->toDateTimeString())
                ->exists()
            ) {
                $intendedAt = $intendedAt->addSecond();
            }
        }

        if (! $force) {
            $existing = BackupPoint::query()
                ->where('business_id', $businessId)
                ->where('intended_at', $intendedAt->toDateTimeString())
                ->first();

            if ($existing !== null && $existing->status !== BackupPoint::STATUS_PENDING) {
                return $existing;
            }
        }

        $lock = Cache::lock("backup:{$businessId}:".$intendedAt->format('Y-m-d H'), 600);

        if (! $lock->get()) {
            if ($force) {
                // A forced (pre-restore) backup cannot wait on the
                // hourly lock: the restore refuses rather than
                // writing a point it cannot finish.
                throw new \RuntimeException('A backup is already running for this hour.');
            }

            // Another worker holds this hour. Return the row it is
            // (or will be) writing — never start a second backup.
            return BackupPoint::query()
                ->where('business_id', $businessId)
                ->where('intended_at', $intendedAt->toDateTimeString())
                ->firstOrFail();
        }

        try {
            return $this->runLocked($business, $intendedAt);
        } finally {
            $lock->release();
        }
    }

    private function runLocked(Business $business, CarbonImmutable $intendedAt): BackupPoint
    {
        $businessId = (int) $business->getKey();

        $point = BackupPoint::query()->firstOrCreate(
            ['business_id' => $businessId, 'intended_at' => $intendedAt->toDateTimeString()],
            ['status' => BackupPoint::STATUS_PENDING, 'retention_class' => BackupPoint::RETENTION_HOURLY],
        );

        if ($point->status !== BackupPoint::STATUS_PENDING) {
            return $point;
        }

        $point->update([
            'status' => BackupPoint::STATUS_RUNNING,
            'started_at' => CarbonImmutable::now(),
        ]);

        try {
            $built = $this->snapshots->build($business, $intendedAt);

            $zipPath = $this->buildZip($built);
            $plaintext = (string) file_get_contents($zipPath);
            @unlink($zipPath);

            $ciphertext = $this->keys->encrypterFor($business)->encrypt($plaintext);
            $checksum = hash('sha256', $ciphertext);

            // The path carries the full timestamp, not just the hour:
            // a forced pre-restore point in the same hour must never
            // overwrite the hourly point's file.
            $storagePath = "{$businessId}/{$intendedAt->format('Y-m-d-H-i-s')}.bin";
            $this->destination->put($storagePath, $ciphertext);

            // Verify before AND after upload (E12.14): the stored
            // bytes must hash to the same checksum.
            $stored = $this->destination->get($storagePath);

            if (hash('sha256', $stored) !== $checksum) {
                throw new \RuntimeException('Backup upload verification failed: checksum mismatch after upload.');
            }

            $point->update([
                'status' => BackupPoint::STATUS_SUCCEEDED,
                'finished_at' => CarbonImmutable::now(),
                'storage_path' => $storagePath,
                'size_bytes' => strlen($ciphertext),
                'checksum' => $checksum,
                'manifest' => $built['manifest'],
            ]);

            app(BackupRetentionService::class)->prune($business);

            // F12.12: the Drive copy is a secondary, best-effort
            // copy of the same ciphertext — it can never fail the
            // local point (the service audits its own failures).
            $this->driveCopy->copyPoint($business, $point->fresh());

            return $point->fresh();
        } catch (\Throwable $e) {
            $point->update([
                'status' => BackupPoint::STATUS_FAILED,
                'finished_at' => CarbonImmutable::now(),
                'failure_reason' => $e->getMessage(),
            ]);

            return $point->fresh();
        }
    }

    /**
     * Builds the snapshot ZIP in a temp file: snapshot.json +
     * manifest.json + the attachment files.
     *
     * @param  array{snapshot: array<string, list<array<string, mixed>>>, manifest: array<string, mixed>, attachments: list<array{id: int, name: string, contents: string}>}  $built
     */
    private function buildZip(array $built): string
    {
        $path = tempnam(sys_get_temp_dir(), 'dukkanos-backup-');

        if ($path === false) {
            throw new \RuntimeException('Could not create a temp file for the backup.');
        }

        $zip = new ZipArchive;
        $opened = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($opened !== true) {
            throw new \RuntimeException('Could not open the backup ZIP.');
        }

        $zip->addFromString('snapshot.json', (string) json_encode($built['snapshot'], JSON_UNESCAPED_UNICODE));
        $zip->addFromString('manifest.json', (string) json_encode($built['manifest'], JSON_UNESCAPED_UNICODE));

        foreach ($built['attachments'] as $attachment) {
            $zip->addFromString("attachments/{$attachment['id']}/{$attachment['name']}", $attachment['contents']);
        }

        $zip->close();

        return $path;
    }

    /**
     * Reads a point back: decrypts, unzips, and returns the snapshot
     * + manifest. Throws when the file is missing, tampered with, or
     * undecryptable.
     *
     * @return array{snapshot: array<string, list<array<string, mixed>>>, manifest: array<string, mixed>, attachments: list<array{id: int, name: string, contents: string}>}
     */
    public function readPoint(Business $business, BackupPoint $point): array
    {
        if ($point->storage_path === null || ! $this->destination->exists($point->storage_path)) {
            throw new \RuntimeException('Backup file not found.');
        }

        $ciphertext = $this->destination->get($point->storage_path);

        if ($point->checksum !== null && hash('sha256', $ciphertext) !== $point->checksum) {
            throw new \RuntimeException('Backup file failed its checksum — it was tampered with.');
        }

        $plaintext = $this->keys->encrypterFor($business)->decrypt($ciphertext);

        $zipPath = tempnam(sys_get_temp_dir(), 'dukkanos-restore-');

        if ($zipPath === false) {
            throw new \RuntimeException('Could not create a temp file for the restore.');
        }

        file_put_contents($zipPath, $plaintext);

        $zip = new ZipArchive;
        $opened = $zip->open($zipPath);

        if ($opened !== true) {
            @unlink($zipPath);

            throw new \RuntimeException('Backup file is not a readable archive.');
        }

        $snapshotJson = $zip->getFromName('snapshot.json');
        $manifestJson = $zip->getFromName('manifest.json');

        if ($snapshotJson === false || $manifestJson === false) {
            $zip->close();
            @unlink($zipPath);

            throw new \RuntimeException('Backup file is missing its snapshot or manifest.');
        }

        $snapshot = json_decode($snapshotJson, true);
        $manifest = json_decode($manifestJson, true);

        if (! is_array($snapshot) || ! is_array($manifest)) {
            $zip->close();
            @unlink($zipPath);

            throw new \RuntimeException('Backup snapshot or manifest is not valid JSON.');
        }

        $attachments = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);

            if ($stat === false || ! str_starts_with($stat['name'], 'attachments/')) {
                continue;
            }

            $contents = $zip->getFromIndex($i);

            if ($contents === false) {
                continue;
            }

            $parts = explode('/', $stat['name']);
            $attachments[] = [
                'id' => (int) ($parts[1] ?? 0),
                'name' => (string) ($parts[2] ?? 'file'),
                'contents' => $contents,
            ];
        }

        $zip->close();
        @unlink($zipPath);

        return ['snapshot' => $snapshot, 'manifest' => $manifest, 'attachments' => $attachments];
    }
}
