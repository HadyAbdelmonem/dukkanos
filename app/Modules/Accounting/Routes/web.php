<?php

declare(strict_types=1);

use App\Modules\Accounting\Controllers\ChartOfAccountsController;
use Illuminate\Support\Facades\Route;

// Accounting (Phase 4). All routes are tenant
// scoped through the business; the policies gate
// on `accounting.manage`.
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    // Chart of accounts (F4.1).
    Route::get('/businesses/{business}/accounting/chart', [ChartOfAccountsController::class, 'index'])
        ->name('businesses.accounting.chart.index');
    Route::post('/businesses/{business}/accounting/chart/seed', [ChartOfAccountsController::class, 'seed'])
        ->name('businesses.accounting.chart.seed');
    Route::get('/businesses/{business}/accounting/chart/create', [ChartOfAccountsController::class, 'create'])
        ->name('businesses.accounting.chart.create');
    Route::post('/businesses/{business}/accounting/chart', [ChartOfAccountsController::class, 'store'])
        ->name('businesses.accounting.chart.store');
    Route::get('/businesses/{business}/accounting/chart/{account}/edit', [ChartOfAccountsController::class, 'edit'])
        ->name('businesses.accounting.chart.edit');
    Route::patch('/businesses/{business}/accounting/chart/{account}', [ChartOfAccountsController::class, 'update'])
        ->name('businesses.accounting.chart.update');
    Route::patch('/businesses/{business}/accounting/chart/{account}/active', [ChartOfAccountsController::class, 'setActive'])
        ->name('businesses.accounting.chart.active');
});
