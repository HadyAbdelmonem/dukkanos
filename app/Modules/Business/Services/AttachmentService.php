<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * The single seam for attachments (F2.7, E2.9). Files live on
 * the private disk under `attachments/{business_id}/` with a
 * random name; the original filename is display-only.
 *
 * Order of operations in `store()`: the file is written FIRST,
 * then the row + audit are created inside one transaction. If
 * the file write fails, nothing is recorded. If the DB write
 * fails after the file landed, one orphaned file remains (no DB
 * row points at it) — the retention purge (Phase 12) removes
 * such files; this is safer than the reverse (a row pointing at
 * a file that was never written).
 *
 * Kind resolution and the malformed-file check live here so the
 * Form Request and the service can never disagree about what a
 * valid upload is.
 */
final class AttachmentService
{
    /**
     * The kind key (`image` / `pdf`) for a real MIME type, or
     * null when the MIME is not in the allowlist.
     */
    public static function kindForMime(string $mime): ?string
    {
        /** @var array<string, array{mimes: array<int, string>}> $kinds */
        $kinds = config('attachments.kinds', []);

        foreach ($kinds as $kind => $spec) {
            if (in_array($mime, $spec['mimes'], true)) {
                return $kind;
            }
        }

        return null;
    }

    /** Per-kind max size in kilobytes, or null when disallowed. */
    public static function maxKbForMime(string $mime): ?int
    {
        $kind = self::kindForMime($mime);

        if ($kind === null) {
            return null;
        }

        /** @var array<string, array{max_kb: int}> $kinds */
        $kinds = config('attachments.kinds', []);

        return $kinds[$kind]['max_kb'];
    }

    /**
     * A file is well-formed when its bytes match its kind:
     * images must decode (`getimagesize`), PDFs must start with
     * the `%PDF-` header. A renamed executable or a truncated
     * upload fails here even if its extension looks right.
     */
    public static function isWellFormed(UploadedFile $file): bool
    {
        $mime = (string) $file->getMimeType();
        $kind = self::kindForMime($mime);

        if ($kind === null) {
            return false;
        }

        if ($kind === 'image') {
            return getimagesize($file->getPathname()) !== false;
        }

        $handle = fopen($file->getPathname(), 'rb');

        if ($handle === false) {
            return false;
        }

        $header = fread($handle, 5);
        fclose($handle);

        return $header === '%PDF-';
    }

    public function store(Business $business, Model $attachable, UploadedFile $file, User $actor): Attachment
    {
        $disk = (string) config('attachments.disk', 'local');
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $path = "attachments/{$business->getKey()}/".bin2hex(random_bytes(20)).'.'.$extension;

        Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path));

        return DB::transaction(function () use ($business, $attachable, $file, $actor, $disk, $path) {
            $attachment = Attachment::create([
                'business_id' => $business->getKey(),
                'attachable_type' => $attachable->getMorphClass(),
                'attachable_id' => $attachable->getKey(),
                'uploaded_by' => $actor->getKey(),
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => (string) $file->getMimeType(),
                'size' => $file->getSize(),
                'disk' => $disk,
                'path' => $path,
            ]);

            AuditLogger::record('attachments.uploaded', $attachment, [
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => (string) $file->getMimeType(),
                'size' => $file->getSize(),
            ], $actor, $business->getKey());

            return $attachment;
        });
    }

    /** A signed download URL, valid for the configured TTL. */
    public function downloadUrl(Attachment $attachment): string
    {
        return URL::temporarySignedRoute(
            'businesses.attachments.download',
            now()->addMinutes((int) config('attachments.signed_url_minutes', 30)),
            ['business' => $attachment->business_id, 'attachment' => $attachment->getKey()],
        );
    }

    /** Soft-delete only: the row (and the file) stay recoverable. */
    public function delete(Attachment $attachment, User $actor): void
    {
        DB::transaction(function () use ($attachment, $actor) {
            $attachment->delete();

            AuditLogger::record('attachments.deleted', $attachment, [
                'original_name' => $attachment->original_name,
            ], $actor, $attachment->business_id);
        });
    }
}
