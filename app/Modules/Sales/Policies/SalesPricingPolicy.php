<?php

declare(strict_types=1);

namespace App\Modules\Sales\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * Sales pricing policy (F8.1). The preview
 * is a read gated on `sales.view` — tenant
 * scope, no per-record scoping. Bound to
 * the pricing service (there is no sales
 * document model until F8.3).
 */
final class SalesPricingPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function preview(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.view');
    }
}
