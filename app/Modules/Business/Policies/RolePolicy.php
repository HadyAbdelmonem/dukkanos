<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Role access (F2.4): permission checks on the role's business.
 * The `*Any` methods check against a business (used by list and
 * create endpoints, where no role instance exists yet).
 */
final class RolePolicy
{
    public function viewAny(User $user, Business $business): bool
    {
        return app(PermissionService::class)->userCan($user, $business, 'roles.view');
    }

    public function manageAny(User $user, Business $business): bool
    {
        return app(PermissionService::class)->userCan($user, $business, 'roles.manage');
    }

    public function view(User $user, Role $role): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $role->business,
            'roles.view',
        );
    }

    public function manage(User $user, Role $role): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $role->business,
            'roles.manage',
        );
    }
}
