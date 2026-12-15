<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Two-factor authentication (F2.2, in-house TOTP).
 *
 * The bridge between the HTTP layer and the framework-free `Totp`
 * class. It owns the enrollment lifecycle, the recovery codes, the
 * session-only challenge flag, and owner enforcement.
 *
 * - The secret is stored encrypted (Laravel `encrypted` cast) and is
 *   shown to the user only as a QR code / manual-entry text during
 *   enrollment — never again, and never in a recovery-codes response.
 * - The challenge flag lives only in the session
 *   (`two_factor.authenticated_at`): a new login — including a
 *   "remember me" restore — starts without it, so remember-me never
 *   bypasses 2FA.
 * - Replay protection: `Totp::verify` accepts a counter only when it
 *   is strictly newer than the last accepted one, and the accepted
 *   counter's timestamp is stored in `two_factor_last_verified_at`.
 * - Recovery codes are 8 × `XXXXX-XXXXX`, bcrypt-hashed, single-use.
 */
final class TwoFactorService
{
    public const CHALLENGE_SESSION_KEY = 'two_factor.authenticated_at';

    public const RECOVERY_CODE_COUNT = 8;

    public function generateSecret(): string
    {
        return Totp::generateSecret();
    }

    public function otpauthUrl(User $user, string $secret): string
    {
        return Totp::otpauthUrl('Dukkan', $user->email, $secret);
    }

    /**
     * Start (or resume) enrollment. An existing unconfirmed secret is
     * reused, so refreshing the enroll page does not invalidate a QR
     * the user already scanned.
     */
    public function beginEnrollment(User $user): string
    {
        if ($user->two_factor_secret !== null && $user->two_factor_confirmed_at === null) {
            return $user->two_factor_secret;
        }

        $secret = $this->generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_verified_at' => null,
        ])->save();

        return $secret;
    }

    /**
     * Confirm enrollment with a current code.
     *
     * @return array<int, string>|null the 8 recovery codes (plaintext,
     *                                 shown once) or null when the code
     *                                 is wrong, expired, a replay, or
     *                                 enrollment is already confirmed.
     */
    public function confirmEnrollment(User $user, string $code, ?int $now = null): ?array
    {
        if ($user->hasTwoFactorEnabled()) {
            return null;
        }

        $secret = $user->two_factor_secret;

        if ($secret === null) {
            return null;
        }

        $accepted = Totp::verify($secret, trim($code), $this->lastAcceptedCounter($user), $now);

        if ($accepted === null) {
            return null;
        }

        $codes = $this->freshRecoveryCodes();

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $this->hashRecoveryCodes($codes),
            'two_factor_last_verified_at' => $accepted * Totp::STEP_SECONDS,
        ])->save();

        $this->markChallengeComplete();

        return $codes;
    }

    /**
     * Verify a challenge code (TOTP first, then a recovery code).
     *
     * @return 'totp'|'recovery'|null how the challenge was satisfied,
     *                                or null when the code is wrong,
     *                                expired, or already used.
     */
    public function verifyChallenge(User $user, string $code, ?int $now = null): ?string
    {
        $code = trim($code);
        $secret = $user->two_factor_secret;

        if ($secret !== null && $user->two_factor_confirmed_at !== null) {
            $accepted = Totp::verify($secret, $code, $this->lastAcceptedCounter($user), $now);

            if ($accepted !== null) {
                $user->forceFill([
                    'two_factor_last_verified_at' => $accepted * Totp::STEP_SECONDS,
                ])->save();

                $this->markChallengeComplete();

                return 'totp';
            }
        }

        if ($this->consumeRecoveryCode($user, $code)) {
            return 'recovery';
        }

        return null;
    }

    /** Replace the recovery codes with a fresh set; returns them plaintext. */
    /** @return array<int, string> */
    public function generateRecoveryCodes(User $user): array
    {
        $codes = $this->freshRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $this->hashRecoveryCodes($codes),
        ])->save();

        return $codes;
    }

    /** Clear every 2FA column and drop the challenge flag. */
    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_verified_at' => null,
        ])->save();

        session()->forget(self::CHALLENGE_SESSION_KEY);
    }

    /**
     * An owner without 2FA must enroll (when enforcement is on).
     * "Owner" means holding the Owner template role in any business
     * (F2.4 — the provisional `is_owner` flag is gone). The
     * platform owner (Phase 17) is held to the same rule: the
     * console is the only cross-tenant surface.
     */
    public function requiresEnrollment(User $user): bool
    {
        return (bool) config('two_factor.owner_enforced', true)
            && ($user->isPlatformOwner()
                || app(PermissionService::class)->isOwnerAnywhere($user))
            && ! $user->hasTwoFactorEnabled();
    }

    /** A 2FA user without a satisfied challenge must pass the challenge. */
    public function requiresChallenge(User $user): bool
    {
        return $user->hasTwoFactorEnabled() && ! $this->isChallengeComplete();
    }

    public function markChallengeComplete(): void
    {
        session()->put(self::CHALLENGE_SESSION_KEY, time());
    }

    public function isChallengeComplete(): bool
    {
        return session()->has(self::CHALLENGE_SESSION_KEY);
    }

    /**
     * The current TOTP code for a user — a test helper only (the plan
     * requires tests to prove a code, and the code is only visible to
     * someone holding the secret).
     *
     * @throws InvalidArgumentException when the user has no secret yet.
     */
    public function currentCode(User $user, ?int $now = null): string
    {
        $secret = $user->two_factor_secret;

        if ($secret === null) {
            throw new InvalidArgumentException('User has no two-factor secret.');
        }

        $now ??= time();

        return Totp::codeForCounter($secret, (int) floor($now / Totp::STEP_SECONDS));
    }

    private function lastAcceptedCounter(User $user): ?int
    {
        $last = $user->two_factor_last_verified_at;

        return $last === null ? null : (int) floor($last / Totp::STEP_SECONDS);
    }

    private function consumeRecoveryCode(User $user, string $code): bool
    {
        $hashes = $user->two_factor_recovery_codes ?? [];

        foreach ($hashes as $index => $hash) {
            if (Hash::check(Str::upper($code), $hash)) {
                unset($hashes[$index]);

                $user->forceFill([
                    'two_factor_recovery_codes' => array_values($hashes),
                ])->save();

                $this->markChallengeComplete();

                return true;
            }
        }

        return false;
    }

    /** @return array<int, string> */
    private function freshRecoveryCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $codes[] = Str::upper(Str::random(5)).'-'.Str::upper(Str::random(5));
        }

        return $codes;
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<int, string>
     */
    private function hashRecoveryCodes(array $codes): array
    {
        return array_map(fn (string $code): string => Hash::make($code), $codes);
    }
}
