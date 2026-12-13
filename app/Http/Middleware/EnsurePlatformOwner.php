<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform console guard (Phase 17, F17.1).
 *
 * Applied to every `/platform/*` route and to the business
 * creation endpoints (F17.9), after `auth` and `two-factor`.
 * A signed-in shop user — even a shop Owner — gets a plain 403
 * (page and JSON alike, no console data in the body, no redirect
 * that reveals the console), and the refusal is written to the
 * audit log as a security event with `business_id` null
 * (P17-ADR-02: the console is not a business).
 */
final class EnsurePlatformOwner
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! Gate::forUser($user)->allows('platform')) {
            AuditLogger::record('platform.access_denied', $user instanceof User ? $user : null, [
                'path' => ['old' => null, 'new' => $request->path()],
                'method' => ['old' => null, 'new' => $request->method()],
            ], $user instanceof User ? $user : null, null);

            abort(403, trans('platform.forbidden'));
        }

        return $next($request);
    }
}
