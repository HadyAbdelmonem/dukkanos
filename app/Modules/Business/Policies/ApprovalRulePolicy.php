<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Approval-rule policy (F2.9, E2.7). Rules are business settings
 * in effect, so they are managed by whoever can update business
 * settings.
 */
final class ApprovalRulePolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'business.settings.view');
    }

    public function manage(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'business.settings.update');
    }
}
