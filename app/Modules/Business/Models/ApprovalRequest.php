<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Approval request (F2.9, E2.7). The maker-checker record: who
 * asked, what is being approved (polymorphic approvable), the
 * amount, who decided, with what reason, and when. A decided
 * request is never edited — a new request is made instead.
 *
 * @property int $id
 * @property int $business_id
 * @property string $approvable_type
 * @property int $approvable_id
 * @property string $action
 * @property string $amount
 * @property int $maker_user_id
 * @property string $status
 * @property int|null $checker_user_id
 * @property string|null $reason
 * @property string|null $decided_at
 */
#[Fillable(['business_id', 'approvable_type', 'approvable_id', 'action', 'amount', 'maker_user_id', 'status', 'checker_user_id', 'reason', 'decided_at'])]
final class ApprovalRequest extends Model
{
    use BelongsToBusiness;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
    ];

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return MorphTo<Model, $this> */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'maker_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checker_user_id');
    }
}
