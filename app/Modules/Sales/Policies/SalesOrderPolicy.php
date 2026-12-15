<?php

declare(strict_types=1);

namespace App\Modules\Sales\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesOrder;

/**
 * Sales order policy (F8.8). Reads are
 * gated on `sales.view`; creating, updating,
 * confirming, fulfilling and recording a
 * deposit are gated on `sales.manage` —
 * tenant scope, no per-record scoping beyond
 * the business. Cancelling is gated on the
 * separate `sales.cancel_order` permission
 * (owner + manager only): it settles money.
 * The lifecycle state is the action's job;
 * the policy only gates the permission, plus
 * the draft requirement for delete (an order
 * holding a deposit is cancelled, never
 * deleted).
 */
final class SalesOrderPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.view');
    }

    public function view(User $user, Business $business, SalesOrder $order): bool
    {
        return (int) $order->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function update(User $user, Business $business, SalesOrder $order): bool
    {
        return (int) $order->business_id === (int) $business->getKey()
            && $order->isDraft()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function confirm(User $user, Business $business, SalesOrder $order): bool
    {
        return (int) $order->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function fulfill(User $user, Business $business, SalesOrder $order): bool
    {
        return (int) $order->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function deposit(User $user, Business $business, SalesOrder $order): bool
    {
        return (int) $order->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function cancel(User $user, Business $business, SalesOrder $order): bool
    {
        return (int) $order->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.cancel_order');
    }

    public function delete(User $user, Business $business, SalesOrder $order): bool
    {
        return (int) $order->business_id === (int) $business->getKey()
            && $order->isDraft()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }
}
