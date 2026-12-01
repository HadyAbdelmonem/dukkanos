<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\TwoFactorService;
use App\Shared\Audit\AuditLogger;

/**
 * Replace a user's recovery codes with a fresh set (F2.2). The old
 * codes stop working immediately. The current password is verified
 * by the `current_password` rule in the request before this Action
 * runs. Returns the new codes (plaintext, shown once).
 */
final class RegenerateRecoveryCodesAction extends Action
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    /** @return array<int, string> the new recovery codes, shown once. */
    protected function handle(mixed ...$args): array
    {
        /** @var User $user */
        [$user] = $args;

        $codes = $this->twoFactor->generateRecoveryCodes($user);

        AuditLogger::record('auth.two_factor_recovery_codes_regenerated', $user, [], $user);

        return $codes;
    }
}
