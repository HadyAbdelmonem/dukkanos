<?php

declare(strict_types=1);

namespace App\Modules\Fx\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Fx\Models\ExchangeRate;
use App\Modules\Identity\Models\User;

/**
 * Exchange rates (F14.1): Owner + Manager + Accountant
 * (the `fx.manage` permission, same templates as
 * `tax.manage`). Cashier/Warehouse get no access.
 */
final class ExchangeRatePolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function manage(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'fx.manage');
    }

    public function viewAny(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function create(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function update(User $user, ExchangeRate $rate, Business $business): bool
    {
        return $this->manage($user, $business);
    }
}
