<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

/**
 * The backup destination contract (F12.11). The engine never knows
 * where a backup lives — only this seam does. The local driver is
 * the configured destination until the R2/B2 provider choice is made
 * (Phase 0 gate: choice open); the object-storage driver plugs in
 * here without touching the engine.
 */
interface BackupDestination
{
    public function put(string $path, string $contents): void;

    public function get(string $path): string;

    public function exists(string $path): bool;

    public function delete(string $path): void;

    public function size(string $path): int;

    /** A human-readable name for the backup center ("Local disk", "R2", ...). */
    public function label(): string;
}
