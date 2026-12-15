<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Services\TeamSessionService;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\LoginHistoryRecorder;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Revoke a team member's shop-visible sessions (Phase 21, F21.2/
 * F21.4, P21-ADR-01).
 *
 * One session by opaque reference, or all sessions visible to
 * this shop. Deleting the session row refuses the device's next
 * request; rotating the remember token stops its recaller cookie
 * re-authenticating it. Guardrails enforced here as well as in
 * the policy, so no caller can bypass them:
 * - the platform owner's sessions are never revoked from a shop;
 * - the actor's own current session is refused (use logout);
 * - a reference that is not visible to this shop (another shop's
 *   session, a forged reference) is "not found", leaking nothing.
 * Every revocation is audited with actor, target, reference and
 * reason — never the raw session id.
 */
final class RevokeMemberSessionsAction extends Action
{
    /**
     * Args: Business, actor, member, reference (null = all
     * visible sessions), reason, current session id.
     *
     * @return int sessions revoked
     */
    protected function handle(mixed ...$args): int
    {
        /** @var Business $business */
        /** @var User $actor */
        /** @var BusinessMember $member */
        /** @var string|null $reference */
        /** @var string|null $reason */
        /** @var string $currentSessionId */
        [$business, $actor, $member, $reference, $reason, $currentSessionId] = $args;

        /** @var User $target */
        $target = $member->user;

        if ($target->isPlatformOwner()) {
            throw ValidationException::withMessages([
                'session' => trans('members.session_platform_owner_cannot_revoke'),
            ]);
        }

        $visible = app(TeamSessionService::class)
            ->visibleSessions($business, $target, $currentSessionId);

        if ($reference !== null) {
            $visible = $visible->where('reference', $reference)->values();

            if ($visible->isEmpty()) {
                throw ValidationException::withMessages([
                    'session' => trans('members.session_not_found'),
                ]);
            }
        }

        // The actor's own current session is ended by logout, not
        // from the team screen (F21.4). In revoke-all it is simply
        // excluded; named directly it is refused with a message.
        $current = $visible->firstWhere('is_current', true);

        if ($reference !== null && $current !== null
            && $actor->getKey() === $target->getKey()) {
            throw ValidationException::withMessages([
                'session' => trans('members.session_current_cannot_revoke'),
            ]);
        }

        $toRevoke = $actor->getKey() === $target->getKey()
            ? $visible->where('is_current', false)->values()
            : $visible;

        if ($toRevoke->isEmpty()) {
            return 0;
        }

        $sessionIds = $toRevoke->pluck('session_id')->all();

        $deleted = DB::table('sessions')
            ->whereIn('id', $sessionIds)
            ->where('user_id', $target->getKey())
            ->delete();

        if ($deleted === 0) {
            if ($reference !== null) {
                throw ValidationException::withMessages([
                    'session' => trans('members.session_not_found'),
                ]);
            }

            return 0;
        }

        // Kill remember-me recallers (F2.1 mechanism): the revoked
        // device must not silently sign itself back in.
        $target->forceFill(['remember_token' => Str::random(60)])->save();

        app(LoginHistoryRecorder::class)->closeMany(
            $sessionIds,
            LoginHistory::ENDED_REVOKED_BY_TEAM,
            $actor,
        );

        AuditLogger::record('members.sessions_revoked', $member, [
            'target_user_id' => ['old' => null, 'new' => (int) $target->getKey()],
            'session_references' => [
                'old' => null,
                'new' => $toRevoke->pluck('reference')->all(),
            ],
            'revoked_count' => ['old' => null, 'new' => $deleted],
            'reason' => ['old' => null, 'new' => $reason],
        ], $actor, (int) $business->getKey());

        return $deleted;
    }
}
