<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One invitation into a business (Phase 19, F19.1/F19.2).
 *
 * The raw token exists only in the emailed link; `token_hash`
 * (SHA-256) is all that is stored and it is hidden from
 * serialisation. A pending invitation grants nothing: for an
 * unknown email there is no `users` row and no membership until
 * acceptance creates both; for an existing account the membership
 * is created only when that account confirms while signed in.
 * Legacy pre-Phase-19 `business_members` rows in `invited` status
 * keep their old accept/decline path untouched.
 *
 * @property int $id
 * @property int $business_id
 * @property string $email
 * @property string|null $name
 * @property int $role_id
 * @property int|null $branch_id
 * @property int|null $warehouse_id
 * @property int|null $cash_account_id
 * @property int $invited_by
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property int|null $accepted_user_id
 * @property Carbon|null $revoked_at
 * @property Carbon|null $replaced_at
 * @property Carbon|null $last_sent_at
 * @property int $send_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'business_id', 'email', 'name', 'role_id', 'branch_id',
    'warehouse_id', 'cash_account_id', 'invited_by', 'token_hash',
    'expires_at', 'accepted_at', 'accepted_user_id', 'revoked_at',
    'replaced_at', 'last_sent_at', 'send_count',
])]
#[Hidden(['token_hash'])]
final class BusinessInvitation extends Model
{
    use BelongsToBusiness;

    public const STATE_PENDING = 'pending';

    public const STATE_ACCEPTED = 'accepted';

    public const STATE_REVOKED = 'revoked';

    public const STATE_REPLACED = 'replaced';

    public const STATE_EXPIRED = 'expired';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'replaced_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'send_count' => 'integer',
        ];
    }

    public static function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    /** Distinct refusal state, in the order a replay is judged. */
    public function state(): string
    {
        if ($this->accepted_at !== null) {
            return self::STATE_ACCEPTED;
        }

        if ($this->revoked_at !== null) {
            return self::STATE_REVOKED;
        }

        if ($this->replaced_at !== null) {
            return self::STATE_REPLACED;
        }

        if ($this->expires_at->isPast()) {
            return self::STATE_EXPIRED;
        }

        return self::STATE_PENDING;
    }

    public function isPending(): bool
    {
        return $this->state() === self::STATE_PENDING;
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
