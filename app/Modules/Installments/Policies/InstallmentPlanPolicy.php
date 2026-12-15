<?php

declare(strict_types=1);

namespace App\Modules\Installments\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Installments\Models\InstallmentPlan;

/**
 * Installment plans (F15.1): every action — creating,
 * assessing/waiving fees, settling, restructuring and
 * cancelling — requires `installments.manage`
 * (owner/manager/accountant).
 */
final class InstallmentPlanPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function manage(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'installments.manage');
    }

    public function viewAny(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function view(User $user, Business $business, InstallmentPlan $plan): bool
    {
        return $this->manage($user, $business);
    }

    public function create(User $user, Business $business): bool
    {
        return $this->manage($user, $business);
    }

    public function assess(User $user, Business $business, InstallmentPlan $plan): bool
    {
        return $this->manage($user, $business);
    }

    public function waive(User $user, Business $business, InstallmentPlan $plan): bool
    {
        return $this->manage($user, $business);
    }

    public function settle(User $user, Business $business, InstallmentPlan $plan): bool
    {
        return $this->manage($user, $business);
    }

    public function collect(User $user, Business $business, InstallmentPlan $plan): bool
    {
        return $this->manage($user, $business);
    }

    public function restructure(User $user, Business $business, InstallmentPlan $plan): bool
    {
        return $this->manage($user, $business);
    }

    public function cancel(User $user, Business $business, InstallmentPlan $plan): bool
    {
        return $this->manage($user, $business);
    }
}
