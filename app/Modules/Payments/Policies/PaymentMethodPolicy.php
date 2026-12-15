<?php

declare(strict_types=1);

namespace App\Modules\Payments\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\PaymentMethod;

/**
 * Payment-method policy (F5.5). The
 * settings pages are all gated on
 * `payment_method.edit_settings` (F2.9,
 * tenant scope). The POS read path is
 * F8.2's, not this policy's.
 */
final class PaymentMethodPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'payment_method.edit_settings');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'payment_method.edit_settings');
    }

    public function update(User $user, PaymentMethod $method): bool
    {
        return $this->permissions->userCan($user, $method->business, 'payment_method.edit_settings');
    }

    public function setActive(User $user, PaymentMethod $method): bool
    {
        return $this->permissions->userCan($user, $method->business, 'payment_method.edit_settings');
    }
}
