<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\LoginHistoryRecorder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 21 (F21.3): make sure every authenticated session has a
 * login-history row, including paths that never pass LoginAction
 * — remember-me recaller restores above all (a restored device is
 * still a device the owner must see and be able to revoke).
 *
 * Post-response and marker-guarded: a session that already
 * carries its history hash costs no query. Attribution follows
 * P21-ADR-01 (shop address, else sole active membership, else
 * null; platform owner never attributed).
 */
final class RecordLoginHistory
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();

        // The request's own session store (not the container
        // helper): StartSession owns this instance.
        if (! $user instanceof User || ! $request->hasSession()) {
            return $response;
        }

        $session = $request->session();

        if (! $session->isStarted()) {
            return $response;
        }

        $hash = LoginHistory::hashSessionId($session->getId());

        if ($session->get(LoginHistoryRecorder::SESSION_MARKER) === $hash) {
            return $response;
        }

        $shop = $request->attributes->get('shop_business');

        app(LoginHistoryRecorder::class)->record(
            $user,
            $session->getId(),
            $request->ip(),
            $request->userAgent(),
            $shop instanceof Business ? $shop : null,
        );

        return $response;
    }
}
