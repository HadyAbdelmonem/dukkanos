<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Policies;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Chart of accounts (F4.1): Owner + Manager +
 * Accountant. Cashier/Warehouse get no access.
 */
final class ChartOfAccountPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function manage(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'accounting.manage');
    }

    public function viewAny(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function create(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function update(User $user, ChartOfAccount $account, Business $business): bool
    {
        return $this->manage($user, $business);
    }
}
