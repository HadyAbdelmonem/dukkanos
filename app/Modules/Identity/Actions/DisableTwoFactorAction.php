<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\TwoFactorService;
use App\Shared\Audit\AuditLogger;

/**
 * Disable 2FA for a user (F2.2). Clears every 2FA column and drops
 * the challenge flag. The current password is verified by the
 * `current_password` rule in the request before this Action runs, so
 * a stolen live session alone cannot silently disable 2FA.
 */
final class DisableTwoFactorAction extends Action
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var User $user */
        [$user] = $args;

        $this->twoFactor->disable($user);

        AuditLogger::record('auth.two_factor_disabled', $user, [], $user);

        return null;
    }
}
