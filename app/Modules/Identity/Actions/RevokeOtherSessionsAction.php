<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Revoke every session of the user except the current one
 * (Settings/rest Batch A). Same mechanics as RevokeSessionAction:
 * deleting the rows ends those devices, and rotating the remember
 * token kills their "remember me" recaller cookies so a revoked
 * device cannot silently re-authenticate. The current session is
 * never touched. Returns how many sessions were revoked.
 */
final class RevokeOtherSessionsAction extends Action
{
    protected function handle(mixed ...$args): int
    {
        /** @var User $user */
        /** @var string $currentSessionId */
        [$user, $currentSessionId] = $args;

        $deleted = DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $currentSessionId)
            ->delete();

        if ($deleted > 0) {
            // Invalidate every "remember me" recaller cookie (see
            // RevokeSessionAction's docblock).
            $user->forceFill(['remember_token' => Str::random(60)])->save();

            AuditLogger::record('auth.other_sessions_revoked', $user, [
                'revoked_count' => ['old' => null, 'new' => $deleted],
            ], $user);
        }

        return $deleted;
    }
}
