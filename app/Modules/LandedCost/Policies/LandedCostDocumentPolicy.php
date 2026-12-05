<?php

declare(strict_types=1);

namespace App\Modules\LandedCost\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\LandedCost\Models\LandedCostDocument;

/**
 * Landed-cost documents (F14.5): creating, posting and
 * cancelling all require `landed_cost.manage`
 * (owner/manager/accountant).
 */
final class LandedCostDocumentPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function manage(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'landed_cost.manage');
    }

    public function viewAny(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function view(User $user, Business $business, LandedCostDocument $document): bool
    {
        return $this->manage($user, $business);
    }

    public function create(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function post(User $user, Business $business, LandedCostDocument $document): bool
    {
        return $this->manage($user, $business);
    }

    public function cancel(User $user, Business $business, LandedCostDocument $document): bool
    {
        return $this->manage($user, $business);
    }
}
