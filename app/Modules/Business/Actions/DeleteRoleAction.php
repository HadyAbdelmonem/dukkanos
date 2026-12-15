<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Role;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Delete a custom role (F2.4). Its member assignments are deleted
 * with it. Template roles cannot be deleted — a business always
 * keeps its five templates.
 */
final class DeleteRoleAction extends Action
{
    // `: mixed` (not `: void`): the base Action declares
    // `handle(): mixed`, and `: void` is not covariant with it
    // (same fix as F2.2's DisableTwoFactorAction).
    protected function handle(mixed ...$args): mixed
    {
        /** @var Role $role */
        /** @var User $actor */
        [$role, $actor] = $args;

        if ($role->isTemplate()) {
            throw ValidationException::withMessages([
                'role' => trans('roles.cannot_delete_template'),
            ]);
        }

        $businessId = $role->business_id;
        $name = $role->name;

        $role->memberRoles()->delete();
        $role->permissions()->detach();
        $role->delete();

        AuditLogger::record('roles.deleted', null, [
            'name' => $name,
        ], $actor, $businessId);

        return null;
    }
}
