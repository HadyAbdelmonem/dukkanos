<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Actions\Action;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\LoginHistoryRecorder;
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

        $otherIds = DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $currentSessionId)
            ->pluck('id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        $deleted = DB::table('sessions')
            ->whereIn('id', $otherIds)
            ->delete();

        if ($deleted > 0) {
            // Invalidate every "remember me" recaller cookie (see
            // RevokeSessionAction's docblock).
            $user->forceFill(['remember_token' => Str::random(60)])->save();

            app(LoginHistoryRecorder::class)->closeMany(
                $otherIds,
                LoginHistory::ENDED_REVOKED_BY_SELF,
                $user,
            );

            AuditLogger::record('auth.other_sessions_revoked', $user, [
                'revoked_count' => ['old' => null, 'new' => $deleted],
            ], $user);
        }

        return $deleted;
    }
}
