<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\Category;
use App\Modules\Identity\Models\User;

/**
 * Category policy (F3.1). Viewing the catalog needs
 * `catalog.view`; managing categories needs `category.manage`.
 * Cross-tenant access never reaches here — controllers resolve
 * the category inside the business (404 for a foreign id).
 */
final class CategoryPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'catalog.view');
    }

    public function view(User $user, Category $category): bool
    {
        return $this->permissions->userCan($user, $category->business, 'catalog.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'category.manage');
    }

    public function update(User $user, Category $category): bool
    {
        return $this->permissions->userCan($user, $category->business, 'category.manage');
    }

    public function archive(User $user, Category $category): bool
    {
        return $this->permissions->userCan($user, $category->business, 'category.manage');
    }
}
