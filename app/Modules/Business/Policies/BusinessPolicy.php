<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;

/**
 * Business access (F2.3). Until F2.4 wires memberships and roles, the
 * rule is the provisional owner link: only the business owner may
 * view, update or archive it. Controllers resolve records scoped to
 * the owner's businesses, so a foreign id never reaches the policy —
 * it 404s first (plan §0.4, §0.7).
 */
final class BusinessPolicy
{
    public function view(User $user, Business $business): bool
    {
        return $business->isOwnedBy($user);
    }

    public function update(User $user, Business $business): bool
    {
        return $business->isOwnedBy($user);
    }

    public function archive(User $user, Business $business): bool
    {
        return $business->isOwnedBy($user);
    }
}
