<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\UserAgentParser;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Support\Collection;

/**
 * Writes and closes login-history rows (Phase 21, F21.3/F21.5,
 * P21-ADR-01/02).
 *
 * Attribution: the shop whose address was used, else the user's
 * sole active membership, else null. The platform owner is never
 * attributed to a shop, so no shop screen can list his devices.
 *
 * Recording must never break sign-in: callers wrap nothing, but
 * every write here is a plain insert/update on its own table.
 */
final class LoginHistoryRecorder
{
    public const SESSION_MARKER = 'login_history_hash';

    /** Days a device/IP counts as "seen" for the new-device flag. */
    public const NEW_DEVICE_WINDOW_DAYS = 30;

    /**
     * Record a fresh authenticated session. Idempotent per session
     * id: a second call for the same session returns the row.
     */
    public function record(
        User $user,
        string $sessionId,
        ?string $ipAddress,
        ?string $userAgent,
        ?Business $shop = null,
    ): LoginHistory {
        $hash = LoginHistory::hashSessionId($sessionId);

        $existing = LoginHistory::query()->where('session_id_hash', $hash)->first();

        if ($existing !== null) {
            $this->markSession($hash);

            return $existing;
        }

        $businessId = $this->attributeBusinessId($user, $shop);
        $device = UserAgentParser::parse($userAgent);
        $twoFactor = app(TwoFactorService::class);
        $required = $twoFactor->requiresEnrollment($user)
            || $user->hasTwoFactorEnabled();

        $row = LoginHistory::create([
            'user_id' => $user->getKey(),
            'business_id' => $businessId,
            'session_id_hash' => $hash,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'device_type' => $device['device_type'],
            'browser' => $device['browser'],
            'os' => $device['os'],
            'is_new_device' => $this->isNewDevice($user, $businessId, $ipAddress, $device),
            'two_factor_required' => $required,
            // No 2FA owed: satisfied from the start. Owed: stamped
            // when the challenge/enrollment completes.
            'two_factor_satisfied_at' => $required ? null : now(),
            'logged_in_at' => now(),
        ]);

        $this->markSession($hash);

        return $row;
    }

    /**
     * Carry a history row across a session-id rotation (2FA
     * satisfied, invitation acceptance): same sign-in, new id.
     * Falls back to recording fresh when no row exists.
     */
    public function rotate(
        User $user,
        string $oldSessionId,
        string $newSessionId,
        ?string $ipAddress,
        ?string $userAgent,
        ?Business $shop = null,
    ): LoginHistory {
        if ($oldSessionId === $newSessionId) {
            return $this->record($user, $newSessionId, $ipAddress, $userAgent, $shop);
        }

        $row = LoginHistory::query()
            ->where('session_id_hash', LoginHistory::hashSessionId($oldSessionId))
            ->where('user_id', $user->getKey())
            ->first();

        if ($row === null) {
            return $this->record($user, $newSessionId, $ipAddress, $userAgent, $shop);
        }

        $hash = LoginHistory::hashSessionId($newSessionId);

        // A row for the new id can only be this same sign-in
        // recorded twice; drop it so the unique hash holds.
        LoginHistory::query()->where('session_id_hash', $hash)
            ->whereKeyNot($row->getKey())->delete();

        $row->forceFill([
            'session_id_hash' => $hash,
            'business_id' => $row->business_id
                ?? $this->attributeBusinessId($user, $shop),
        ])->save();

        $this->markSession($hash);

        return $row;
    }

    /** Stamp 2FA satisfaction on the current session's row. */
    public function markTwoFactorSatisfied(User $user, string $sessionId): void
    {
        LoginHistory::query()
            ->where('session_id_hash', LoginHistory::hashSessionId($sessionId))
            ->where('user_id', $user->getKey())
            ->whereNull('two_factor_satisfied_at')
            ->update(['two_factor_satisfied_at' => now()]);
    }

    /**
     * 2FA satisfied (challenge verified or enrollment confirmed):
     * rotate the session id — a privilege change — and stamp the
     * history row, carrying it to the new id (P21-ADR-02). The
     * challenge flag and intended URL migrate with the session.
     */
    public function twoFactorSatisfied(User $user, ?Business $shop = null): void
    {
        $oldId = session()->getId();

        session()->regenerate();

        $this->rotate(
            $user,
            $oldId,
            session()->getId(),
            request()->ip(),
            request()->userAgent(),
            $shop,
        );
        $this->markTwoFactorSatisfied($user, session()->getId());
    }

    /** Close one session's row (logout / revocation). */
    public function close(
        string $sessionId,
        string $reason,
        ?User $revokedBy = null,
    ): void {
        LoginHistory::query()
            ->where('session_id_hash', LoginHistory::hashSessionId($sessionId))
            ->whereNull('logged_out_at')
            ->update([
                'logged_out_at' => now(),
                'ended_reason' => $reason,
                'revoked_by' => $revokedBy?->getKey(),
            ]);
    }

    /**
     * Close the rows of many deleted sessions at once (revoke-all,
     * shop suspension). Matches by hash, any attribution: the
     * session row is gone, so its history row is ended wherever it
     * was attributed.
     *
     * @param  Collection<int, string>|array<int, string>  $sessionIds
     */
    public function closeMany(iterable $sessionIds, string $reason, ?User $revokedBy = null): void
    {
        $hashes = collect($sessionIds)
            ->map(fn (string $id): string => LoginHistory::hashSessionId($id))
            ->values()
            ->all();

        if ($hashes === []) {
            return;
        }

        LoginHistory::query()
            ->whereIn('session_id_hash', $hashes)
            ->whereNull('logged_out_at')
            ->update([
                'logged_out_at' => now(),
                'ended_reason' => $reason,
                'revoked_by' => $revokedBy?->getKey(),
            ]);
    }

    /** Retention prune (F21.3): rows older than the window go. */
    public function prune(): int
    {
        $days = max(1, (int) config('platform.login_history_retention_days', 90));

        return LoginHistory::query()
            ->where('logged_in_at', '<', now()->subDays($days))
            ->delete();
    }

    /**
     * The shop this sign-in belongs to: explicit shop address,
     * else sole active membership, else null. The platform owner
     * is never attributed (P21-ADR-01 rule 4).
     */
    public function attributeBusinessId(User $user, ?Business $shop = null): ?int
    {
        if ($user->isPlatformOwner()) {
            return null;
        }

        if ($shop !== null) {
            return (int) $shop->getKey();
        }

        $memberships = BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('user_id', $user->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->pluck('business_id');

        return $memberships->count() === 1 ? (int) $memberships->first() : null;
    }

    /**
     * F21.5: IP or parsed device unseen for this user in the last
     * 30 days, compared only within the same attribution scope so
     * the flag leaks nothing about other shops.
     *
     * @param  array{device_type: string, browser: string, os: string}  $device
     */
    private function isNewDevice(User $user, ?int $businessId, ?string $ipAddress, array $device): bool
    {
        $prior = LoginHistory::query()
            ->where('user_id', $user->getKey())
            ->where('logged_in_at', '>=', now()->subDays(self::NEW_DEVICE_WINDOW_DAYS))
            ->when(
                $businessId !== null,
                fn ($query) => $query->where(
                    fn ($inner) => $inner->where('business_id', $businessId)
                        ->orWhereNull('business_id'),
                ),
                fn ($query) => $query->whereNull('business_id'),
            )
            ->get(['ip_address', 'device_type', 'browser', 'os']);

        $ipSeen = $ipAddress !== null
            && $prior->contains(fn (LoginHistory $row): bool => $row->ip_address === $ipAddress);
        $deviceSeen = $prior->contains(
            fn (LoginHistory $row): bool => $row->device_type === $device['device_type']
                && $row->browser === $device['browser']
                && $row->os === $device['os'],
        );

        return ! $ipSeen || ! $deviceSeen;
    }

    /** Marker so the recorder middleware skips known sessions. */
    private function markSession(string $hash): void
    {
        if (session()->isStarted()) {
            session()->put(self::SESSION_MARKER, $hash);
        }
    }
}
