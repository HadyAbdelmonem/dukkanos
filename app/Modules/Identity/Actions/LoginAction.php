<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Authenticate a user (F2.1).
 *
 * Deliberately NOT a base `Action`: the base class wraps `handle()` in
 * a database transaction, and a failed login must still record its
 * throttle hit and its `auth.login_failed` audit row — a transaction
 * rollback on the very failure being recorded would erase both. Login
 * writes nothing that needs atomicity (the attempt is a read; the
 * audit row is a single insert).
 *
 * Throttling: 5 attempts / 60 seconds per (email, IP). The throttle
 * is cleared on a successful login. Lockout and bad-credentials
 * replies are both validation errors on `email`.
 */
final class LoginAction
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    /**
     * @param  array{email: string, password: string, remember?: bool}  $credentials
     *
     * @throws ValidationException
     */
    public function __invoke(array $credentials, string $ip): void
    {
        $key = $this->throttleKey($credentials['email'], $ip);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            AuditLogger::record('auth.login_locked', null, [
                'email' => ['old' => null, 'new' => $credentials['email']],
                'seconds' => ['old' => null, 'new' => $seconds],
            ]);

            throw ValidationException::withMessages([
                'email' => trans('auth.throttle', ['seconds' => $seconds]),
            ]);
        }

        if (! Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ], $credentials['remember'] ?? false)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            AuditLogger::record(
                'auth.login_failed',
                User::query()->where('email', $credentials['email'])->first(),
                ['email' => ['old' => null, 'new' => $credentials['email']]],
            );

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($key);

        session()->regenerate();

        /** @var User $user */
        $user = Auth::user();

        AuditLogger::record('auth.login', $user, [], $user);
    }

    private function throttleKey(string $email, string $ip): string
    {
        return Str::lower($email).'|'.$ip;
    }
}
