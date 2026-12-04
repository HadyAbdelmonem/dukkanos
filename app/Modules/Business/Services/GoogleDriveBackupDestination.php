<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\DriveConnection;

/**
 * The Google Drive backup destination (F12.12). It implements the
 * same `BackupDestination` contract as the local disk, so the engine
 * never knows where a file lives. The path is the same shape the
 * local driver uses — `{businessId}/{file}` — and the business id
 * in it resolves the connection + folder. Files are found by name
 * inside the business folder (Drive has no paths). This destination
 * is a SECONDARY copy only: the runner writes the local point first
 * and copies to Drive after; the restore never reads from Drive.
 */
final class GoogleDriveBackupDestination implements BackupDestination
{
    public function put(string $path, string $contents): void
    {
        $connection = $this->connectionFor($path);
        $client = $this->clientFor($connection);

        $client->upload($this->folderId($connection), basename($path), $contents);
    }

    public function get(string $path): string
    {
        $connection = $this->connectionFor($path);
        $fileId = $this->fileIdFor($path, $connection);

        return $this->clientFor($connection)->get($fileId);
    }

    public function exists(string $path): bool
    {
        $connection = $this->connectionFor($path);
        $fileId = $this->fileIdFor($path, $connection, false);

        return $fileId !== null;
    }

    public function delete(string $path): void
    {
        $connection = $this->connectionFor($path);
        $fileId = $this->fileIdFor($path, $connection, false);

        if ($fileId !== null) {
            $this->clientFor($connection)->delete($fileId);
        }
    }

    public function size(string $path): int
    {
        $connection = $this->connectionFor($path);
        $fileId = $this->fileIdFor($path, $connection);

        return $this->clientFor($connection)->size($fileId);
    }

    public function label(): string
    {
        return 'Google Drive';
    }

    private function connectionFor(string $path): DriveConnection
    {
        $businessId = (int) strtok($path, '/');

        if ($businessId <= 0) {
            throw new \RuntimeException('The backup path does not carry a business id.');
        }

        $connection = DriveConnection::query()
            ->where('business_id', $businessId)
            ->first();

        if ($connection === null || ! $connection->isConnected()) {
            throw new \RuntimeException('This business has no connected Google Drive account.');
        }

        return $connection;
    }

    private function folderId(DriveConnection $connection): string
    {
        if ($connection->drive_folder_id === null) {
            throw new \RuntimeException('The Drive folder is not set for this business.');
        }

        return $connection->drive_folder_id;
    }

    /**
     * Resolves the Drive file id for the path's file name inside
     * the business folder. Throws when the file is missing unless
     * $required is false (exists/delete).
     */
    private function fileIdFor(string $path, DriveConnection $connection, bool $required = true): ?string
    {
        $fileId = $this->clientFor($connection)->findByName(
            $this->folderId($connection),
            basename($path),
        );

        if ($fileId === null && $required) {
            throw new \RuntimeException("Backup object not found on Drive: {$path}");
        }

        return $fileId;
    }

    private function clientFor(DriveConnection $connection): DriveClient
    {
        /** @var DriveClient $client */
        $client = app(DriveClient::class, ['connection' => $connection]);

        return $client;
    }
}
