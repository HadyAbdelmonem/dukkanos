<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Consignment\Models\ConsignmentReceipt;
use App\Modules\Consignment\Models\ConsignmentReturn;
use App\Modules\Identity\Models\User;

/**
 * Consignment (F15.3): every action — creating and
 * receiving receipts, creating and posting unsold
 * returns, and viewing the reports — requires
 * `consignment.manage` (owner/manager/accountant).
 * One policy serves both document models.
 */
final class ConsignmentPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function manage(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'consignment.manage');
    }

    public function viewAny(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function view(User $user, Business $business, ConsignmentReceipt|ConsignmentReturn $document): bool
    {
        return $this->manage($user, $business);
    }

    public function create(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function receive(User $user, Business $business, ConsignmentReceipt $receipt): bool
    {
        return $this->manage($user, $business);
    }

    public function createReturn(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function postReturn(User $user, Business $business, ConsignmentReturn $consignmentReturn): bool
    {
        return $this->manage($user, $business);
    }
}
