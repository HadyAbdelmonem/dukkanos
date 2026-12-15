<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An end-of-day close header (F9.8, E9.13/E9.14): one per business
 * per Africa/Cairo calendar day. The close posts NOTHING — it is a
 * report (the frozen snapshot lives on the lines) plus a lock.
 * `open` is a draft that can be recomputed; `locked` is frozen, and
 * a backdated posting on the locked date needs the
 * `day_close.post_backdated` permission (owner only).
 *
 * @property int $id
 * @property int $business_id
 * @property Carbon $date
 * @property string $status
 * @property int|null $locked_by
 * @property Carbon|null $locked_at
 * @property string|null $note
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'date', 'status', 'locked_by', 'locked_at', 'note', 'created_by'])]
final class DayClose extends Model
{
    use BelongsToBusiness;

    public const STATUS_OPEN = 'open';

    public const STATUS_LOCKED = 'locked';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_LOCKED,
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'locked_at' => 'datetime',
        ];
    }

    public function isLocked(): bool
    {
        return $this->status === self::STATUS_LOCKED;
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return HasMany<DayCloseLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(DayCloseLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The date as a Y-m-d string in the business timezone. */
    public function dateString(): string
    {
        return $this->date->toDateString();
    }
}
