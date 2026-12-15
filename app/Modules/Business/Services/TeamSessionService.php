<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\UserAgentParser;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Shop-scoped view of a member's sessions and login history
 * (Phase 21, F21.1/F21.2, P21-ADR-01).
 *
 * Visibility rule: history rows attributed to this shop, plus
 * unattributed rows/sessions when the member's only active
 * membership is this shop. Rows attributed to another shop are
 * never returned — not listed, not counted, not revocable here.
 * Raw session ids never leave this service: callers get an opaque
 * hash-prefix reference, and revocation resolves the reference
 * back to a session row server-side.
 */
final class TeamSessionService
{
    /**
     * Active sessions of the member visible to this shop.
     *
     * @return Collection<int, array{
     *     reference: string, session_id: string, ip_address: string|null,
     *     device_type: string, browser: string, os: string,
     *     started_at: string|null, last_activity_at: string,
     *     is_current: bool, is_new_device: bool, two_factor_pending: bool,
     *     history_id: int|null
     * }>
     */
    public function visibleSessions(Business $business, User $member, string $currentSessionId): Collection
    {
        $soleShop = $this->soleActiveBusinessId($member) === (int) $business->getKey();
        $lifetime = max(1, (int) config('session.lifetime', 120));
        $activeSince = now()->subMinutes($lifetime)->timestamp;

        $historyByHash = $this->visibleHistoryQuery($business, $member, $soleShop)
            ->get()
            ->keyBy('session_id_hash');

        // Every history row of this user (any shop) is needed only
        // to EXCLUDE sessions attributed elsewhere; those rows
        // themselves are never exposed.
        $attributedElsewhere = LoginHistory::query()
            ->where('user_id', $member->getKey())
            ->whereNotNull('business_id')
            ->where('business_id', '!=', $business->getKey())
            ->pluck('session_id_hash')
            ->flip();

        return DB::table('sessions')
            ->where('user_id', $member->getKey())
            ->where('last_activity', '>=', $activeSince)
            ->orderByDesc('last_activity')
            ->limit(100)
            ->get()
            ->filter(function ($row) use ($historyByHash, $attributedElsewhere, $soleShop): bool {
                $hash = LoginHistory::hashSessionId((string) $row->id);

                if ($attributedElsewhere->has($hash)) {
                    return false;
                }

                // Attributed to this shop (or unattributed with sole
                // membership): visible. No history row at all
                // (legacy/pre-Phase-21 session): visible only when
                // this is the member's only shop.
                return $historyByHash->has($hash) || $soleShop;
            })
            ->map(function ($row) use ($historyByHash, $currentSessionId): array {
                $hash = LoginHistory::hashSessionId((string) $row->id);
                /** @var LoginHistory|null $history */
                $history = $historyByHash->get($hash);
                $device = $history !== null
                    ? [
                        'device_type' => $history->device_type ?? 'unknown',
                        'browser' => $history->browser ?? 'unknown',
                        'os' => $history->os ?? 'unknown',
                    ]
                    : UserAgentParser::parse($row->user_agent);

                return [
                    'reference' => substr($hash, 0, 16),
                    'session_id' => (string) $row->id,
                    'ip_address' => $row->ip_address !== null ? (string) $row->ip_address : null,
                    'device_type' => $device['device_type'],
                    'browser' => $device['browser'],
                    'os' => $device['os'],
                    'started_at' => $history !== null ? $history->logged_in_at->toDateTimeString() : null,
                    'last_activity_at' => Carbon::createFromTimestamp((int) $row->last_activity)
                        ->setTimezone(config('app.timezone'))
                        ->toDateTimeString(),
                    'is_current' => (string) $row->id === $currentSessionId,
                    'is_new_device' => $history !== null && $history->is_new_device,
                    'two_factor_pending' => $history?->twoFactorPending() ?? false,
                    'history_id' => $history !== null ? (int) $history->getKey() : null,
                ];
            })
            ->values();
    }

    /**
     * Retained login history visible to this shop, newest first.
     *
     * @return Collection<int, LoginHistory>
     */
    public function visibleHistory(Business $business, User $member, int $limit = 100): Collection
    {
        $soleShop = $this->soleActiveBusinessId($member) === (int) $business->getKey();

        return $this->visibleHistoryQuery($business, $member, $soleShop)
            ->with('revoker:id,name')
            ->orderByDesc('logged_in_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Per-member summary for the team screen (F21.1): active
     * session count and last activity, shop-scoped like the rest.
     *
     * @param  Collection<int, BusinessMember>  $members
     * @return array<int, array{active_sessions: int, last_activity_at: string|null}>
     *                                                                                keyed by user id
     */
    public function summaries(Business $business, Collection $members, string $currentSessionId): array
    {
        $summaries = [];

        foreach ($members as $member) {
            $user = $member->user;

            if ($user === null || $user->isPlatformOwner()) {
                $summaries[(int) $member->user_id] = [
                    'active_sessions' => 0,
                    'last_activity_at' => null,
                ];

                continue;
            }

            $sessions = $this->visibleSessions($business, $user, $currentSessionId);
            $history = $this->visibleHistory($business, $user, 1)->first();

            $lastActivity = $sessions->max('last_activity_at')
                ?? $history?->logged_in_at?->toDateTimeString();

            $summaries[(int) $member->user_id] = [
                'active_sessions' => $sessions->count(),
                'last_activity_at' => $lastActivity,
            ];
        }

        return $summaries;
    }

    /** The member's only active business id, or null when 0 or 2+. */
    public function soleActiveBusinessId(User $user): ?int
    {
        $memberships = BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('user_id', $user->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->pluck('business_id');

        return $memberships->count() === 1 ? (int) $memberships->first() : null;
    }

    /**
     * History rows this shop may see for the member.
     *
     * @return Builder<LoginHistory>
     */
    private function visibleHistoryQuery(Business $business, User $member, bool $soleShop)
    {
        return LoginHistory::query()
            ->where('user_id', $member->getKey())
            ->where(function ($query) use ($business, $soleShop): void {
                $query->where('business_id', $business->getKey());

                if ($soleShop) {
                    $query->orWhereNull('business_id');
                }
            });
    }
}
