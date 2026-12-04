<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One hourly restore point (F12.11). The file on the destination is
 * the encrypted ZIP; this row is the catalogue: when it was meant to
 * run, when it actually ran, how big it is, and its checksum.
 *
 * @property int $id
 * @property int $business_id
 * @property Carbon $intended_at
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property string $status
 * @property string $retention_class
 * @property string|null $storage_path
 * @property int|null $size_bytes
 * @property string|null $checksum
 * @property string|null $drive_file_id The Drive copy (F12.12)
 * @property Carbon|null $drive_copied_at When the Drive copy landed
 * @property array<string, mixed>|null $manifest
 * @property string|null $failure_reason
 */
final class BackupPoint extends Model
{
    use BelongsToBusiness;

    public const STATUS_PENDING = 'pending';

    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    /** A scheduled hour that never ran (the scheduler was down). */
    public const STATUS_MISSED = 'missed';

    public const RETENTION_HOURLY = 'hourly';

    public const RETENTION_DAILY = 'daily';

    public const RETENTION_MONTHLY = 'monthly';

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'intended_at',
        'started_at',
        'finished_at',
        'status',
        'retention_class',
        'storage_path',
        'size_bytes',
        'checksum',
        'drive_file_id',
        'drive_copied_at',
        'manifest',
        'failure_reason',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'intended_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'drive_copied_at' => 'datetime',
            'manifest' => 'array',
        ];
    }

    public function isSucceeded(): bool
    {
        return $this->status === self::STATUS_SUCCEEDED;
    }

    public function isMissed(): bool
    {
        return $this->status === self::STATUS_MISSED;
    }
}
