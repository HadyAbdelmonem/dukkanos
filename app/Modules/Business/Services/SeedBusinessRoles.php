<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Permission;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Support\RoleTemplates;

/**
 * Seeds the five template roles for a business (F2.4). Idempotent:
 * roles that already exist for the business are skipped, and
 * their permission rows are synced (updateOrInsert). Called by
 * CreateBusinessAction, the BusinessFactory, and migration 000015
 * (which mirrors this logic in raw queries — see that file).
 */
final class SeedBusinessRoles
{
    public function for(Business $business): void
    {
        foreach (RoleTemplates::templates() as $template => $permissionNames) {
            /** @var Role $role */
            $role = Role::query()->firstOrCreate(
                [
                    'business_id' => $business->getKey(),
                    'template' => $template,
                ],
                ['name' => RoleTemplates::templateNames()[$template]],
            );

            $permissionIds = Permission::query()
                ->whereIn('name', $permissionNames)
                ->pluck('id')
                ->all();

            $role->permissions()->syncWithoutDetaching($permissionIds);
        }
    }
}
