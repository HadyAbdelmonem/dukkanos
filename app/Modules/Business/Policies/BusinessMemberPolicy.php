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
}
