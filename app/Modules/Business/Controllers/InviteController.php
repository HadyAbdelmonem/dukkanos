<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Modules\Business\Actions\AcceptInviteAction;
use App\Modules\Business\Actions\DeclineInviteAction;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My invites (F2.4). A user sees only their own pending invites —
 * the member row is resolved by (id, acting user), so another
 * user's invite 404s.
 */
final class InviteController extends Controller
{
    public function index(): Response
    {
        $invites = BusinessMember::query()
            ->where('user_id', $this->user()->getKey())
            ->where('status', BusinessMember::STATUS_INVITED)
            ->with(['business', 'memberRoles.role'])
            ->orderByDesc('invited_at')
            ->get();

        // Who sent each invite: there is no invited_by column, but
        // the members.invited audit row records the inviter. The
        // tenant scope is bypassed because my invites may span
        // businesses; the query is pinned to my own invite ids.
        $inviters = AuditLog::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('action', 'members.invited')
            ->where('auditable_type', BusinessMember::class)
            ->whereIn('auditable_id', $invites->pluck('id'))
            ->with('user:id,name')
            ->get()
            ->keyBy('auditable_id');

        $members = $invites
            ->map(fn (BusinessMember $member) => [
                'kind' => 'member',
                'id' => $member->id,
                'business' => [
                    'id' => $member->business->id,
                    'name' => $member->business->name,
                ],
                'roles' => $member->memberRoles->map(fn ($assignment) => [
                    'role_name' => $assignment->role->name,
                    'template' => $assignment->role->template,
                    'branch_id' => $assignment->branch_id,
                ])->values(),
                'invited_at' => $member->invited_at?->toDateTimeString(),
                'invited_by' => $inviters->get($member->id)?->user?->name,
                'expires_at' => null,
            ])->values();

        // Phase 19 token invitations addressed to my email: the
        // existing-account path confirms from here (the action
        // re-checks the email) or from the emailed link. Only
        // pending, unexpired ones are listed.
        $tokenInvitations = BusinessInvitation::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('email', Str::lower($this->user()->email))
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->whereNull('replaced_at')
            ->where('expires_at', '>', now())
            ->with(['business:id,name', 'role', 'inviter:id,name'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (BusinessInvitation $invitation) => [
                'kind' => 'invitation',
                'id' => $invitation->id,
                'business' => [
                    'id' => $invitation->business?->id,
                    'name' => $invitation->business?->name,
                ],
                'roles' => [[
                    'role_name' => $invitation->role?->name,
                    'template' => $invitation->role?->template,
                    'branch_id' => $invitation->branch_id,
                ]],
                'invited_at' => $invitation->created_at?->toDateTimeString(),
                'invited_by' => $invitation->inviter?->name,
                'expires_at' => $invitation->expires_at->toDateTimeString(),
            ])->values();

        return Inertia::render('Invites/Index', [
            'invites' => $members->concat($tokenInvitations)->values(),
        ]);
    }

    public function accept(int $member, AcceptInviteAction $action): RedirectResponse
    {
        $member = $this->myInvite($member);

        $action($member, $this->user());

        return redirect()->route('businesses.show', $member->business_id)
            ->with('success', trans('members.invite_accepted'));
    }

    public function decline(int $member, DeclineInviteAction $action): RedirectResponse
    {
        $member = $this->myInvite($member);

        $action($member, $this->user());

        return back()->with('success', trans('members.invite_declined'));
    }

    private function myInvite(int $id): BusinessMember
    {
        /** @var BusinessMember $member */
        $member = BusinessMember::query()
            ->where('user_id', $this->user()->getKey())
            ->findOrFail($id);

        return $member;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
