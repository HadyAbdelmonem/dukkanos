<?php

declare(strict_types=1);

use App\Modules\Platform\Controllers\PlatformActivityController;
use App\Modules\Platform\Controllers\PlatformAlertsController;
use App\Modules\Platform\Controllers\PlatformDashboardController;
use App\Modules\Platform\Controllers\PlatformPlansController;
use App\Modules\Platform\Controllers\PlatformShopsController;
use App\Modules\Platform\Controllers\PlatformSubscriptionsController;
use App\Modules\Platform\Controllers\PlatformSupportController;
use App\Modules\Platform\Controllers\PlatformUsersController;
use App\Modules\Platform\Controllers\ShopAddressController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Platform console routes (Phase 17, F17.1–F17.8)
|--------------------------------------------------------------------------
|
| Required from routes/web.php. The console is NOT a business:
| no `tenant` middleware, no business context bound. Every route
| sits behind auth + two-factor + the `platform` guard
| (EnsurePlatformOwner), which 403s a shop user — page and JSON
| alike — and audits the refusal.
|
*/

Route::middleware(['auth', 'two-factor', 'platform'])
    ->prefix('platform')
    ->name('platform.')
    ->group(function (): void {
        Route::get('/', [PlatformDashboardController::class, 'index'])->name('index');

        // Support reports from every shop (Dec 2026): the console reads and
        // answers them, and the answer is visible to the shop that filed it.
        Route::get('/support', [PlatformSupportController::class, 'index'])->name('support.index');
        Route::post('/support/{report}/answer', [PlatformSupportController::class, 'answer'])->name('support.answer');

        Route::get('/shops', [PlatformShopsController::class, 'index'])->name('shops.index');
        Route::get('/shops/create', [PlatformShopsController::class, 'create'])->name('shops.create');
        // Live slug availability (Phase 18, F18.1) — registered
        // before shops/{business} so it is never read as an id.
        Route::get('/shops/subdomain-available', [PlatformShopsController::class, 'subdomainAvailable'])
            ->name('shops.subdomain_available');
        Route::post('/shops', [PlatformShopsController::class, 'store'])->name('shops.store');
        Route::get('/shops/{business}', [PlatformShopsController::class, 'show'])->name('shops.show');
        Route::post('/shops/{business}/suspend', [PlatformShopsController::class, 'suspend'])
            ->name('shops.suspend');
        Route::post('/shops/{business}/activate', [PlatformShopsController::class, 'activate'])
            ->name('shops.activate');
        // Rename the shop address (Phase 18, F18.7): the only
        // place a slug can change.
        Route::post('/shops/{business}/subdomain', [PlatformShopsController::class, 'renameSubdomain'])
            ->name('shops.subdomain.rename');

        // Assign a plan to the shop (18 Dec 2026). A plan only ever
        // limits NEW invitations; it never removes or blocks anyone
        // already in the shop.
        Route::post('/shops/{business}/plan', [PlatformShopsController::class, 'setPlan'])
            ->name('shops.plan.update');

        // Subscriptions (18 Dec 2026): paying shops and trial shops,
        // with activate / suspend / reactivate per row.
        Route::get('/subscribers', [PlatformSubscriptionsController::class, 'subscribers'])
            ->name('subscribers.index');
        Route::get('/trials', [PlatformSubscriptionsController::class, 'trials'])
            ->name('trials.index');
        Route::post('/subscriptions/{business}/activate', [PlatformSubscriptionsController::class, 'activate'])
            ->name('subscriptions.activate');
        Route::post('/subscriptions/{business}/suspend', [PlatformSubscriptionsController::class, 'suspend'])
            ->name('subscriptions.suspend');
        Route::post('/subscriptions/{business}/reactivate', [PlatformSubscriptionsController::class, 'reactivate'])
            ->name('subscriptions.reactivate');
        Route::post('/subscriptions/{business}/note', [PlatformSubscriptionsController::class, 'note'])
            ->name('subscriptions.note');

        // Plans (18 Dec 2026): the tier catalogue the shop page assigns.
        Route::get('/plans', [PlatformPlansController::class, 'index'])->name('plans.index');
        Route::post('/plans', [PlatformPlansController::class, 'store'])->name('plans.store');
        Route::post('/plans/{plan}', [PlatformPlansController::class, 'update'])->name('plans.update');

        // Alerts (18 Dec 2026): every shop's end date, nearest first.
        Route::get('/alerts', [PlatformAlertsController::class, 'index'])->name('alerts.index');

        Route::get('/users', [PlatformUsersController::class, 'index'])->name('users.index');
        Route::get('/activity', [PlatformActivityController::class, 'index'])->name('activity.index');
    });

/*
|--------------------------------------------------------------------------
| Shop address (Phase 18, F18.2, P18-ADR-01)
|--------------------------------------------------------------------------
|
| `GET /s/<slug>` is the shop's front door. ResolveShopSlug runs
| before auth: unknown/reserved slug 404s, a retired slug
| redirects to the new address. The business routes themselves
| are re-registered under this prefix in routes/web.php; the
| shop's sign-in screens live in the Identity module routes.
|
*/

Route::middleware('shop-slug')
    ->get('/s/{shopSlug}', [ShopAddressController::class, 'home'])
    ->name('shop.home');
