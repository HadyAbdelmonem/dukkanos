<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Identity\Models\User;

/**
 * Brand policy (F3.1). Viewing the catalog needs `catalog.view`;
 * managing brands needs `brand.manage`. Cross-tenant access never
 * reaches here — controllers resolve the brand inside the business
 * (404 for a foreign id).
 */
final class BrandPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'catalog.view');
    }

    public function view(User $user, Brand $brand): bool
    {
        return $this->permissions->userCan($user, $brand->business, 'catalog.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'brand.manage');
    }

    public function update(User $user, Brand $brand): bool
    {
        return $this->permissions->userCan($user, $brand->business, 'brand.manage');
    }

    public function archive(User $user, Brand $brand): bool
    {
        return $this->permissions->userCan($user, $brand->business, 'brand.manage');
    }
}
