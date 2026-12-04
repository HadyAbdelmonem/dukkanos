<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'laravelVersion' => app()->version(),
        'phpVersion' => PHP_VERSION,
    ]);
});

// Application health (F1.4): JSON status + a real database ping.
Route::get('/health', HealthController::class)->name('health');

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
