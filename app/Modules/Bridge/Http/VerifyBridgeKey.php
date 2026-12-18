<?php

declare(strict_types=1);

namespace App\Modules\Bridge\Http;

use App\Modules\Bridge\Support\BridgeTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates the shop bridge with the shared secret in X-Bridge-Key.
 * Machine to machine only: no session, no CSRF, constant-time compare.
 */
final class VerifyBridgeKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $given = (string) $request->header('X-Bridge-Key', '');

        // The key decides the business. Nothing in the request body can change
        // it: a caller holding shop A's key is shop A for every query below.
        $businessId = BridgeTenant::resolve($given);

        if ($businessId === null) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        BridgeTenant::set($businessId);

        try {
            return $next($request);
        } finally {
            // A process that serves more than one request (queue worker,
            // Octane, a keep-alive FPM child) would otherwise carry this
            // shop's tenant into the next request (audit, 18 Dec 2026).
            BridgeTenant::forget();
        }
    }
}
