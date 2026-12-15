<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/** Price-history policy (F3.3). History is read-only by design. */
final class PriceHistoryPolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'price_history.view');
    }

    public function bulkUpdate(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'price.bulk_update');
    }
}
