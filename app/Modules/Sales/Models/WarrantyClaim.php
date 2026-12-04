<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A warranty claim (F8.15) — the claim-status tracking on a
 * warranty card. Lifecycle: filed → in_review → approved →
 * resolved → closed; filed / in_review → rejected → closed.
 * Each status change is audited; the claim itself is never
 * edited in place beyond its status and resolution notes.
 *
 * @property int $id
 * @property int $business_id
 * @property int $warranty_id
 * @property string $status
 * @property string $description
 * @property string|null $resolution_notes
 * @property int|null $created_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 */
#[Fillable(['business_id', 'warranty_id', 'status', 'description', 'resolution_notes', 'created_by', 'decided_by', 'decided_at'])]
final class WarrantyClaim extends Model
{
    use BelongsToBusiness;

    public const STATUS_FILED = 'filed';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_FILED,
        self::STATUS_IN_REVIEW,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_RESOLVED,
        self::STATUS_CLOSED,
    ];

    /** The allowed next statuses for each current status. */
    public const TRANSITIONS = [
        self::STATUS_FILED => [self::STATUS_IN_REVIEW, self::STATUS_REJECTED],
        self::STATUS_IN_REVIEW => [self::STATUS_APPROVED, self::STATUS_REJECTED],
        self::STATUS_APPROVED => [self::STATUS_RESOLVED],
        self::STATUS_REJECTED => [self::STATUS_CLOSED],
        self::STATUS_RESOLVED => [self::STATUS_CLOSED],
        self::STATUS_CLOSED => [],
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Warranty, $this> */
    public function warranty(): BelongsTo
    {
        return $this->belongsTo(Warranty::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_FILED, self::STATUS_IN_REVIEW, self::STATUS_APPROVED, self::STATUS_RESOLVED], true);
    }
}
