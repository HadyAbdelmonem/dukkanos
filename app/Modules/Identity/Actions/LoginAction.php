<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\LoginHistoryRecorder;
use App\Shared\Audit\AuditLogger;
use App\Shared\Tenancy\TenantScope;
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
     * Failures allowed per IP alone, whatever the email. The email+IP
     * key below gives every account its own budget, so one address could
     * try a couple of passwords against every staff account of every shop
     * and never trip a limit (audit, 18 Dec 2026). 20 a minute is far
     * above a real cashier mistyping and far below a spray.
     */
    public const MAX_ATTEMPTS_PER_IP = 20;

    /**
     * @param  array{email: string, password: string, remember?: bool}  $credentials
     *
     * @throws ValidationException
     */
    public function __invoke(array $credentials, string $ip, ?Business $shop = null, ?string $userAgent = null): void
    {
        $key = $this->throttleKey($credentials['email'], $ip);
        $ipKey = $this->ipThrottleKey($ip);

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

        if (RateLimiter::tooManyAttempts($ipKey, self::MAX_ATTEMPTS_PER_IP)) {
            $seconds = RateLimiter::availableIn($ipKey);

            AuditLogger::record('auth.login_ip_locked', null, [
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
            RateLimiter::hit($ipKey, self::DECAY_SECONDS);

            AuditLogger::record(
                'auth.login_failed',
                User::query()->where('email', $credentials['email'])->first(),
                ['email' => ['old' => null, 'new' => $credentials['email']]],
            );

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        /** @var User $user */
        $user = Auth::user();

        // Suspended shop (Phase 17, F17.5): checked only AFTER
        // the password proved correct, so the refusal never
        // leaks a shop's status to someone who merely knows an
        // email. A member whose every active membership is in a
        // suspended shop is refused; a member of another active
        // shop still signs in (that shop's routes work, the
        // suspended shop's routes 403), and the platform owner
        // always signs in — he reactivates from the console.
        // Sign-in at a shop address (Phase 18, F18.4): checked
        // only AFTER the password proved correct, like the
        // suspension refusal below. A non-member is refused with
        // a clear message — never silently moved to a chooser —
        // and a member of a suspended shop is refused even when
        // another of his shops is active. The platform owner may
        // sign in at any address; he lands on the console.
        // Self-service sign-up (18 Dec 2026): an account whose email
        // was never confirmed cannot sign in. The message says exactly
        // what to do, and the verify screen can resend the code.
        if ($user->email_verified_at === null) {
            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => trans('auth.unverified'),
            ]);
        }

        if ($shop !== null && ! $user->isPlatformOwner()) {
            $refusal = $this->shopRefusal($user, $shop);

            if ($refusal !== null) {
                Auth::logout();
                session()->invalidate();
                session()->regenerateToken();

                AuditLogger::record('auth.login_refused_shop', $user, [
                    'email' => ['old' => null, 'new' => $credentials['email']],
                    'shop_slug' => ['old' => null, 'new' => $shop->subdomain],
                    'reason' => ['old' => null, 'new' => $refusal],
                ], $user);

                throw ValidationException::withMessages([
                    'email' => trans($refusal),
                ]);
            }
        }

        if ($this->onlySuspendedMemberships($user)) {
            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();

            AuditLogger::record('auth.login_refused_suspended', $user, [
                'email' => ['old' => null, 'new' => $credentials['email']],
            ], $user);

            throw ValidationException::withMessages([
                'email' => trans('platform.shop_suspended_message'),
            ]);
        }

        RateLimiter::clear($key);
        RateLimiter::clear($ipKey);

        session()->regenerate();

        // Phase 21 (F21.3): device history for this session,
        // attributed to the shop address used (or sole shop).
        // Written before any 2FA detour so a pending-challenge
        // session is visible and revocable (P21-ADR-02).
        app(LoginHistoryRecorder::class)->record(
            $user,
            session()->getId(),
            $ip,
            $userAgent,
            $shop,
        );

        AuditLogger::record('auth.login', $user, [], $user);
    }

    /** The refusal language key for this shop address, or null. */
    private function shopRefusal(User $user, Business $shop): ?string
    {
        $isMember = BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $shop->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->exists();

        if (! $isMember) {
            return 'platform.not_member_of_shop';
        }

        return $shop->isSuspended() ? 'platform.shop_suspended_message' : null;
    }

    private function onlySuspendedMemberships(User $user): bool
    {
        if ($user->isPlatformOwner()) {
            return false;
        }

        $statuses = BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_members.user_id', $user->getKey())
            ->where('business_members.status', BusinessMember::STATUS_ACTIVE)
            ->join('businesses', 'businesses.id', '=', 'business_members.business_id')
            ->pluck('businesses.status');

        return $statuses->isNotEmpty()
            && $statuses->every(fn ($status): bool => $status === Business::STATUS_SUSPENDED);
    }

    private function throttleKey(string $email, string $ip): string
    {
        return Str::lower($email).'|'.$ip;
    }

    private function ipThrottleKey(string $ip): string
    {
        return 'login-ip|'.$ip;
    }
}
