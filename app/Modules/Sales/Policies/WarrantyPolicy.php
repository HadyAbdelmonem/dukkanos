<?php

declare(strict_types=1);

namespace App\Modules\Sales\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\Warranty;
use App\Modules\Sales\Models\WarrantyClaim;

/**
 * Warranty policy (F8.15). Lookup is gated on `sales.view_warranty`
 * (owner, manager, accountant, cashier — a counter operation);
 * creating, editing, voiding and every claim step are gated on
 * `sales.manage_warranty` (owner + manager). The warehouse role
 * has no `sales.view` at all and is refused everywhere.
 */
final class WarrantyPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.view_warranty');
    }

    public function view(User $user, Business $business, Warranty $warranty): bool
    {
        return (int) $warranty->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.view_warranty');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.manage_warranty');
    }

    public function update(User $user, Business $business, Warranty $warranty): bool
    {
        return (int) $warranty->business_id === (int) $business->getKey()
            && $warranty->isActive()
            && $this->permissions->userCan($user, $business, 'sales.manage_warranty');
    }

    public function manage(User $user, Business $business, Warranty $warranty): bool
    {
        return (int) $warranty->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage_warranty');
    }

    public function claim(User $user, Business $business, Warranty $warranty): bool
    {
        // Tenancy + permission only. The expired / voided state is a
        // business rule the action refuses with a 422 (F8.9/F8.10
        // pattern), not an authorization failure.
        return (int) $warranty->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage_warranty');
    }

    public function claimStatus(User $user, Business $business, WarrantyClaim $claim): bool
    {
        return (int) $claim->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage_warranty');
    }
}
