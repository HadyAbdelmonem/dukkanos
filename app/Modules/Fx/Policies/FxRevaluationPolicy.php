<?php

declare(strict_types=1);

namespace App\Modules\Fx\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Fx\Models\FxRevaluation;
use App\Modules\Identity\Models\User;

/**
 * FX revaluations (F14.3): running a revaluation and reversing
 * one both require `fx.manage` — the F14.1 permission
 * (owner/manager/accountant).
 */
final class FxRevaluationPolicy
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

    public function reverse(User $user, Business $business, FxRevaluation $revaluation): bool
    {
        return $this->manage($user, $business);
    }
}
