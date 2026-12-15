<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use Illuminate\Validation\Rules\Password;

/**
 * The password policy (F2.1, PROPOSED — the Phase 0 open item "password
 * policy" is still awaiting the owner's confirmation).
 *
 * Minimum 8 characters, letters + numbers. No symbol requirement
 * (shop-floor usability). One place to change when the owner decides.
 */
final class PasswordPolicy
{
    public static function rules(): Password
    {
        return Password::min(8)->letters()->numbers();
    }
}
