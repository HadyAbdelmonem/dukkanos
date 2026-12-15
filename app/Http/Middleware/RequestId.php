<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Request IDs (F12.13, E12.24). An incoming `X-Request-Id` is
 * honoured when it is a short printable string; otherwise a fresh
 * UUID is minted. The id rides on the request attributes (so the
 * log processor can read it) and on every response — including
 * error pages — so support can find the exact log lines from the
 * id a user quotes.
 */
final class RequestId
{
    public const HEADER = 'X-Request-Id';

    public const MAX_LENGTH = 128;

    public function handle(Request $request, Closure $next): Response
    {
        // HeaderBag::get() returns the first value as a string
        // (or null when absent) — never an array.
        $incoming = $request->headers->get(self::HEADER);

        $id = is_string($incoming)
            && $incoming !== ''
            && strlen($incoming) <= self::MAX_LENGTH
            && preg_match('/^[[:print:]]+$/', $incoming) === 1
            ? $incoming
            : (string) Str::uuid();

        $request->attributes->set('request_id', $id);

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }
}
