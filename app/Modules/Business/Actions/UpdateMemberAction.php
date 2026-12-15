<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Edit an existing member's role and scopes (Settings/rest Batch A).
 *
 * The invite flow creates exactly one assignment per member and no
 * screen adds a second, so the edit replaces the member's
 * assignments with the single chosen role + branch/cash-account
 * scope. A warehouse scope on the previous assignment is carried
 * over untouched (the form does not offer it, and dropping it would
 * silently widen access).
 *
 * Guards mirror suspend/remove and never weaken them:
 * - nobody edits their own role/scope (self-lockout / self-escalation);
 * - the last active Owner cannot be demoted to a non-owner role;
 * - role/branch/cash-account must belong to this business (also
 *   enforced by the form request; re-checked here like the invite
 *   action does for the cash account).
 *
 * Owner-role assignment follows the Phase 19 invite policy
 * (F19.5/Q-6): only a current Owner may grant the Owner template,
 * with an explicit confirmation — members.manage alone (which the
 * Manager template carries) is not enough, so this edit path is
 * not a bypass around the invite restriction.
 */
final class UpdateMemberAction extends Action
{
    protected function handle(mixed ...$args): BusinessMember
    {
        /** @var BusinessMember $member */
        /** @var User $actor */
        /** @var Role $role */
        /** @var int|null $branchId */
        /** @var int|null $cashAccountId */
        /** @var bool $confirmOwner */
        [$member, $actor, $role, $branchId, $cashAccountId, $confirmOwner]
            = array_pad($args, 6, null);

        $confirmOwner = (bool) $confirmOwner;

        /** @var Business $business */
        $business = $member->business;

        if ($member->user_id === $actor->getKey()) {
            throw ValidationException::withMessages([
                'member' => trans('members.cannot_edit_self'),
            ]);
        }

        if ($role->business_id !== $business->getKey()) {
            throw ValidationException::withMessages([
                'role_id' => trans('members.role_not_in_business'),
            ]);
        }

        if ($branchId !== null && ! $business->branches()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('members.branch_not_in_business'),
            ]);
        }

        if ($cashAccountId !== null) {
            $accountInBusiness = CashAccount::query()
                ->where('business_id', $business->getKey())
                ->whereKey($cashAccountId)
                ->exists();

            if (! $accountInBusiness) {
                throw ValidationException::withMessages([
                    'cash_account_id' => trans('members.cash_account_not_in_business'),
                ]);
            }
        }

        $permissions = app(PermissionService::class);

        // Granting Owner to a member who is not already an owner
        // follows the invite guard (owner-only + confirmation).
        // Re-saving an existing owner's scope is not a grant.
        if (! $permissions->isOwnerOf($member->user, $business)) {
            $permissions->assertCanGrantOwnerRole($actor, $business, $role, $confirmOwner);

            if ($role->template === RoleTemplates::TEMPLATE_OWNER
                && $permissions->isOwnerOfAnotherBusiness($member->user, $business)) {
                throw ValidationException::withMessages([
                    'role_id' => trans('members.owner_of_another_shop'),
                ]);
            }
        }

        $demotesOwner = $role->template !== RoleTemplates::TEMPLATE_OWNER
            && $permissions->isOwnerOf($member->user, $business);

        if ($demotesOwner && $permissions->activeOwnerCount($business) <= 1) {
            throw ValidationException::withMessages([
                'role_id' => trans('members.last_owner_demote'),
            ]);
        }

        $previous = $member->memberRoles()->with('role')->get();
        $warehouseId = $previous->first()?->warehouse_id;

        $member->memberRoles()->delete();

        MemberRole::create([
            'business_member_id' => $member->getKey(),
            'role_id' => $role->getKey(),
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'cash_account_id' => $cashAccountId,
        ]);

        AuditLogger::record('members.updated', $member, [
            'previous_roles' => $previous->map(fn (MemberRole $assignment) => [
                'role' => $assignment->role->name,
                'branch_id' => $assignment->branch_id,
                'warehouse_id' => $assignment->warehouse_id,
                'cash_account_id' => $assignment->cash_account_id,
            ])->values()->all(),
            'role' => $role->name,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'cash_account_id' => $cashAccountId,
        ], $actor, $member->business_id);

        return $member;
    }
}
