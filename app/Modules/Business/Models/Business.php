<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Models\DocumentSequence;
use App\Modules\Inventory\Models\Warehouse;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A tenant business (F2.3). One business = one tenant; every
 * tenant-owned table carries `business_id` from day one.
 *
 * Access is by membership (F2.4): a user sees a business only
 * while they hold an active `business_members` row for it, and
 * what they can do there comes from their roles. There is no
 * owner column — the creator is simply the first member, holding
 * the Owner template role.
 *
 * @property int $id
 * @property string $name
 * @property string $activity_preset
 * @property string $base_currency
 * @property string $timezone
 * @property string $status
 * @property bool $is_sandbox
 * @property Carbon|null $restore_lock_at
 */
#[Fillable(['name', 'activity_preset', 'base_currency', 'timezone', 'status', 'is_sandbox', 'restore_lock_at'])]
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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_sandbox' => 'boolean',
            'restore_lock_at' => 'datetime',
        ];
    }

    /** @return HasMany<BusinessMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(BusinessMember::class);
    }

    /** @return HasMany<Role, $this> */
    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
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

    /** @return HasMany<Warehouse, $this> */
    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    /** @return HasMany<DocumentSequence, $this> */
    public function sequences(): HasMany
    {
        return $this->hasMany(DocumentSequence::class);
    }

    /** @return HasMany<CashAccount, $this> */
    public function cashAccounts(): HasMany
    {
        return $this->hasMany(CashAccount::class);
    }

    /** @return HasMany<ApprovalRule, $this> */
    public function approvalRules(): HasMany
    {
        return $this->hasMany(ApprovalRule::class);
    }

    /** @param  Builder<Business>  $query */
    public function scopeActive($query): void
    {
        $query->where('status', self::STATUS_ACTIVE);
    }

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }
}
