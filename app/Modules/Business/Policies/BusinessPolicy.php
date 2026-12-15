<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Business access (F2.4): permission checks through the member's
 * roles. A non-member never reaches the policy — the controller
 * resolves the business through the user's active memberships and
 * 404s first (plan §0.4, §5).
 */
final class BusinessPolicy
{
    public function view(User $user, Business $business): bool
    {
        return app(PermissionService::class)->userCan($user, $business, 'business.view');
    }

    public function update(User $user, Business $business): bool
    {
        return app(PermissionService::class)->userCan($user, $business, 'business.update');
    }

    public function archive(User $user, Business $business): bool
    {
        return app(PermissionService::class)->userCan($user, $business, 'business.archive');
    }

    /**
     * Unarchiving reuses `business.archive`: whoever may archive
     * a business may undo it (fix-v2 item 3), so existing roles
     * need no new permission grant to recover an archived
     * business.
     */
    public function unarchive(User $user, Business $business): bool
    {
        return app(PermissionService::class)->userCan($user, $business, 'business.archive');
    }

    /** Creating a branch is checked against the business (no branch exists yet). */
    public function createBranch(User $user, Business $business): bool
    {
        return app(PermissionService::class)->userCan($user, $business, 'branch.create');
    }
}
