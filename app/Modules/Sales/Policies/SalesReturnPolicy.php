<?php

declare(strict_types=1);

namespace App\Modules\Sales\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesReturn;

/**
 * Sales return policy (F8.9). Reads are
 * gated on `sales.view`; creating, updating,
 * posting, deleting and exchanging are
 * gated on `sales.manage` — tenant scope,
 * no per-record scoping beyond the
 * business. A NO-INVOICE return is gated
 * on the separate `sales.return_unlinked`
 * permission (owner + manager only): it
 * has no proof of purchase behind it.
 * The lifecycle state is the action's job;
 * the policy only gates the permission,
 * plus the draft requirement for update
 * and delete.
 */
final class SalesReturnPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.view');
    }

    public function view(User $user, Business $business, SalesReturn $salesReturn): bool
    {
        return (int) $salesReturn->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function createUnlinked(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.return_unlinked');
    }

    public function update(User $user, Business $business, SalesReturn $salesReturn): bool
    {
        return (int) $salesReturn->business_id === (int) $business->getKey()
            && $salesReturn->isDraft()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function post(User $user, Business $business, SalesReturn $salesReturn): bool
    {
        return (int) $salesReturn->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function exchange(User $user, Business $business, SalesReturn $salesReturn): bool
    {
        return (int) $salesReturn->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function cancel(User $user, Business $business, SalesReturn $salesReturn): bool
    {
        // No posted requirement here: the action decides — a draft or
        // an already-cancelled return refuses with its own error.
        return (int) $salesReturn->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.cancel_invoice');
    }

    public function delete(User $user, Business $business, SalesReturn $salesReturn): bool
    {
        return (int) $salesReturn->business_id === (int) $business->getKey()
            && $salesReturn->isDraft()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }
}
