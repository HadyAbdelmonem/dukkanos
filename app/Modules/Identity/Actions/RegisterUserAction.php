<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\Hash;

/**
 * Creates an unverified account (18 Dec 2026).
 *
 * The user exists but cannot sign in until the mailed code is entered
 * (the login action refuses an unverified address). No business is
 * created here: the verified user creates their own shop through the
 * existing setup wizard, which also starts the trial.
 *
 * @param  array{name: string, email: string, password: string}  $data
 */
final class RegisterUserAction
{
    public function __invoke(array $data): User
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),

        ]);

        AuditLogger::record('auth.registered', $user, [
            'email' => ['old' => null, 'new' => $user->email],
        ], $user);

        return $user;
    }
}
