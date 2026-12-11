<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PwaFilesController;
use App\Http\Controllers\PwaIconController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Root (Settings/rest Batch C): no public landing/showcase page —
// guests go to login, signed-in users to their businesses (the
// two-factor middleware on that route still applies from there).
Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('businesses.index')
        : redirect()->route('login');
});

// User manual (F12.7): the Arabic-first help page, behind auth so only
// signed-in users read it. No business param — it documents the whole app.
Route::middleware(['auth', 'two-factor'])->group(function (): void {
    Route::get('/help/manual', fn () => Inertia::render('Help/Manual'))
        ->name('help.manual');
});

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

// Business routes (F2.3): businesses, settings, branches.
// They live in the module (app/Modules/Business/Routes/web.php).
require __DIR__.'/../app/Modules/Business/Routes/web.php';

// Catalog routes (F3.1): categories, brands, products, variants,
// attributes, aliases, product images.
// They live in the module (app/Modules/Catalog/Routes/web.php).
require __DIR__.'/../app/Modules/Catalog/Routes/web.php';

// Accounting routes (F4.1): chart of accounts.
// They live in the module (app/Modules/Accounting/Routes/web.php).
require __DIR__.'/../app/Modules/Accounting/Routes/web.php';

// Parties routes (F5.1): customers.
// They live in the module (app/Modules/Parties/Routes/web.php).
require __DIR__.'/../app/Modules/Parties/Routes/web.php';

// Employees (HR, Dec 2026). They live in the module
// (app/Modules/Hr/Routes/web.php).
require __DIR__.'/../app/Modules/Hr/Routes/web.php';

// Payment methods routes (F5.5).
// They live in the module (app/Modules/Payments/Routes/web.php).
require __DIR__.'/../app/Modules/Payments/Routes/web.php';

// Inventory routes (F6.1): warehouses.
// They live in the module (app/Modules/Inventory/Routes/web.php).
require __DIR__.'/../app/Modules/Inventory/Routes/web.php';

// Purchasing routes (F7.1): purchase invoices.
// They live in the module (app/Modules/Purchasing/Routes/web.php).
require __DIR__.'/../app/Modules/Purchasing/Routes/web.php';

// Sales routes (F8.1): pricing preview.
// They live in the module (app/Modules/Sales/Routes/web.php).
require __DIR__.'/../app/Modules/Sales/Routes/web.php';

// Tax routes (F13.1): VAT returns.
// They live in the module (app/Modules/Tax/Routes/web.php).
require __DIR__.'/../app/Modules/Tax/Routes/web.php';

// FX routes (F14.1): exchange rates.
// They live in the module (app/Modules/Fx/Routes/web.php).
require __DIR__.'/../app/Modules/Fx/Routes/web.php';

// Landed-cost routes (F14.5).
// They live in the module (app/Modules/LandedCost/Routes/web.php).
require __DIR__.'/../app/Modules/LandedCost/Routes/web.php';

// Installment routes (F15.1).
// They live in the module (app/Modules/Installments/Routes/web.php).
require __DIR__.'/../app/Modules/Installments/Routes/web.php';

// Project routes (F15.2).
// They live in the module (app/Modules/Projects/Routes/web.php).
require __DIR__.'/../app/Modules/Projects/Routes/web.php';

// Consignment (F15.3): receipts and unsold returns.
// They live in the module (app/Modules/Consignment/Routes/web.php).
require __DIR__.'/../app/Modules/Consignment/Routes/web.php';
