<?php

declare(strict_types=1);

namespace App\Modules\Platform\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;

/**
 * Platform authority (Phase 17, F17.1, P17-ADR-01).
 *
 * One flag, one gate, one policy, one middleware — no second auth
 * guard. Every ability here is the same question ("is this the
 * platform owner?") asked at a named seam, so a future split of
 * platform roles changes this file only. The flag itself is
 * granted exclusively by PlatformOwnerSeeder; nothing in the app
 * can set it.
 */
final class PlatformPolicy
{
    public function viewConsole(User $user): bool
    {
        return $user->isPlatformOwner();
    }

    public function viewShops(User $user): bool
    {
        return $user->isPlatformOwner();
    }

    public function createShop(User $user): bool
    {
        return $user->isPlatformOwner();
    }

    public function suspendShop(User $user, Business $business): bool
    {
        return $user->isPlatformOwner();
    }

    public function activateShop(User $user, Business $business): bool
    {
        return $user->isPlatformOwner();
    }

    public function renameShop(User $user, Business $business): bool
    {
        return $user->isPlatformOwner();
    }

    public function viewUsers(User $user): bool
    {
        return $user->isPlatformOwner();
    }

    public function viewActivity(User $user): bool
    {
        return $user->isPlatformOwner();
    }
}
