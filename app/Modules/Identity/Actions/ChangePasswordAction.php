<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\Hash;

/**
 * Change a user's password (F2.1). The current password is verified by
 * the `current_password` rule in ChangePasswordRequest before this
 * Action runs. The new password is never stored in the audit log.
 */
final class ChangePasswordAction extends Action
{
    protected function handle(mixed ...$args): User
    {
        /** @var User $user */
        [$user, $newPassword] = $args;

        $user->forceFill(['password' => Hash::make($newPassword)])->save();

        AuditLogger::record('auth.password_changed', $user, [], $user);

        return $user;
    }
}
