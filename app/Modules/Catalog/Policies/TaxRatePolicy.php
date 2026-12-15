<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Identity\Models\User;

/**
 * Tax rates and VAT settings (F3.9): Owner + Manager +
 * Accountant (the tax reviewer). Cashier/Warehouse get
 * no access.
 */
final class TaxRatePolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function manage(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'tax.manage');
    }

    public function viewAny(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function create(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function update(User $user, TaxRate $rate, Business $business): bool
    {
        return $this->manage($user, $business);
    }
}
