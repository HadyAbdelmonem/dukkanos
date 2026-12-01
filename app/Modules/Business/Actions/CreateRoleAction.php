<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Permission;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Create a custom role (F2.4). Only custom roles are created here;
 * the five templates are seeded by SeedBusinessRoles. Permission
 * names must exist in the catalog.
 *
 * @param  array{name: string, permissions: array<int, string>}  $data
 */
final class CreateRoleAction extends Action
{
    protected function handle(mixed ...$args): Role
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $role = Role::create([
            'business_id' => $business->getKey(),
            'name' => $data['name'],
            'template' => RoleTemplates::TEMPLATE_CUSTOM,
        ]);

        $permissionIds = Permission::query()
            ->whereIn('name', $data['permissions'])
            ->pluck('id')
            ->all();

        $role->permissions()->sync($permissionIds);

        AuditLogger::record('roles.created', $role, [
            'name' => $data['name'],
            'permissions' => $data['permissions'],
        ], $actor, $business->getKey());

        return $role;
    }
}
