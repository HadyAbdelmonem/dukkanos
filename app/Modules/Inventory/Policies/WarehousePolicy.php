<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;

/**
 * Warehouse policy (F6.1). The view check
 * is per-warehouse: an unscoped grant
 * matches any warehouse, a scoped grant
 * matches only that warehouse (the F5.6
 * cash-account pattern). Management is a
 * tenant-scope check on `warehouse.manage`.
 */
final class WarehousePolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        // Listing is filtered per-record (the controller drops
        // warehouses the user cannot view), so the list page itself
        // needs only an active membership.
        return $this->permissions->userCan($user, $business, 'business.view');
    }

    public function view(User $user, Warehouse $warehouse): bool
    {
        return $this->permissions->userCan($user, $warehouse->business, 'warehouse.view', branchId: $warehouse->branch_id, warehouseId: $warehouse->getKey());
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'warehouse.manage');
    }

    public function update(User $user, Warehouse $warehouse): bool
    {
        return $this->permissions->userCan($user, $warehouse->business, 'warehouse.manage');
    }

    public function setStatus(User $user, Warehouse $warehouse): bool
    {
        return $this->permissions->userCan($user, $warehouse->business, 'warehouse.manage');
    }

    /**
     * Stock ledger reads (F6.2): per-warehouse, on `stock.view`.
     */
    public function viewStock(User $user, Warehouse $warehouse): bool
    {
        return $this->permissions->userCan($user, $warehouse->business, 'stock.view', branchId: $warehouse->branch_id, warehouseId: $warehouse->getKey());
    }

    /**
     * Stock ledger writes (F6.2): tenant scope, on `stock.manage`.
     */
    public function manageStock(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'stock.manage');
    }
}
