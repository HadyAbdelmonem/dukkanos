<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Models\DocumentSequence;
use App\Modules\Identity\Models\User;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A tenant business (F2.3). One business = one tenant; every
 * tenant-owned table carries `business_id` from day one.
 *
 * `owner_user_id` is PROVISIONAL (plan §0.4): F2.4 migrates it into
 * `business_members` (Owner role) and drops the column.
 *
 * @property int $id
 * @property string $name
 * @property string $activity_preset
 * @property string $base_currency
 * @property string $timezone
 * @property string $status
 * @property int $owner_user_id
 */
#[Fillable(['name', 'activity_preset', 'base_currency', 'timezone', 'status', 'owner_user_id'])]
final class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    /** Activity presets are labels, never behaviour switches. */
    public const ACTIVITY_PRESETS = ['electrical', 'grocery', 'general'];

    /**
     * The factory for this model. Set explicitly because the model lives
     * in the Business module: the default factory-name guesser would look
     * for `Database\Factories\Modules\Business\Models\BusinessFactory`.
     */
    protected static function newFactory(): BusinessFactory
    {
        return BusinessFactory::new();
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** @return HasOne<BusinessSettings, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(BusinessSettings::class);
    }

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /** @return HasMany<DocumentSequence, $this> */
    public function sequences(): HasMany
    {
        return $this->hasMany(DocumentSequence::class);
    }

    /** @param  Builder<Business>  $query */
    public function scopeActive($query): void
    {
        $query->where('status', self::STATUS_ACTIVE);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner_user_id === $user->getKey();
    }

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }
}
