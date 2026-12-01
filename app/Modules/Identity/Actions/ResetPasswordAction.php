<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

/**
 * Complete a password reset (F2.1).
 *
 * The broker validates the token (single-use; expires after 60 min
 * per config/auth.php) and deletes it on success. Returns the broker
 * status (`passwords.reset` on success).
 *
 * @param  array{token: string, email: string, password: string}  $data
 */
final class ResetPasswordAction extends Action
{
    protected function handle(mixed ...$args): string
    {
        [$data] = $args;

        return Password::reset($data, function (User $user, string $password): void {
            $user->forceFill(['password' => Hash::make($password)])->save();

            AuditLogger::record('auth.password_reset_completed', $user, [], $user);
        });
    }
}
