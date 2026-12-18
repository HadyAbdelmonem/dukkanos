<?php

namespace App\Modules\Identity\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property string|null $two_factor_secret
 * @property array<int, string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_verified_at
 * @property Carbon|null $email_verified_at
 * @property bool $is_platform_owner Phase 17: the platform-authority
 *                                   flag. Granted ONLY by
 *                                   PlatformOwnerSeeder — it is
 *                                   deliberately NOT in #[Fillable]
 *                                   and no form may set it.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The factory for this model. Set explicitly because the model lives
     * in the Identity module: the default factory-name guesser would look
     * for `Database\Factories\Modules\Identity\Models\UserFactory`.
     */
    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // Two-factor auth (F2.2): the secret and the recovery-code
            // hashes are encrypted at rest; a null stays null.
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_verified_at' => 'integer',
            'is_platform_owner' => 'boolean',
            // Self-service sign-up (18 Dec 2026): the mailed code's
            // expiry and send time are timestamps, not strings.
            'email_verification_expires_at' => 'datetime',
            'email_verification_sent_at' => 'datetime',
        ];
    }

    /** @return HasMany<BusinessMember, $this> */
    public function businessMembers(): HasMany
    {
        return $this->hasMany(BusinessMember::class);
    }

    /** Phase 17 (F17.1): platform authority, seeder-granted only. */
    public function isPlatformOwner(): bool
    {
        return (bool) $this->is_platform_owner;
    }

    /**
     * Arabic reset email with the shop name in the subject
     * (Phase 19, F19.4), through the configured mail transport.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /** 2FA is enabled once enrollment is confirmed with a current code. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null
            && $this->two_factor_secret !== null;
    }
}
