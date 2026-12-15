<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Branch access (F2.4): permission checks with the branch id, so a
 * branch-scoped assignment only grants its own branch. Creating a
 * branch is checked against the business (no branch exists yet) —
 * see BusinessPolicy usage in BranchController::store.
 */
final class BranchPolicy
{
    public function view(User $user, Branch $branch): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $branch->business,
            'branch.view',
            $branch->getKey(),
        );
    }

    public function update(User $user, Branch $branch): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $branch->business,
            'branch.update',
            $branch->getKey(),
        );
    }

    public function archive(User $user, Branch $branch): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $branch->business,
            'branch.archive',
            $branch->getKey(),
        );
    }

    /** Unarchiving reuses `branch.archive` (fix-v2 item 3). */
    public function unarchive(User $user, Branch $branch): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $branch->business,
            'branch.archive',
            $branch->getKey(),
        );
    }

    public function setSetting(User $user, Branch $branch): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $branch->business,
            'branch.settings.set',
            $branch->getKey(),
        );
    }
}
