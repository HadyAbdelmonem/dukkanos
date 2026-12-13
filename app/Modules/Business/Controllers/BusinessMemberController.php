<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\InviteMemberAction;
use App\Modules\Business\Actions\ReactivateMemberAction;
use App\Modules\Business\Actions\RemoveMemberAction;
use App\Modules\Business\Actions\ResendInvitationAction;
use App\Modules\Business\Actions\RevokeInvitationAction;
use App\Modules\Business\Actions\SuspendMemberAction;
use App\Modules\Business\Actions\UpdateMemberAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Requests\InviteMemberRequest;
use App\Modules\Business\Requests\UpdateMemberRequest;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Services\TeamSessionService;
use App\Shared\Mail\MailDelivery;
use App\Shared\Mail\MailLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Member screens (F2.4 + Phase 19 invitations). Members and
 * invitations are always resolved through their business (a
 * foreign id 404s); the policy then decides 403 vs allowed.
 *
 * Invite/resend flash messages are honest about mail (§0.2):
 * "sent" only when the message left through a real transport;
 * a failed or unconfigured transport flashes "not sent" and the
 * pending list shows the same state with a resend button.
 */
final class BusinessMemberController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [BusinessMember::class, $business]);

        $business->load(['members.user', 'members.memberRoles.role', 'members.memberRoles.branch', 'members.memberRoles.cashAccount', 'roles']);

        $invitations = BusinessInvitation::query()
            ->where('business_id', $business->getKey())
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->whereNull('replaced_at')
            ->with(['role', 'inviter:id,name'])
            ->orderByDesc('id')
            ->get();

        $latestMail = MailLog::query()
            ->whereIn('business_invitation_id', $invitations->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->groupBy('business_invitation_id')
            ->map(fn ($rows) => $rows->first());

        // Phase 21 (F21.1): team screen activity — shop-scoped
        // active session count and last activity per member.
        $sessionSummaries = app(TeamSessionService::class)
            ->summaries($business, $business->members, session()->getId());

        return Inertia::render('Business/Members/Index', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
            ],
            'isOwner' => app(PermissionService::class)->isOwnerOf($this->user(), $business),
            'members' => $business->members->map(fn (BusinessMember $member) => [
                'id' => $member->id,
                'user' => [
                    'id' => $member->user->id,
                    'name' => $member->user->name,
                    'email' => $member->user->email,
                ],
                'status' => $member->status,
                'is_self' => $member->user_id === $this->user()->getKey(),
                'active_sessions' => $sessionSummaries[(int) $member->user_id]['active_sessions'] ?? 0,
                'last_activity_at' => $sessionSummaries[(int) $member->user_id]['last_activity_at'] ?? null,
                'can_view_sessions' => Gate::allows('viewSessions', $member),
                'invited_at' => $member->invited_at?->toDateTimeString(),
                'joined_at' => $member->joined_at?->toDateTimeString(),
                'roles' => $member->memberRoles->map(fn ($assignment) => [
                    'role_id' => $assignment->role_id,
                    'role_name' => $assignment->role->name,
                    'template' => $assignment->role->template,
                    'branch_id' => $assignment->branch_id,
                    'branch_name' => $assignment->branch !== null
                        ? $assignment->branch->name_ar.' / '.$assignment->branch->name_en
                        : null,
                    'warehouse_id' => $assignment->warehouse_id,
                    'cash_account_id' => $assignment->cash_account_id,
                    'cash_account_name' => $assignment->cashAccount !== null
                        ? $assignment->cashAccount->name_ar.' / '.$assignment->cashAccount->name_en
                        : null,
                ])->values(),
            ])->values(),
            // Legacy pending invites (pre-Phase-19 invited member
            // rows) — surfaced separately so the admin sees who
            // has not accepted yet.
            'pendingInvitations' => $business->members
                ->where('status', BusinessMember::STATUS_INVITED)
                ->map(fn (BusinessMember $member) => [
                    'id' => $member->id,
                    'user' => [
                        'id' => $member->user->id,
                        'name' => $member->user->name,
                        'email' => $member->user->email,
                    ],
                    'invited_at' => $member->invited_at?->toDateTimeString(),
                    'roles' => $member->memberRoles->map(fn ($assignment) => [
                        'role_name' => $assignment->role->name,
                        'template' => $assignment->role->template,
                    ])->values(),
                ])->values(),
            // Phase 19 token invitations still pending (including
            // expired ones, so the owner can resend/revoke them),
            // with the honest mail state of the last attempt.
            'invitations' => $invitations->map(fn (BusinessInvitation $invitation) => [
                'id' => $invitation->id,
                'name' => $invitation->name,
                'email' => $invitation->email,
                'role_name' => $invitation->role?->name,
                'role_template' => $invitation->role?->template,
                'state' => $invitation->state(),
                'expires_at' => $invitation->expires_at->toDateTimeString(),
                'created_at' => $invitation->created_at?->toDateTimeString(),
                'invited_by' => $invitation->inviter?->name,
                'mail_status' => $latestMail->get($invitation->id)?->status,
                'last_sent_at' => $invitation->last_sent_at?->toDateTimeString(),
            ])->values(),
            'roles' => $business->roles->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'template' => $role->template,
            ])->values(),
            'branches' => $business->branches->map(fn ($branch) => [
                'id' => $branch->id,
                'name_ar' => $branch->name_ar,
                'name_en' => $branch->name_en,
            ])->values(),
            'warehouses' => $business->warehouses->map(fn ($warehouse) => [
                'id' => $warehouse->id,
                'name' => $warehouse->name,
            ])->values(),
            'cashAccounts' => $business->cashAccounts->map(fn ($account) => [
                'id' => $account->id,
                'name_ar' => $account->name_ar,
                'name_en' => $account->name_en,
            ])->values(),
        ]);
    }

    public function store(
        int $business,
        InviteMemberRequest $request,
        InviteMemberAction $action,
        MailDelivery $mail,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('inviteAny', [BusinessMember::class, $business]);

        $validated = $request->validated();

        /** @var Role $role */
        $role = $business->roles()->findOrFail($validated['role_id']);

        $result = $action(
            $business,
            $this->user(),
            $validated['email'],
            $role,
            $validated['branch_id'] ?? null,
            $validated['cash_account_id'] ?? null,
            $validated['warehouse_id'] ?? null,
            $validated['name'] ?? null,
            (bool) ($validated['confirm_owner'] ?? false),
        );

        $log = $mail->sendInvitation($result['invitation'], $result['raw_token']);

        return $this->mailFlash($log, 'members.invited');
    }

    public function resendInvitation(
        int $business,
        int $invitation,
        ResendInvitationAction $action,
        MailDelivery $mail,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('inviteAny', [BusinessMember::class, $business]);

        $invitation = $this->invitationOf($business, $invitation);

        $result = $action($business, $this->user(), $invitation);

        $log = $mail->sendInvitation($result['invitation'], $result['raw_token']);

        return $this->mailFlash($log, 'members.invitation_resent');
    }

    public function revokeInvitation(
        int $business,
        int $invitation,
        RevokeInvitationAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('inviteAny', [BusinessMember::class, $business]);

        $action($business, $this->user(), $this->invitationOf($business, $invitation));

        return back()->with('success', trans('members.invitation_revoked'));
    }

    public function update(
        int $business,
        int $member,
        UpdateMemberRequest $request,
        UpdateMemberAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $member = $this->memberOf($business, $member);

        Gate::authorize('manage', $member);

        $validated = $request->validated();

        /** @var Role $role */
        $role = $business->roles()->findOrFail($validated['role_id']);

        $action(
            $member,
            $this->user(),
            $role,
            $validated['branch_id'] ?? null,
            $validated['cash_account_id'] ?? null,
            (bool) ($validated['confirm_owner'] ?? false),
        );

        return back()->with('success', trans('members.updated'));
    }

    public function suspend(
        int $business,
        int $member,
        SuspendMemberAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $member = $this->memberOf($business, $member);

        Gate::authorize('manage', $member);

        $action($member, $this->user());

        return back()->with('success', trans('members.suspended'));
    }

    public function reactivate(
        int $business,
        int $member,
        ReactivateMemberAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $member = $this->memberOf($business, $member);

        Gate::authorize('manage', $member);

        $action($member, $this->user());

        return back()->with('success', trans('members.reactivated'));
    }

    public function remove(
        int $business,
        int $member,
        RemoveMemberAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $member = $this->memberOf($business, $member);

        Gate::authorize('manage', $member);

        $action($member, $this->user());

        return back()->with('success', trans('members.removed'));
    }

    /** "Sent" only when the transport really sent it (§0.2). */
    private function mailFlash(MailLog $log, string $sentKey): RedirectResponse
    {
        if ($log->status === MailLog::STATUS_SENT) {
            return back()->with('success', trans($sentKey));
        }

        return back()->with('warning', trans(
            $log->status === MailLog::STATUS_FAILED
                ? 'members.invitation_mail_failed'
                : 'members.invitation_mail_not_sent',
        ));
    }

    private function memberOf(Business $business, int $id): BusinessMember
    {
        /** @var BusinessMember $member */
        $member = $business->members()->findOrFail($id);

        return $member;
    }

    private function invitationOf(Business $business, int $id): BusinessInvitation
    {
        /** @var BusinessInvitation $invitation */
        $invitation = BusinessInvitation::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);

        return $invitation;
    }
}
