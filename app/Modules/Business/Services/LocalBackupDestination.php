<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use Illuminate\Support\Facades\Storage;

/**
 * The local-disk backup destination (F12.11): files under
 * `storage/app/backups/{business_id}/` on the `local` disk. This is
 * the configured destination until the R2/B2 provider choice is made
 * (Phase 0 gate: choice open) — the object-storage driver plugs into
 * the `BackupDestination` contract without touching the engine.
 */
final class LocalBackupDestination implements BackupDestination
{
    public function put(string $path, string $contents): void
    {
        Storage::disk('local')->put($this->fullPath($path), $contents);
    }

    public function get(string $path): string
    {
        $contents = Storage::disk('local')->get($this->fullPath($path));

        if ($contents === null) {
            throw new \RuntimeException("Backup object not found: {$path}");
        }

        return $contents;
    }

    public function exists(string $path): bool
    {
        return Storage::disk('local')->exists($this->fullPath($path));
    }

    public function delete(string $path): void
    {
        Storage::disk('local')->delete($this->fullPath($path));
    }

    public function size(string $path): int
    {
        return (int) Storage::disk('local')->size($this->fullPath($path));
    }

    public function label(): string
    {
        return 'Local disk';
    }

    private function fullPath(string $path): string
    {
        return "backups/{$path}";
    }
}
