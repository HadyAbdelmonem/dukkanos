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
use Illuminate\Validation\ValidationException;

/**
 * Revoke one of a user's sessions (F2.1).
 *
 * Revoking deletes the session row, so the next request carrying that
 * session's cookie finds no session and the user is a guest again
 * (E2.1: "a revoked session cannot continue using protected
 * endpoints"). The current session cannot be revoked — it is ended by
 * logout instead. The delete and its audit row commit together.
 *
 * The user's remember token is rotated as well: without that, a
 * "remember me" recaller cookie from the revoked device would silently
 * re-authenticate it on the next request (the guard falls back to the
 * recaller when the session has no login key). Rotating the token
 * invalidates every recaller cookie — the user's other devices keep
 * their live sessions, they only have to log in again after those
 * sessions expire.
 */
final class RevokeSessionAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var User $user */
        [$user, $sessionId, $currentSessionId] = $args;

        if ($sessionId === $currentSessionId) {
            throw ValidationException::withMessages([
                'session' => trans('auth.session_current_cannot_revoke'),
            ]);
        }

        $deleted = DB::table('sessions')
            ->where('id', $sessionId)
            ->where('user_id', $user->getKey())
            ->delete();

        if ($deleted === 0) {
            throw ValidationException::withMessages([
                'session' => trans('auth.session_not_found'),
            ]);
        }

        // Invalidate every "remember me" recaller cookie (see the class
        // docblock): a revoked device must not re-authenticate itself.
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        app(LoginHistoryRecorder::class)->close(
            $sessionId,
            LoginHistory::ENDED_REVOKED_BY_SELF,
            $user,
        );

        // Phase 21: audit the opaque reference, never the raw
        // session id (a bearer credential, P21-ADR-01).
        AuditLogger::record('auth.session_revoked', $user, [
            'session_reference' => [
                'old' => null,
                'new' => substr(LoginHistory::hashSessionId($sessionId), 0, 16),
            ],
        ], $user);

        return null;
    }
}
