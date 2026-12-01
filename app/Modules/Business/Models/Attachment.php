<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A file attached to any business-owned record (F2.7, E2.9).
 * Polymorphic: the attachable is a Business, a Branch, and later
 * products, invoices, expenses… The file itself lives on the
 * private `local` disk under `attachments/{business_id}/` with a
 * random name; `original_name` is display-only and never used as
 * a path. Deletes are soft-deletes: the row (and the file) stay
 * until retention purges them (Phase 12).
 *
 * @property int $id
 * @property int $business_id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property int|null $uploaded_by
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property string $disk
 * @property string $path
 */
#[Fillable(['business_id', 'attachable_type', 'attachable_id', 'uploaded_by', 'original_name', 'mime_type', 'size', 'disk', 'path'])]
final class Attachment extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<AttachmentFactory> */
    use HasFactory;

    use SoftDeletes;

    protected static function newFactory(): AttachmentFactory
    {
        return AttachmentFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }
}
