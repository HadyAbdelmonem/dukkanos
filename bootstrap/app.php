<?php

use App\Http\Middleware\EnsurePlatformOwner;
use App\Http\Middleware\EnsureTwoFactorSatisfied;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordLoginHistory;
use App\Http\Middleware\RejectAttributionPayload;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\ResolveShopSlug;
use App\Http\Middleware\ResolveTenantContext;
use App\Http\Middleware\SecureHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Machine-to-machine POSTs carry no session and no CSRF token:
        // the ETA e-invoice webhook is authenticated by its HMAC
        // signature (EinvoiceWebhookController), and every shop-bridge
        // call by the X-Bridge-Key header (VerifyBridgeKey).
        //
        // The bridge prefix is listed here as well as on the routes
        // themselves (withoutMiddleware in the Bridge module). The
        // route-level exclusion is what the module documents, but it is
        // not enough on its own: with routes cached, or a route file
        // rebuilt outside the module, POST /api/bridge/sell answered 419
        // «CSRF token mismatch» before VerifyBridgeKey ever ran, so no
        // website sale reached DukkanOS (20 Dec 2026). Path-scoped, so
        // nothing outside /api/bridge/* is loosened.
        $middleware->validateCsrfTokens(except: [
            'einvoice/webhooks/*',
            'api/bridge/*',
        ]);

        // Two-factor enforcement on protected routes (F2.2).
        $middleware->alias([
            'two-factor' => EnsureTwoFactorSatisfied::class,
            // Tenant context resolution on business routes (F2.5).
            'tenant' => ResolveTenantContext::class,
            // Shop address resolution (Phase 18, F18.2): slug ->
            // tenant, before auth, on every /s/{shopSlug} route.
            'shop-slug' => ResolveShopSlug::class,
            // Platform console guard (Phase 17, F17.1): platform
            // owner only, refusals audited.
            'platform' => EnsurePlatformOwner::class,
        ]);

        // Shop address resolution runs before authentication
        // (Phase 18, F18.2): an unknown slug 404s even for a
        // guest deep link, and the auth bounce to sign-in is
        // rewritten to that shop's sign-in.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, ResolveShopSlug::class);

        $middleware->web(prepend: [
            // The request id first (F12.13): everything after it —
            // including the log processor — can read it.
            RequestId::class,
        ]);

        $middleware->web(append: [
            // SetLocale runs first so Inertia shares the right locale/dir.
            SetLocale::class,
            HandleInertiaRequests::class,
            // Secure response headers on every web response (F12.9).
            SecureHeaders::class,
            // Phase 20 (F20.3): attribution fields in a write payload
            // are rejected, never sanitised.
            RejectAttributionPayload::class,
            // Phase 21 (F21.3): every authenticated session gets a
            // device-history row, remember-me restores included.
            RecordLoginHistory::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Inertia error pages (F1.4). Web requests get the localized Vue
        // error page; JSON/API requests keep their JSON response. Note: for
        // unmatched routes the web middleware never runs, so those pages
        // render in the default locale (Arabic).
        // No namespace in this file, so unqualified Throwable is the global
        // class (an import would trigger a PHP "non-compound use" warning).
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return $response;
            }

            $status = $response->getStatusCode();

            // A POST-only URL opened with GET (an old bookmark, a
            // typo) is not a real page: show the app's 404 rather than
            // the framework's English 405 page. A write method on a
            // read-only URI keeps its real 405 — the URI exists, the
            // method is refused (the audit viewer relies on this).
            if ($status === 405 && $request->isMethodSafe()) {
                return Inertia::render('Errors/404', [
                    'status' => 404,
                    'requestId' => null,
                ])->toResponse($request)->setStatusCode(404);
            }

            if (in_array($status, [403, 404, 419, 500], true)) {
                return Inertia::render("Errors/{$status}", [
                    'status' => $status,
                    // The F12.13 request id (also the X-Request-Id
                    // response header and the log context), shown on
                    // the 500 page so support can find the log lines.
                    // It is an opaque id only — no internals leak.
                    'requestId' => $status === 500
                        ? $request->attributes->get('request_id')
                        : null,
                ])->toResponse($request)->setStatusCode($status);
            }

            return $response;
        });
    })->create();
