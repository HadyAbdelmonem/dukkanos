<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One restore attempt (F12.11). The preview, the staging
 * verification, the pre-restore point, and the outcome (including a
 * rollback) are all recorded here — a restore is never silent.
 *
 * @property int $id
 * @property int $business_id
 * @property int $backup_point_id
 * @property int|null $pre_restore_backup_point_id
 * @property int $requested_by
 * @property string $status
 * @property array<string, mixed>|null $preview
 * @property array<string, mixed>|null $verification
 * @property string|null $failure_reason
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
final class BackupRestore extends Model
{
    use BelongsToBusiness;

    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFYING = 'verifying';

    public const STATUS_RESTORING = 'restoring';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    /** The restore failed mid-way and the pre-restore state was put back. */
    public const STATUS_ROLLED_BACK = 'rolled_back';

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'backup_point_id',
        'pre_restore_backup_point_id',
        'requested_by',
        'status',
        'preview',
        'verification',
        'failure_reason',
        'started_at',
        'finished_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'preview' => 'array',
            'verification' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<BackupPoint, $this> */
    public function point(): BelongsTo
    {
        return $this->belongsTo(BackupPoint::class, 'backup_point_id');
    }

    /** @return BelongsTo<BackupPoint, $this> */
    public function preRestorePoint(): BelongsTo
    {
        return $this->belongsTo(BackupPoint::class, 'pre_restore_backup_point_id');
    }
}
