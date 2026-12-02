<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Purchasing\Models\SupplierRma;

/**
 * Supplier RMA policy (F7.7). Reads gate
 * on `purchase.view`, writes (create / edit /
 * log / send / resolve / close / delete draft)
 * on `purchase.manage` — tenant scope, no
 * per-record scoping.
 */
final class SupplierRmaPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'purchase.view');
    }

    public function view(User $user, SupplierRma $rma): bool
    {
        return $this->permissions->userCan($user, $rma->business, 'purchase.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'purchase.manage');
    }

    public function update(User $user, SupplierRma $rma): bool
    {
        return $this->permissions->userCan($user, $rma->business, 'purchase.manage');
    }

    public function log(User $user, SupplierRma $rma): bool
    {
        return $this->permissions->userCan($user, $rma->business, 'purchase.manage');
    }

    public function send(User $user, SupplierRma $rma): bool
    {
        return $this->permissions->userCan($user, $rma->business, 'purchase.manage');
    }

    public function resolve(User $user, SupplierRma $rma): bool
    {
        return $this->permissions->userCan($user, $rma->business, 'purchase.manage');
    }

    public function close(User $user, SupplierRma $rma): bool
    {
        return $this->permissions->userCan($user, $rma->business, 'purchase.manage');
    }

    public function delete(User $user, SupplierRma $rma): bool
    {
        return $this->permissions->userCan($user, $rma->business, 'purchase.manage');
    }
}
