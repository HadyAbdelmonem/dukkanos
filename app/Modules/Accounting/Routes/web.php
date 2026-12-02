<?php

declare(strict_types=1);

use App\Modules\Accounting\Controllers\AccountingPeriodsController;
use App\Modules\Accounting\Controllers\AccountMappingsController;
use App\Modules\Accounting\Controllers\ChartOfAccountsController;
use App\Modules\Accounting\Controllers\JournalEntriesController;
use App\Modules\Accounting\Controllers\ManualJournalsController;
use App\Modules\Accounting\Controllers\OpeningBalancesController;
use App\Modules\Accounting\Controllers\PostingMatrixController;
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

    // Account mappings (F4.2).
    Route::get('/businesses/{business}/accounting/mappings', [AccountMappingsController::class, 'index'])
        ->name('businesses.accounting.mappings.index');
    Route::post('/businesses/{business}/accounting/mappings/seed', [AccountMappingsController::class, 'seed'])
        ->name('businesses.accounting.mappings.seed');
    Route::patch('/businesses/{business}/accounting/mappings/{role}', [AccountMappingsController::class, 'update'])
        ->name('businesses.accounting.mappings.update');

    // Accounting periods (F4.3).
    Route::get('/businesses/{business}/accounting/periods', [AccountingPeriodsController::class, 'index'])
        ->name('businesses.accounting.periods.index');
    Route::post('/businesses/{business}/accounting/periods/generate', [AccountingPeriodsController::class, 'generate'])
        ->name('businesses.accounting.periods.generate');
    Route::patch('/businesses/{business}/accounting/periods/{period}/close', [AccountingPeriodsController::class, 'close'])
        ->name('businesses.accounting.periods.close');
    Route::patch('/businesses/{business}/accounting/periods/{period}/reopen', [AccountingPeriodsController::class, 'reopen'])
        ->name('businesses.accounting.periods.reopen');

    // Manual journals & reversal (F4.5).
    Route::get('/businesses/{business}/accounting/journals', [JournalEntriesController::class, 'index'])
        ->name('businesses.accounting.journals.index');
    Route::get('/businesses/{business}/accounting/journals/create', [ManualJournalsController::class, 'create'])
        ->name('businesses.accounting.journals.create');
    Route::post('/businesses/{business}/accounting/journals', [ManualJournalsController::class, 'store'])
        ->name('businesses.accounting.journals.store');
    Route::get('/businesses/{business}/accounting/journals/{entry}', [JournalEntriesController::class, 'show'])
        ->name('businesses.accounting.journals.show');
    Route::post('/businesses/{business}/accounting/journals/{entry}/reverse', [JournalEntriesController::class, 'reverse'])
        ->name('businesses.accounting.journals.reverse');

    // Posting matrix (F4.8).
    Route::get('/businesses/{business}/accounting/posting-matrix', [PostingMatrixController::class, 'index'])
        ->name('businesses.accounting.posting-matrix.index');

    // Opening balances wizard (F4.6).
    Route::get('/businesses/{business}/accounting/opening-balances', [OpeningBalancesController::class, 'create'])
        ->name('businesses.accounting.opening-balances.create');
    Route::post('/businesses/{business}/accounting/opening-balances', [OpeningBalancesController::class, 'store'])
        ->name('businesses.accounting.opening-balances.store');
});
