<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PwaFilesController;
use App\Http\Controllers\PwaIconController;
use App\Modules\Identity\Services\PostLoginLanding;
use App\Modules\Platform\Support\ShopAddress;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Root: no public landing/showcase page — guests go to login,
// signed-in users to their landing (Phase 18, F18.5): the
// platform owner to the console, a single-business user straight
// to that shop's dashboard, everyone else to the chooser. The
// two-factor middleware on the target route still applies.
Route::get('/', function () {
    $user = auth()->user();

    return $user !== null
        ? redirect()->to(app(PostLoginLanding::class)->pathFor($user))
        : redirect()->route('login');
});

// User manual (F12.7): the Arabic-first help page, behind auth so only
// signed-in users read it. No business param — it documents the whole app.
Route::middleware(['auth', 'two-factor'])->group(function (): void {
    Route::get('/help/manual', fn () => Inertia::render('Help/Manual'))
        ->name('help.manual');
});

// Legal pages (18 Dec 2026): public, reachable before sign-up. The
// consent box on /register links to both, and every signed-out screen
// carries them in its footer.
Route::get('/terms', fn () => Inertia::render('Legal/Terms'))->name('terms');
Route::get('/privacy', fn () => Inertia::render('Legal/Privacy'))->name('privacy');

Route::get('/health', HealthController::class)->name('health');

// PWA icons (F12.5): rendered on demand with GD and cached on the public
// disk — the icons are not committed PNGs (the snapshot is text-only).
Route::get('/pwa/icon-{size}.png', [PwaIconController::class, 'icon'])
    ->where('size', '192|512')
    ->name('pwa.icon');

// PWA manifest + service worker (F12.5): the static files in public/,
// served by these routes when the web server does not serve them first.
Route::get('/manifest.webmanifest', [PwaFilesController::class, 'manifest'])
    ->name('pwa.manifest');
Route::get('/sw.js', [PwaFilesController::class, 'serviceWorker'])
    ->name('pwa.sw');

// UI locale switch (F1.4): stores the locale in the session only.
Route::post('/locale/{locale}', LocaleController::class)->name('locale.switch');

// Identity routes (F2.1): login, password reset, profile, sessions.
// They live in the module (app/Modules/Identity/Routes/web.php).
require __DIR__.'/../app/Modules/Identity/Routes/web.php';

// Business-scoped module routes. Each module keeps its routes in
// app/Modules/<Module>/Routes/web.php; they are registered twice:
//
//  1. At the legacy root (`/businesses/{business}/...`) —
//     existing bookmarks, printed links and the test suite keep
//     working, membership still enforced on every request.
//  2. Under the shop address (`/s/<slug>/businesses/{business}/...`,
//     Phase 18, F18.2/F18.3, P18-ADR-01) with the `shop.` name
//     prefix and ResolveShopSlug first: the slug resolves the
//     tenant before auth and a `{business}` that disagrees with
//     it 404s, even for a member of both shops.
//
// Non-business surfaces inside those files (setup wizard,
// invites, the e-invoice webhook) check
// ShopAddress::$registeringPrefixedRoutes and stay root-only.
$businessModules = [
    'Business',
    'Catalog',
    'Accounting',
    'Parties',
    'Hr',
    'Payments',
    'Inventory',
    'Purchasing',
    'Sales',
    'Tax',
    'Fx',
    'LandedCost',
    'Installments',
    'Projects',
    'Consignment',
];

foreach ($businessModules as $module) {
    require __DIR__."/../app/Modules/{$module}/Routes/web.php";
}

ShopAddress::$registeringPrefixedRoutes = true;

Route::middleware('shop-slug')
    ->prefix(ShopAddress::prefix().'/{shopSlug}')
    ->name('shop.')
    ->group(function () use ($businessModules): void {
        foreach ($businessModules as $module) {
            require __DIR__."/../app/Modules/{$module}/Routes/web.php";
        }
    });

ShopAddress::$registeringPrefixedRoutes = false;

// Platform console routes (Phase 17): platform owner only.
// They live in the module (app/Modules/Platform/Routes/web.php).
require __DIR__.'/../app/Modules/Platform/Routes/web.php';

// Shop bridge (website <-> DukkanOS): machine-to-machine routes only, all
// behind the shared-secret middleware. They live in the module
// (app/Modules/Bridge/Routes/web.php).
require __DIR__.'/../app/Modules/Bridge/Routes/web.php';
