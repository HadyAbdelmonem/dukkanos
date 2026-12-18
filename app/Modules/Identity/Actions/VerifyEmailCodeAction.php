<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Checks a sign-up code (18 Dec 2026).
 *
 * Every failure is the same "no": wrong code, expired code, no code
 * requested. The caller shows one Arabic message, so the form cannot
 * be used to tell a valid address from an invalid one.
 */
final class VerifyEmailCodeAction
{
    public function __invoke(User $user, string $code): bool
    {
        if ($user->email_verified_at !== null) {
            return true;
        }

        if ($user->email_verification_code === null || $user->email_verification_expires_at === null) {
            return false;
        }

        if ($user->email_verification_expires_at->isPast()) {
            return false;
        }

        if (! Hash::check($code, (string) $user->email_verification_code)) {
            return false;
        }

        $user->forceFill([
            'email_verified_at' => now(),
            'email_verification_code' => null,
            'email_verification_expires_at' => null,
        ])->save();

        return true;
    }
}
