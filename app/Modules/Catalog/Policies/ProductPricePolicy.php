<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Identity\Models\User;

/** Product-price policy (F3.3). Prices are edited with the product. */
final class ProductPricePolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'catalog.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'price.manage');
    }

    public function delete(User $user, ProductPrice $row): bool
    {
        return $this->permissions->userCan($user, $row->business, 'price.manage');
    }
}
