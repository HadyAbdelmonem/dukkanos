<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Identity\Models\User;

/** Price-list policy (F3.3). Viewing reuses `catalog.view`. */
final class PriceListPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'catalog.view');
    }

    public function view(User $user, PriceList $list): bool
    {
        return $this->permissions->userCan($user, $list->business, 'catalog.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'price_list.manage');
    }

    public function update(User $user, PriceList $list): bool
    {
        return $this->permissions->userCan($user, $list->business, 'price_list.manage');
    }

    public function archive(User $user, PriceList $list): bool
    {
        return $this->permissions->userCan($user, $list->business, 'price_list.manage');
    }
}
