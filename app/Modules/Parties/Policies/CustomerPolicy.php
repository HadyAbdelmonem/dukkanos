<?php

declare(strict_types=1);

namespace App\Modules\Parties\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Customers (F5.1): the `parties.manage`
 * gate (Owner + Manager + Accountant).
 */
final class CustomerPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function manage(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'parties.manage');
    }

    public function viewAny(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function view(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function create(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function update(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function exportData(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'parties.export_customer_data');
    }

    public function anonymize(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'parties.anonymize_customer');
    }
}
