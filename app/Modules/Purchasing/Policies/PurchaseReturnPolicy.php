<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Purchasing\Models\PurchaseReturn;

/**
 * Purchase return policy (F7.5). Reads gate
 * on `purchase.view`, writes (create / edit /
 * post / delete draft) on `purchase.manage`
 * — tenant scope, no per-record scoping.
 */
final class PurchaseReturnPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'purchase.view');
    }

    public function view(User $user, PurchaseReturn $purchaseReturn): bool
    {
        return $this->permissions->userCan($user, $purchaseReturn->business, 'purchase.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'purchase.manage');
    }

    public function update(User $user, PurchaseReturn $purchaseReturn): bool
    {
        return $this->permissions->userCan($user, $purchaseReturn->business, 'purchase.manage');
    }

    public function post(User $user, PurchaseReturn $purchaseReturn): bool
    {
        return $this->permissions->userCan($user, $purchaseReturn->business, 'purchase.manage');
    }

    public function delete(User $user, PurchaseReturn $purchaseReturn): bool
    {
        return $this->permissions->userCan($user, $purchaseReturn->business, 'purchase.manage');
    }
}
