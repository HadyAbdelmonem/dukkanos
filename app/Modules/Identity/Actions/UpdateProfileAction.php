<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Update a user's profile (F2.1): name and email. The update and its
 * audit row commit together.
 *
 * @param  array{name: string, email: string}  $data
 */
final class UpdateProfileAction extends Action
{
    protected function handle(mixed ...$args): User
    {
        /** @var User $user */
        [$user, $data] = $args;

        $changes = [];

        foreach (['name', 'email'] as $field) {
            if ($user->getAttribute($field) !== $data[$field]) {
                $changes[$field] = [
                    'old' => $user->getAttribute($field),
                    'new' => $data[$field],
                ];
            }
        }

        $user->update($data);

        AuditLogger::record('auth.profile_updated', $user, $changes, $user);

        return $user;
    }
}
