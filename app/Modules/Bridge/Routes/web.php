<?php

declare(strict_types=1);

use App\Modules\Bridge\Http\BridgeController;
use App\Modules\Bridge\Http\VerifyBridgeKey;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

/*
 * The shop bridge. Registered from routes/web.php like every other module,
 * but every route here is machine-to-machine: the shared-secret middleware
 * replaces the session, and CSRF is skipped per route because there is no
 * browser and no cookie on these calls.
 */
Route::prefix('api/bridge')
    ->middleware([VerifyBridgeKey::class])
    ->group(function (): void {
        Route::get('/ping', [BridgeController::class, 'ping'])
            ->withoutMiddleware([ValidateCsrfToken::class])
            ->name('bridge.ping');

        Route::get('/products', [BridgeController::class, 'products'])
            ->withoutMiddleware([ValidateCsrfToken::class])
            ->name('bridge.products');

        Route::get('/outbox', [BridgeController::class, 'outbox'])
            ->withoutMiddleware([ValidateCsrfToken::class])
            ->name('bridge.outbox');

        Route::post('/sell', [BridgeController::class, 'sell'])
            ->withoutMiddleware([ValidateCsrfToken::class])
            ->name('bridge.sell');

        Route::post('/release', [BridgeController::class, 'release'])
            ->withoutMiddleware([ValidateCsrfToken::class])
            ->name('bridge.release');
    });
