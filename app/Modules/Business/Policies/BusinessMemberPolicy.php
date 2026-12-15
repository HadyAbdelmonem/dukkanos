<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Member access (F2.4): permission checks on the member's business.
 * The `*Any` methods check against a business (used by list and
 * create endpoints, where no member instance exists yet).
 */
final class BusinessMemberPolicy
{
    public function viewAny(User $user, Business $business): bool
    {
        return app(PermissionService::class)->userCan($user, $business, 'members.view');
    }

    public function inviteAny(User $user, Business $business): bool
    {
        return app(PermissionService::class)->userCan($user, $business, 'members.invite');
    }

    public function manageAny(User $user, Business $business): bool
    {
        return app(PermissionService::class)->userCan($user, $business, 'members.manage');
    }

    public function view(User $user, BusinessMember $member): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $member->business,
            'members.view',
        );
    }

    public function invite(User $user, BusinessMember $member): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $member->business,
            'members.invite',
        );
    }

    public function manage(User $user, BusinessMember $member): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $member->business,
            'members.manage',
        );
    }

    /**
     * Team sessions (Phase 21, F21.1): Owner, or Manager with the
     * members permission; a Cashier gets 403. The platform
     * owner's devices are never visible from a shop (F21.4).
     */
    public function viewSessions(User $user, BusinessMember $member): bool
    {
        if ($member->user?->isPlatformOwner()) {
            return false;
        }

        return app(PermissionService::class)->userCan(
            $user,
            $member->business,
            'members.view',
        );
    }

    /**
     * Revoking a member's sessions (F21.2/F21.4) needs
     * `members.manage`, and a non-owner can never revoke an
     * Owner's sessions — the Manager template carries every
     * permission, so the owner guard is template-based, like the
     * Phase 19 owner-grant guard.
     */
    public function revokeSessions(User $user, BusinessMember $member): bool
    {
        // The platform-owner guardrail lives in the action so the
        // refusal carries its message (E21.4), not a bare 403.
        $permissions = app(PermissionService::class);

        if (! $permissions->userCan($user, $member->business, 'members.manage')) {
            return false;
        }

        $targetIsOwner = $member->user !== null
            && $permissions->isOwnerOf($member->user, $member->business);

        return ! $targetIsOwner || $permissions->isOwnerOf($user, $member->business);
    }
}
