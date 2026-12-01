<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;

/**
 * Product policy (F3.1). Variants, attributes and aliases are
 * edited with the product, so they share its create/update
 * permissions. Cross-tenant access never reaches here —
 * controllers resolve the product inside the business (404 for a
 * foreign id).
 */
final class ProductPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'catalog.view');
    }

    public function import(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'catalog.import');
    }

    public function export(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'catalog.export');
    }

    public function printLabels(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'catalog.print_labels');
    }

    public function manageScale(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'catalog.scale_manage');
    }

    public function view(User $user, Product $product): bool
    {
        return $this->permissions->userCan($user, $product->business, 'product.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'product.create');
    }

    public function update(User $user, Product $product): bool
    {
        return $this->permissions->userCan($user, $product->business, 'product.update');
    }

    public function archive(User $user, Product $product): bool
    {
        return $this->permissions->userCan($user, $product->business, 'product.archive');
    }
}
