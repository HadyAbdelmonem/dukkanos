<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;

/**
 * Unit policy (F3.2). Viewing the units list needs
 * `catalog.view`; managing units needs `unit.manage`.
 * Cross-tenant access never reaches here — controllers resolve
 * the unit inside the business (404 for a foreign id).
 */
final class UnitPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'catalog.view');
    }

    public function view(User $user, Unit $unit): bool
    {
        return $this->permissions->userCan($user, $unit->business, 'catalog.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'unit.manage');
    }

    public function update(User $user, Unit $unit): bool
    {
        return $this->permissions->userCan($user, $unit->business, 'unit.manage');
    }

    public function delete(User $user, Unit $unit): bool
    {
        return $this->permissions->userCan($user, $unit->business, 'unit.manage');
    }
}
