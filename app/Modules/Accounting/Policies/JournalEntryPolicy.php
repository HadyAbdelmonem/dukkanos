<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Manual journals and reversals (F4.5): the
 * same `accounting.manage` gate as the rest of
 * Phase 4 (Owner + Manager + Accountant).
 */
final class JournalEntryPolicy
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

    public function view(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function create(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function reverse(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }
}
