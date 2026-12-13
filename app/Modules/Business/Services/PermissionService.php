<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The permission check (F2.4, plan §0.4). The ONE seam between the
 * role model and the rest of the app: Policies call this, nothing
 * else reads the role tables directly.
 *
 * - The user must hold an ACTIVE membership in the business.
 * - The member must hold a role that grants the named permission.
 * - Scope match: a NULL scope id on the assignment covers all of
 *   that dimension; a set id covers only that id. A check WITHOUT
 *   a scope id is granted only by an unscoped assignment — a
 *   branch-1-only cashier does NOT pass a business-level check.
 * - The permission's own scope decides which dimension is
 *   consulted: tenant permissions ignore all scope ids.
 */
final class PermissionService
{
    public function userCan(
        User $user,
        Business $business,
        string $permission,
        ?int $branchId = null,
        ?int $warehouseId = null,
        ?int $cashAccountId = null,
    ): bool {
        /** @var BusinessMember|null $member */
        $member = BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->first();

        if ($member === null) {
            return false;
        }

        $scope = $this->permissionScope($permission);

        if ($scope === null) {
            return false;
        }

        $assignments = MemberRole::query()
            ->where('business_member_id', $member->getKey())
            ->whereHas('role.permissions', fn ($query) => $query->where('name', $permission))
            ->get();

        foreach ($assignments as $assignment) {
            if ($this->scopeMatches($scope, $assignment, $branchId, $warehouseId, $cashAccountId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every permission name the user's roles grant in this business,
     * regardless of assignment scope (branch/warehouse/cash-account).
     * For UI visibility only (sidebar links): backend checks through
     * userCan() still enforce scope on every request.
     *
     * @return array<int, string>
     */
    public function permissionsFor(User $user, Business $business): array
    {
        $member = BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->first();

        if ($member === null) {
            return [];
        }

        return DB::table('member_roles')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'member_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('member_roles.business_member_id', $member->getKey())
            ->distinct()
            ->orderBy('permissions.name')
            ->pluck('permissions.name')
            ->map(fn ($name): string => (string) $name)
            ->values()
            ->all();
    }

    /** Does the user hold the Owner template role in this business? */
    public function isOwnerOf(User $user, Business $business): bool
    {
        return BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->whereHas('memberRoles.role', fn ($query) => $query->where('template', RoleTemplates::TEMPLATE_OWNER))
            ->exists();
    }

    /** Does the user hold the Owner template role in ANY business? */
    public function isOwnerAnywhere(User $user): bool
    {
        // Cross-business by definition ("Owner in ANY business"):
        // the TenantScope must not narrow this to the request's
        // business, so it is bypassed explicitly (F2.5).
        return BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('user_id', $user->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            // The nested role query is scoped too (Role carries the
            // trait): bypass it as well, or an Owner role in another
            // business is filtered out before the check sees it.
            ->whereHas('memberRoles.role', fn ($query) => $query
                ->withoutGlobalScope(TenantScope::class)
                ->where('template', RoleTemplates::TEMPLATE_OWNER))
            ->exists();
    }

    /** Count the active Owner members of a business. */
    public function activeOwnerCount(Business $business): int
    {
        return BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->whereHas('memberRoles.role', fn ($query) => $query->where('template', RoleTemplates::TEMPLATE_OWNER))
            ->count();
    }

    /** The Owner template role of a business (null when not seeded). */
    public function ownerRole(Business $business): ?Role
    {
        /** @var Role|null $role */
        $role = Role::query()
            ->where('business_id', $business->getKey())
            ->where('template', RoleTemplates::TEMPLATE_OWNER)
            ->first();

        return $role;
    }

    /**
     * Owner-role assignment guard (Phase 19, F19.5, Q-6): only a
     * current Owner of this business may grant the Owner template
     * — a Manager holding members.invite/members.manage (the
     * Manager template carries every permission) still may not —
     * and granting it needs an explicit confirmation, because two
     * owners can remove each other. Used by invite and by member
     * role edit, so neither path is a bypass around the other.
     */
    public function assertCanGrantOwnerRole(
        User $actor,
        Business $business,
        Role $role,
        bool $confirmed,
    ): void {
        if ($role->template !== RoleTemplates::TEMPLATE_OWNER) {
            return;
        }

        if (! $this->isOwnerOf($actor, $business)) {
            throw ValidationException::withMessages([
                'role_id' => trans('members.owner_only_by_owner'),
            ]);
        }

        if (! $confirmed) {
            throw ValidationException::withMessages([
                'confirm_owner' => trans('members.owner_confirm_required'),
            ]);
        }
    }

    /** Owner of a DIFFERENT business (one owner, one shop — P-6). */
    public function isOwnerOfAnotherBusiness(User $user, Business $business): bool
    {
        return BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('user_id', $user->getKey())
            ->where('business_id', '!=', $business->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->whereHas('memberRoles.role', fn ($query) => $query
                ->withoutGlobalScope(TenantScope::class)
                ->where('template', RoleTemplates::TEMPLATE_OWNER))
            ->exists();
    }

    private function permissionScope(string $permission): ?string
    {
        /** @var string|null $scope */
        $scope = DB::table('permissions')->where('name', $permission)->value('scope');

        return $scope;
    }

    private function scopeMatches(
        string $scope,
        MemberRole $assignment,
        ?int $branchId,
        ?int $warehouseId,
        ?int $cashAccountId,
    ): bool {
        return match ($scope) {
            'tenant' => true,
            'branch' => $assignment->branch_id === null || $assignment->branch_id === $branchId,
            'warehouse' => $assignment->warehouse_id === null || $assignment->warehouse_id === $warehouseId,
            // Cash accounts also respect the branch dimension
            // (F2.9, plan §0.7): a branch-scoped Manager sees only
            // that branch's accounts. Callers pass the account's
            // branch id as $branchId.
            'cash_account' => ($assignment->cash_account_id === null || $assignment->cash_account_id === $cashAccountId)
                && ($assignment->branch_id === null || $assignment->branch_id === $branchId),
            default => false,
        };
    }
}
