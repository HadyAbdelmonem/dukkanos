<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One authenticated session's device history (Phase 21, F21.3).
 *
 * `session_id_hash` is SHA-256 of the session id — the raw id is a
 * bearer credential and is never stored or exposed (P21-ADR-01).
 * `business_id` is the sign-in shop attribution that scopes the
 * shop owner's view; null means unattributed (apex sign-in by a
 * multi-shop user, or the platform owner).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $business_id
 * @property string $session_id_hash
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $device_type
 * @property string|null $browser
 * @property string|null $os
 * @property bool $is_new_device
 * @property bool $two_factor_required
 * @property Carbon|null $two_factor_satisfied_at
 * @property Carbon $logged_in_at
 * @property Carbon|null $logged_out_at
 * @property string|null $ended_reason
 * @property int|null $revoked_by
 */
#[Fillable([
    'user_id', 'business_id', 'session_id_hash', 'ip_address', 'user_agent',
    'device_type', 'browser', 'os', 'is_new_device', 'two_factor_required',
    'two_factor_satisfied_at', 'logged_in_at', 'logged_out_at',
    'ended_reason', 'revoked_by',
])]
final class LoginHistory extends Model
{
    protected $table = 'login_history';

    public const ENDED_LOGOUT = 'logout';

    public const ENDED_REVOKED_BY_SELF = 'revoked_by_self';

    public const ENDED_REVOKED_BY_TEAM = 'revoked_by_team';

    public const ENDED_SHOP_SUSPENDED = 'shop_suspended';

    public const ENDED_SESSION_ROTATED = 'session_rotated';

    /** Hash a raw session id for storage/lookup. */
    public static function hashSessionId(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    /** Opaque reference safe to show another person / audit. */
    public function reference(): string
    {
        return substr($this->session_id_hash, 0, 16);
    }

    /** Still waiting on the 2FA challenge/enrollment. */
    public function twoFactorPending(): bool
    {
        return $this->two_factor_required && $this->two_factor_satisfied_at === null;
    }

    protected function casts(): array
    {
        return [
            'is_new_device' => 'boolean',
            'two_factor_required' => 'boolean',
            'two_factor_satisfied_at' => 'datetime',
            'logged_in_at' => 'datetime',
            'logged_out_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<User, $this> */
    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }
}
