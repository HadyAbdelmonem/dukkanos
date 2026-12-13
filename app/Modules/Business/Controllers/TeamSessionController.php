<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\RevokeMemberSessionsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Services\TeamSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner team sessions & devices (Phase 21, F21.1/F21.2).
 *
 * Everything is resolved through the business (foreign business
 * or member 404s), then the policy decides 403 vs allowed. Props
 * carry only the opaque session reference and parsed device —
 * never the raw session id, user agent or payload (P21-ADR-01).
 */
final class TeamSessionController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, int $member, TeamSessionService $sessions): Response
    {
        $business = $this->accessibleBusiness($business);
        $member = $this->memberOf($business, $member);

        Gate::authorize('viewSessions', $member);

        $target = $member->user;
        $currentSessionId = session()->getId();

        $active = $sessions->visibleSessions($business, $target, $currentSessionId);
        $activeReferences = $active->pluck('reference')->flip();

        return Inertia::render('Business/Members/Sessions', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
            ],
            'member' => [
                'id' => $member->id,
                'status' => $member->status,
                'is_self' => $member->user_id === $this->user()->getKey(),
                'user' => [
                    'id' => $target->id,
                    'name' => $target->name,
                    'email' => $target->email,
                ],
                'roles' => $member->memberRoles->map(fn ($assignment) => [
                    'role_name' => $assignment->role->name,
                    'template' => $assignment->role->template,
                ])->values(),
            ],
            'canRevoke' => Gate::allows('revokeSessions', $member),
            'sessions' => $active->map(fn (array $session) => [
                'reference' => $session['reference'],
                'ip_address' => $session['ip_address'],
                'device_type' => $session['device_type'],
                'browser' => $session['browser'],
                'os' => $session['os'],
                'started_at' => $session['started_at'],
                'last_activity_at' => $session['last_activity_at'],
                'is_current' => $session['is_current'],
                'is_new_device' => $session['is_new_device'],
                'two_factor_pending' => $session['two_factor_pending'],
            ])->values(),
            'history' => $sessions->visibleHistory($business, $target)
                ->map(fn ($row) => [
                    'id' => $row->id,
                    'reference' => $row->reference(),
                    'ip_address' => $row->ip_address,
                    'device_type' => $row->device_type ?? 'unknown',
                    'browser' => $row->browser ?? 'unknown',
                    'os' => $row->os ?? 'unknown',
                    'is_new_device' => (bool) $row->is_new_device,
                    'two_factor_required' => (bool) $row->two_factor_required,
                    'two_factor_pending' => $row->twoFactorPending()
                        && $activeReferences->has($row->reference()),
                    'logged_in_at' => $row->logged_in_at->toDateTimeString(),
                    'logged_out_at' => $row->logged_out_at?->toDateTimeString(),
                    'ended_reason' => $row->ended_reason,
                    'revoked_by_name' => $row->revoker?->name,
                    'is_active' => $activeReferences->has($row->reference()),
                ])->values(),
            'retentionDays' => max(1, (int) config('platform.login_history_retention_days', 90)),
        ]);
    }

    public function revoke(
        int $business,
        int $member,
        string $reference,
        Request $request,
        RevokeMemberSessionsAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $member = $this->memberOf($business, $member);

        Gate::authorize('revokeSessions', $member);

        $action(
            $business,
            $this->user(),
            $member,
            $reference,
            $this->reason($request),
            session()->getId(),
        );

        return back()->with('success', trans('members.session_revoked'));
    }

    public function revokeAll(
        int $business,
        int $member,
        Request $request,
        RevokeMemberSessionsAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $member = $this->memberOf($business, $member);

        Gate::authorize('revokeSessions', $member);

        $revoked = $action(
            $business,
            $this->user(),
            $member,
            null,
            $this->reason($request),
            session()->getId(),
        );

        return back()->with('success', trans(
            $revoked > 0 ? 'members.sessions_revoked' : 'members.no_sessions_to_revoke',
        ));
    }

    private function reason(Request $request): ?string
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = trim((string) ($validated['reason'] ?? ''));

        return $reason === '' ? null : $reason;
    }

    private function memberOf(Business $business, int $id): BusinessMember
    {
        /** @var BusinessMember $member */
        $member = $business->members()
            ->with(['user', 'memberRoles.role'])
            ->findOrFail($id);

        return $member;
    }
}
