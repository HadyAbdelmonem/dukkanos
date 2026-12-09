<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\InviteMemberAction;
use App\Modules\Business\Actions\ReactivateMemberAction;
use App\Modules\Business\Actions\RemoveMemberAction;
use App\Modules\Business\Actions\SuspendMemberAction;
use App\Modules\Business\Actions\UpdateMemberAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Requests\InviteMemberRequest;
use App\Modules\Business\Requests\UpdateMemberRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Member screens (F2.4). Members are always resolved through their
 * business (a foreign member id 404s); the policy then decides
 * 403 vs allowed.
 */
final class BusinessMemberController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [BusinessMember::class, $business]);

        $business->load(['members.user', 'members.memberRoles.role', 'members.memberRoles.branch', 'members.memberRoles.cashAccount', 'roles']);

        return Inertia::render('Business/Members/Index', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
            ],
            'members' => $business->members->map(fn (BusinessMember $member) => [
                'id' => $member->id,
                'user' => [
                    'id' => $member->user->id,
                    'name' => $member->user->name,
                    'email' => $member->user->email,
                ],
                'status' => $member->status,
                'is_self' => $member->user_id === $this->user()->getKey(),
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
            // Pending outgoing invitations (status invited) — the
            // same rows as in `members`, surfaced separately so the
            // admin sees who has not accepted yet.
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
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('inviteAny', [BusinessMember::class, $business]);

        $validated = $request->validated();

        /** @var Role $role */
        $role = $business->roles()->findOrFail($validated['role_id']);

        $action(
            $business,
            $this->user(),
            $validated['email'],
            $role,
            $validated['branch_id'] ?? null,
            $validated['cash_account_id'] ?? null,
        );

        return back()->with('success', trans('members.invited'));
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

    private function memberOf(Business $business, int $id): BusinessMember
    {
        /** @var BusinessMember $member */
        $member = $business->members()->findOrFail($id);

        return $member;
    }
}
