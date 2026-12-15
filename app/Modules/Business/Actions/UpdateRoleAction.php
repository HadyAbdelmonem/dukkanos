<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Permission;
use App\Modules\Business\Models\Role;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Update a role (F2.4). Templates can have their permissions edited
 * but never be renamed; custom roles can be renamed and have their
 * permissions edited.
 *
 * @param  array{name?: string, permissions?: array<int, string>}  $data
 */
final class UpdateRoleAction extends Action
{
    protected function handle(mixed ...$args): Role
    {
        /** @var Role $role */
        /** @var User $actor */
        [$role, $data, $actor] = $args;

        if (array_key_exists('name', $data) && $role->isTemplate()) {
            throw ValidationException::withMessages([
                'name' => trans('roles.cannot_rename_template'),
            ]);
        }

        $changes = [];

        if (array_key_exists('name', $data) && $role->name !== $data['name']) {
            $changes['name'] = ['old' => $role->name, 'new' => $data['name']];
            $role->name = $data['name'];
        }

        if (array_key_exists('permissions', $data)) {
            $old = $role->permissions()->pluck('name')->sort()->values()->all();
            $new = $data['permissions'];
            sort($new);

            if ($old !== $new) {
                $changes['permissions'] = ['old' => $old, 'new' => $new];
            }

            $permissionIds = Permission::query()
                ->whereIn('name', $data['permissions'])
                ->pluck('id')
                ->all();

            $role->permissions()->sync($permissionIds);
        }

        $role->save();

        AuditLogger::record('roles.updated', $role, $changes, $actor, $role->business_id);

        return $role;
    }
}
