<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Purchasing\Models\PurchaseInvoice;

/**
 * Purchase invoice policy (F7.1). Reads gate
 * on `purchase.view`, writes (create / edit /
 * post / delete draft) on `purchase.manage`
 * — tenant scope, no per-record scoping.
 */
final class PurchaseInvoicePolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'purchase.view');
    }

    public function view(User $user, PurchaseInvoice $invoice): bool
    {
        return $this->permissions->userCan($user, $invoice->business, 'purchase.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'purchase.manage');
    }

    public function update(User $user, PurchaseInvoice $invoice): bool
    {
        return $this->permissions->userCan($user, $invoice->business, 'purchase.manage');
    }

    public function post(User $user, PurchaseInvoice $invoice): bool
    {
        return $this->permissions->userCan($user, $invoice->business, 'purchase.manage');
    }

    public function cancel(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'purchase.manage');
    }

    public function delete(User $user, PurchaseInvoice $invoice): bool
    {
        return $this->permissions->userCan($user, $invoice->business, 'purchase.manage');
    }
}
