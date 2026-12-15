<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A requested report export (F10.4, E10.9): the record behind
 * one CSV/XLSX/PDF file. `pending` is created but not started,
 * `processing` is being generated (inline or by the queue job),
 * `ready` has a file at `stored_path`, `failed` carries the
 * error, `expired` had its file pruned (the record stays as
 * the audit trail). The download route re-authorizes against
 * this record on every request.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $requested_by
 * @property string $report_id
 * @property string $format
 * @property array{from: string, to: string, branch_id: int|null} $params
 * @property string $status
 * @property string $token
 * @property string|null $stored_path
 * @property int|null $row_count
 * @property string|null $error
 * @property Carbon $expires_at
 */
#[Fillable(['business_id', 'requested_by', 'report_id', 'format', 'params', 'status', 'token', 'stored_path', 'row_count', 'error', 'expires_at'])]
final class ReportExport extends Model
{
    use BelongsToBusiness;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PROCESSING,
        self::STATUS_READY,
        self::STATUS_FAILED,
        self::STATUS_EXPIRED,
    ];

    public const FORMAT_CSV = 'csv';

    public const FORMAT_XLSX = 'xlsx';

    public const FORMAT_PDF = 'pdf';

    public const FORMATS = [
        self::FORMAT_CSV,
        self::FORMAT_XLSX,
        self::FORMAT_PDF,
    ];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED
            || $this->expires_at->isPast();
    }

    public function isReady(): bool
    {
        return $this->status === self::STATUS_READY
            && $this->stored_path !== null
            && ! $this->isExpired();
    }
}
