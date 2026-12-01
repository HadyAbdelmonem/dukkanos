<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\Password;

/**
 * Send a password-reset link (F2.1).
 *
 * Returns the broker status (`passwords.sent` when the user exists).
 * For an unknown email the broker returns `passwords.user` and nothing
 * is sent or logged — the reply to the user is the same generic message
 * either way, so the existence of an account cannot be probed.
 */
final class RequestPasswordResetAction extends Action
{
    protected function handle(mixed ...$args): string
    {
        [$email] = $args;

        $status = Password::sendResetLink(['email' => $email]);

        if ($status === Password::RESET_LINK_SENT) {
            $user = User::query()->where('email', $email)->firstOrFail();

            AuditLogger::record('auth.password_reset_requested', $user, [], $user);
        }

        return $status;
    }
}
