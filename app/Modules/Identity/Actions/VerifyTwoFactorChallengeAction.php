<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\LoginHistoryRecorder;
use App\Modules\Identity\Services\TwoFactorService;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Verify a 2FA challenge code (F2.2) — a current TOTP code or one of
 * the 8 recovery codes. On success the session challenge flag is set
 * (by the service). On failure a validation error is thrown and the
 * failure is audited; the attempted code is never logged.
 *
 * Deliberately NOT a base `Action` (same reason as LoginAction in
 * F2.1): the base class wraps `handle()` in a database transaction,
 * and a failure must still record its throttle hit and its
 * `auth.two_factor_challenge_failed` audit row — a transaction
 * rollback on the very failure being recorded would erase both.
 *
 * Throttling: 5 attempts / 60 seconds per user. A 6-digit code has a
 * 90-second validity window (the ±1-step window), so 5 attempts a
 * minute leaves brute force negligible — and matches the login
 * throttle (F2.1).
 */
final class VerifyTwoFactorChallengeAction
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function __invoke(User $user, string $code): bool
    {
        $key = $this->throttleKey($user);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            AuditLogger::record('auth.two_factor_challenge_locked', $user, [
                'seconds' => ['old' => null, 'new' => $seconds],
            ], $user);

            throw ValidationException::withMessages([
                'code' => trans('two_factor.throttle', ['seconds' => $seconds]),
            ]);
        }

        $satisfiedBy = $this->twoFactor->verifyChallenge($user, $code);

        if ($satisfiedBy === null) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            AuditLogger::record('auth.two_factor_challenge_failed', $user, [], $user);

            throw ValidationException::withMessages([
                'code' => trans('two_factor.invalid_code'),
            ]);
        }

        RateLimiter::clear($key);

        // Phase 21: rotate the session id on the privilege
        // change and stamp the device-history row.
        app(LoginHistoryRecorder::class)->twoFactorSatisfied($user);

        if ($satisfiedBy === 'recovery') {
            AuditLogger::record('auth.two_factor_recovery_code_used', $user, [], $user);
        }

        return true;
    }

    private function throttleKey(User $user): string
    {
        return 'two-factor-challenge:'.$user->getKey();
    }
}
