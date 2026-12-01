<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Identity\Models\User;

/**
 * Cable rolls (F3.12): Owner + Manager + Warehouse.
 * Cashier/Accountant get no access.
 */
final class CableRollPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function manage(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'catalog.cable_manage');
    }

    public function viewAny(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function create(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function update(User $user, CableRoll $roll, Business $business): bool
    {
        return $this->manage($user, $business);
    }
}
