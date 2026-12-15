<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureTwoFactorSatisfied;
use App\Http\Middleware\ResolveTenantContext;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;

/**
 * Fix v2 item 1 — every business-scoped route must sit behind
 * auth + two-factor + tenant. Consignment, Installments and
 * Projects once registered their routes with no middleware group
 * at all, so a guest got a 500 (null user) instead of a redirect
 * to /login and two-factor was never enforced there.
 *
 * Middleware aliases appear verbatim in gatherMiddleware()
 * ('auth', 'two-factor', 'tenant'); the FQCN equivalents are
 * accepted too so using the class directly is not a false alarm.
 * There are no legitimate exceptions under businesses/: the
 * first-run wizard (no tenant yet) lives under /setup, and the
 * two-factor challenge routes under /two-factor.
 */
it('protects every businesses/ route with auth, two-factor and tenant', function (): void {
    $required = [
        'auth' => Authenticate::class,
        'two-factor' => EnsureTwoFactorSatisfied::class,
        'tenant' => ResolveTenantContext::class,
    ];

    $checked = 0;
    $failures = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'businesses/')) {
            continue;
        }

        $checked++;

        // Strip any ":parameter" suffix (e.g. throttle:...) before
        // comparing; the three guards take no parameters today.
        $middleware = array_map(
            fn (string $name): string => explode(':', $name, 2)[0],
            $route->gatherMiddleware(),
        );

        foreach ($required as $alias => $class) {
            if (! in_array($alias, $middleware, true) && ! in_array($class, $middleware, true)) {
                $failures[] = implode(',', $route->methods()).' '.$route->uri()
                    .' ('.($route->getName() ?? 'unnamed').") is missing '{$alias}'";
            }
        }
    }

    expect($checked)->toBeGreaterThan(0)
        ->and($failures)->toBe([]);
});
