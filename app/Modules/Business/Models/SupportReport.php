<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One in-app bug report (F12.14). Filed by any member of the
 * business; the queue is owner/manager only. The diagnostics
 * (request id, app version, user agent) are captured
 * automatically so support can find the exact log lines.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string|null $request_id
 * @property string $title
 * @property string $description
 * @property string|null $page
 * @property string|null $user_agent
 * @property string|null $app_version
 * @property string $severity
 * @property string $status
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class SupportReport extends Model
{
    use BelongsToBusiness;

    public const SEVERITY_LOW = 'low';

    public const SEVERITY_NORMAL = 'normal';

    public const SEVERITY_HIGH = 'high';

    public const SEVERITY_CRITICAL = 'critical';

    /** @var list<string> */
    public const SEVERITIES = [
        self::SEVERITY_LOW,
        self::SEVERITY_NORMAL,
        self::SEVERITY_HIGH,
        self::SEVERITY_CRITICAL,
    ];

    public const STATUS_OPEN = 'open';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_CLOSED = 'closed';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_RESOLVED,
        self::STATUS_CLOSED,
    ];

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'user_id',
        'request_id',
        'title',
        'description',
        'page',
        'user_agent',
        'app_version',
        'severity',
        'status',
        'resolved_by',
        'resolved_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
