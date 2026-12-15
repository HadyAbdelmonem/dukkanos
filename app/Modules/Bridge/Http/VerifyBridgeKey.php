<?php

declare(strict_types=1);

namespace App\Modules\Bridge\Http;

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
        $expected = (string) config('bridge.key');
        $given = (string) $request->header('X-Bridge-Key', '');

        if ($expected === '' || $given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        return $next($request);
    }
}
