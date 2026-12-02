<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Purchasing\Models\PurchaseOrder;

/**
 * Purchase order policy (F7.2). Reads gate
 * on `purchase.view`, writes (create / edit /
 * approve / convert / close / cancel / delete
 * draft) on `purchase.manage` — tenant scope,
 * no per-record scoping.
 */
final class PurchaseOrderPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'purchase.view');
    }

    public function view(User $user, PurchaseOrder $order): bool
    {
        return $this->permissions->userCan($user, $order->business, 'purchase.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'purchase.manage');
    }

    public function update(User $user, PurchaseOrder $order): bool
    {
        return $this->permissions->userCan($user, $order->business, 'purchase.manage');
    }

    public function approve(User $user, PurchaseOrder $order): bool
    {
        return $this->permissions->userCan($user, $order->business, 'purchase.manage');
    }

    public function convert(User $user, PurchaseOrder $order): bool
    {
        return $this->permissions->userCan($user, $order->business, 'purchase.manage');
    }

    public function close(User $user, PurchaseOrder $order): bool
    {
        return $this->permissions->userCan($user, $order->business, 'purchase.manage');
    }

    public function cancel(User $user, PurchaseOrder $order): bool
    {
        return $this->permissions->userCan($user, $order->business, 'purchase.manage');
    }

    public function delete(User $user, PurchaseOrder $order): bool
    {
        return $this->permissions->userCan($user, $order->business, 'purchase.manage');
    }
}
