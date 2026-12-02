<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Accounting periods (F4.3): the same
 * `accounting.manage` gate as the chart itself
 * (Owner + Manager + Accountant).
 */
final class AccountingPeriodPolicy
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

    public function update(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }
}
