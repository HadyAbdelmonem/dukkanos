<?php

declare(strict_types=1);

use App\Modules\Bridge\Http\BridgeController;
use App\Modules\Bridge\Http\VerifyBridgeKey;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

/*
 * The shop bridge. Registered from routes/web.php like every other module,
 * but every route here is machine-to-machine: the shared-secret middleware
 * replaces the session, and CSRF is skipped per route because there is no
 * browser and no cookie on these calls.
 *
 * The class named here is the one the web group actually carries. Laravel 13
 * renamed ValidateCsrfToken to PreventRequestForgery and kept the old name
 * only as a deprecated subclass, so excluding the old name excluded nothing
 * and every bridge POST answered 419 before VerifyBridgeKey ran (20 Dec 2026).
 * bootstrap/app.php also lists api/bridge/* in validateCsrfTokens(except:),
 * so the prefix stays exempt even if this file is rebuilt.
 */
Route::prefix('api/bridge')
    ->middleware([VerifyBridgeKey::class])
    ->group(function (): void {
        Route::get('/ping', [BridgeController::class, 'ping'])
            ->withoutMiddleware([PreventRequestForgery::class])
            ->name('bridge.ping');

        Route::get('/products', [BridgeController::class, 'products'])
            ->withoutMiddleware([PreventRequestForgery::class])
            ->name('bridge.products');

        Route::get('/outbox', [BridgeController::class, 'outbox'])
            ->withoutMiddleware([PreventRequestForgery::class])
            ->name('bridge.outbox');

        Route::post('/sell', [BridgeController::class, 'sell'])
            ->withoutMiddleware([PreventRequestForgery::class])
            ->name('bridge.sell');

        Route::post('/release', [BridgeController::class, 'release'])
            ->withoutMiddleware([PreventRequestForgery::class])
            ->name('bridge.release');
    });
