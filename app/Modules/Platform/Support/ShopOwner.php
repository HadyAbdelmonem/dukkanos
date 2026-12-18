<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\TenantScope;

/**
 * Who to write to for a shop (18 Dec 2026).
 *
 * `provisioned_owner_id` is stamped only for shops created from the
 * console; the older shops were made before that column existed. So the
 * console falls back to the active member holding the Owner role,
 * which is the same person the shop itself calls its owner.
 */
final class ShopOwner
{
    public static function for(?Business $business): ?User
    {
        if ($business === null) {
            return null;
        }

        if ($business->owner instanceof User) {
            return $business->owner;
        }

        return BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $business->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->whereHas('memberRoles', fn ($query) => $query->whereHas(
                'role',
                fn ($role) => $role
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('template', RoleTemplates::TEMPLATE_OWNER),
            ))
            ->with('user')
            ->first()
            ?->user;
    }
}
