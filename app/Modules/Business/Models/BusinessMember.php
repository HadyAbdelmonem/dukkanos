<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\BusinessMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A user's membership in a business (F2.4). Only an `active`
 * membership grants anything (see PermissionService): invited,
 * suspended, and declined members get no access.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $status
 * @property Carbon|null $invited_at
 * @property Carbon|null $joined_at
 */
#[Fillable(['business_id', 'user_id', 'status', 'invited_at', 'joined_at'])]
final class BusinessMember extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<BusinessMemberFactory> */
    use HasFactory;

    public const STATUS_INVITED = 'invited';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_DECLINED = 'declined';

    /**
     * The factory for this model. Set explicitly because the model lives
     * in the Business module (see Business::newFactory()).
     */
    protected static function newFactory(): BusinessMemberFactory
    {
        return BusinessMemberFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invited_at' => 'datetime',
            'joined_at' => 'datetime',
        ];
    }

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

    /** @return HasMany<MemberRole, $this> */
    public function memberRoles(): HasMany
    {
        return $this->hasMany(MemberRole::class);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'member_roles', 'business_member_id', 'role_id')
            ->withPivot(['branch_id', 'warehouse_id', 'cash_account_id'])
            ->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
