<?php

declare(strict_types=1);

use App\Modules\Accounting\Controllers\AccountingPeriodsController;
use App\Modules\Accounting\Controllers\AccountMappingsController;
use App\Modules\Accounting\Controllers\ChartOfAccountsController;
use App\Modules\Accounting\Controllers\FixedAssetsController;
use App\Modules\Accounting\Controllers\JournalEntriesController;
use App\Modules\Accounting\Controllers\ManualJournalsController;
use App\Modules\Accounting\Controllers\OpeningBalancesController;
use App\Modules\Accounting\Controllers\PostingMatrixController;
use App\Modules\Accounting\Controllers\ReconciliationController;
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
        ->whereNumber('period')
        ->name('businesses.accounting.periods.close');
    Route::patch('/businesses/{business}/accounting/periods/{period}/reopen', [AccountingPeriodsController::class, 'reopen'])
        ->whereNumber('period')
        ->name('businesses.accounting.periods.reopen');
    Route::post('/businesses/{business}/accounting/periods/{period}/year-end-close', [AccountingPeriodsController::class, 'yearEndClose'])
        ->whereNumber('period')
        ->name('businesses.accounting.periods.year-end-close');

    // Reconciliation center (F11.3): read-only tie-out of
    // every sub-ledger against its GL control account.
    Route::get('/businesses/{business}/accounting/reconciliation', [ReconciliationController::class, 'index'])
        ->name('businesses.accounting.reconciliation.index');

    // Fixed assets & depreciation (F11.5).
    Route::get('/businesses/{business}/accounting/fixed-assets', [FixedAssetsController::class, 'index'])
        ->name('businesses.accounting.fixed-assets.index');
    Route::get('/businesses/{business}/accounting/fixed-assets/create', [FixedAssetsController::class, 'create'])
        ->name('businesses.accounting.fixed-assets.create');
    Route::post('/businesses/{business}/accounting/fixed-assets', [FixedAssetsController::class, 'store'])
        ->name('businesses.accounting.fixed-assets.store');
    Route::get('/businesses/{business}/accounting/fixed-assets/{asset}', [FixedAssetsController::class, 'show'])
        ->name('businesses.accounting.fixed-assets.show');
    Route::post('/businesses/{business}/accounting/fixed-assets/run-depreciation', [FixedAssetsController::class, 'runDepreciation'])
        ->name('businesses.accounting.fixed-assets.run-depreciation');
    Route::post('/businesses/{business}/accounting/fixed-assets/{asset}/dispose', [FixedAssetsController::class, 'dispose'])
        ->name('businesses.accounting.fixed-assets.dispose');

    // Manual journals & reversal (F4.5).
    Route::get('/businesses/{business}/accounting/journals', [JournalEntriesController::class, 'index'])
        ->name('businesses.accounting.journals.index');
    Route::get('/businesses/{business}/accounting/journals/create', [ManualJournalsController::class, 'create'])
        ->name('businesses.accounting.journals.create');
    Route::post('/businesses/{business}/accounting/journals', [ManualJournalsController::class, 'store'])
        ->name('businesses.accounting.journals.store');
    Route::get('/businesses/{business}/accounting/journals/{entry}', [JournalEntriesController::class, 'show'])
        ->whereNumber('entry')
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

    // Opening balances CSV import wizard (F12.8).
    Route::get('/businesses/{business}/accounting/opening-balances/import/template', [OpeningBalancesController::class, 'template'])
        ->name('businesses.accounting.opening-balances.import.template');
    Route::get('/businesses/{business}/accounting/opening-balances/import', [OpeningBalancesController::class, 'import'])
        ->name('businesses.accounting.opening-balances.import');
    Route::post('/businesses/{business}/accounting/opening-balances/import/preview', [OpeningBalancesController::class, 'preview'])
        ->name('businesses.accounting.opening-balances.import.preview');
    Route::post('/businesses/{business}/accounting/opening-balances/import/confirm', [OpeningBalancesController::class, 'confirm'])
        ->name('businesses.accounting.opening-balances.import.confirm');
});
