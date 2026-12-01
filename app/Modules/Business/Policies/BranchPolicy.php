<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\Branch;
use App\Modules\Identity\Models\User;

/** Branch access (F2.3): through the branch's business owner. */
final class BranchPolicy
{
    public function view(User $user, Branch $branch): bool
    {
        return $branch->business->isOwnedBy($user);
    }

    public function update(User $user, Branch $branch): bool
    {
        return $branch->business->isOwnedBy($user);
    }

    public function archive(User $user, Branch $branch): bool
    {
        return $branch->business->isOwnedBy($user);
    }

    public function setSetting(User $user, Branch $branch): bool
    {
        return $branch->business->isOwnedBy($user);
    }
}
