<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Grant the platform-owner flag (Phase 17, F17.1).
 *
 * This seeder is the ONLY way `users.is_platform_owner` is ever
 * set: no form, no endpoint, no mass assignment. Run it
 * explicitly with the owner's email in the environment:
 *
 *   PLATFORM_OWNER_EMAIL=owner@example.com \
 *     php artisan db:seed --class=PlatformOwnerSeeder
 *
 * The account must already exist (it is the owner's normal
 * account). Granting is audited (`platform.owner_granted`,
 * business_id null); re-running for an already-granted account
 * is a no-op and writes no duplicate audit row.
 */
class PlatformOwnerSeeder extends Seeder
{
    public function run(): void
    {
        $email = trim((string) config('platform.owner_email', ''));

        if ($email === '') {
            throw new RuntimeException(
                'PLATFORM_OWNER_EMAIL is not set; refusing to guess the platform owner.',
            );
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            throw new RuntimeException(
                "No user with email {$email}; create the account first, then grant.",
            );
        }

        if ($user->isPlatformOwner()) {
            return;
        }

        $user->forceFill(['is_platform_owner' => true])->save();

        AuditLogger::record('platform.owner_granted', $user, [
            'is_platform_owner' => ['old' => false, 'new' => true],
            'via' => ['old' => null, 'new' => 'PlatformOwnerSeeder'],
        ], $user, null);
    }
}
