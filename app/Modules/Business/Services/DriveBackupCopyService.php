<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\BackupPoint;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\DriveConnection;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;

/**
 * Copies a finished local backup point to the business's Google
 * Drive folder (F12.12). Best-effort by design: the gate must be
 * open AND the business connected, and ANY failure is audited
 * (`backups.drive_copy_failed`) while the local point stays
 * succeeded — a Drive problem must never fail a backup.
 */
final class DriveBackupCopyService
{
    public function __construct(
        private readonly DriveDestinationGate $gate,
        private readonly BackupDestination $primary,
    ) {}

    public function copyPoint(Business $business, BackupPoint $point): void
    {
        try {
            if (! $this->gate->isOpen($business)) {
                return;
            }

            $connection = DriveConnection::query()
                ->where('business_id', $business->getKey())
                ->first();

            if ($connection === null
                || ! $connection->isConnected()
                || $connection->drive_folder_id === null
                || $point->storage_path === null
            ) {
                return;
            }

            $contents = $this->primary->get($point->storage_path);

            /** @var DriveClient $client */
            $client = app(DriveClient::class, ['connection' => $connection]);

            $fileId = $client->upload(
                $connection->drive_folder_id,
                basename($point->storage_path),
                $contents,
            );

            $point->update([
                'drive_file_id' => $fileId,
                'drive_copied_at' => CarbonImmutable::now(),
            ]);
        } catch (\Throwable $e) {
            AuditLogger::record('backups.drive_copy_failed', $point, [
                'error' => $e->getMessage(),
            ], null, (int) $business->getKey());
        }
    }
}
