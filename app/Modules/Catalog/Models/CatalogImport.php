<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One catalog import (F3.7): the uploaded file, the
 * dry-run preview counts, the duplicate decision and the
 * queued apply's progress + outcome counts.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $original_filename
 * @property string $stored_path
 * @property string $status
 * @property string|null $duplicate_mode
 * @property int $total_rows
 * @property int $valid_rows
 * @property int $invalid_rows
 * @property int $processed_rows
 * @property int $created_count
 * @property int $updated_count
 * @property int $skipped_count
 * @property int $failed_count
 * @property array<int, array{row: int, name_ar: string|null, sku: string|null, errors: array<int, string>}>|null $preview
 * @property array<int, string>|null $new_brands
 * @property array<int, string>|null $created_brands
 * @property array<int, string>|null $new_categories
 * @property array<int, string>|null $created_categories
 * @property string|null $error_file_path
 * @property string|null $error
 */
final class CatalogImport extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPLYING = 'applying';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const DUPLICATE_SKIP = 'skip';

    public const DUPLICATE_UPDATE = 'update';

    public const DUPLICATE_CREATE = 'create';

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'user_id',
        'original_filename',
        'stored_path',
        'status',
        'duplicate_mode',
        'total_rows',
        'valid_rows',
        'invalid_rows',
        'processed_rows',
        'created_count',
        'updated_count',
        'skipped_count',
        'failed_count',
        'preview',
        'new_brands',
        'created_brands',
        'new_categories',
        'created_categories',
        'error_file_path',
        'error',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'preview' => 'array',
        'new_brands' => 'array',
        'created_brands' => 'array',
        'new_categories' => 'array',
        'created_categories' => 'array',
    ];

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true);
    }
}
