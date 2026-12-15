<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Secure response headers (F12.9, E12.7). Applied to every web
 * response. No Content-Security-Policy here: the app ships inline
 * scripts (the service-worker registration in app.blade.php) and
 * Vite build assets, so a strict CSP needs a nonce pipeline first
 * (Phase 16). The four headers below are safe for this app: nothing
 * embeds it in a frame, and nothing uses camera, microphone, or
 * geolocation.
 */
final class SecureHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        return $response;
    }
}
