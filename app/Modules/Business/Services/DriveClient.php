<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

/**
 * The Google Drive client contract (F12.12). The real implementation
 * talks to Drive REST API v3 over HTTP; tests bind a fake. The
 * contract never carries a token — the implementation resolves the
 * connection for the business it was built for.
 */
interface DriveClient
{
    /** Uploads the contents into the folder; returns the Drive file id. */
    public function upload(string $folderId, string $name, string $contents): string;

    /** Downloads the file's contents; throws when it is missing. */
    public function get(string $fileId): string;

    public function exists(string $fileId): bool;

    public function delete(string $fileId): void;

    /** The file's size in bytes; throws when it is missing. */
    public function size(string $fileId): int;

    /** Creates a folder; returns its Drive id. */
    public function createFolder(string $name, ?string $parentId = null): string;

    /** The id of the file with this name inside the folder, or null. */
    public function findByName(string $folderId, string $name): ?string;

    /** @return array{limit: int|null, used: int} The Drive quota. */
    public function quota(): array;
}
