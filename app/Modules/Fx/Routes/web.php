<?php

declare(strict_types=1);

use App\Modules\Fx\Controllers\ExchangeRateController;
use App\Modules\Fx\Controllers\FxRevaluationController;
use Illuminate\Support\Facades\Route;

// Currencies & exchange rates (F14.1): the manual rate
// history per foreign currency, with the rate in force
// resolved per document date. All `fx.manage`
// (owner/manager/accountant — the F14.1 permission, same
// templates as `tax.manage`).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/exchange-rates', [ExchangeRateController::class, 'index'])
        ->name('businesses.exchange-rates.index');
    Route::post('/businesses/{business}/exchange-rates', [ExchangeRateController::class, 'store'])
        ->name('businesses.exchange-rates.store');
    Route::patch('/businesses/{business}/exchange-rates/{rate}/deactivate', [ExchangeRateController::class, 'deactivate'])
        ->name('businesses.exchange-rates.deactivate');

    // FX revaluations (F14.3): the period-end unrealized
    // revaluation of open foreign balances, and its reversal
    // the next period. All `fx.manage`.
    Route::get('/businesses/{business}/fx-revaluations', [FxRevaluationController::class, 'index'])
        ->name('businesses.fx-revaluations.index');
    Route::post('/businesses/{business}/fx-revaluations', [FxRevaluationController::class, 'store'])
        ->name('businesses.fx-revaluations.store');
    Route::patch('/businesses/{business}/fx-revaluations/{revaluation}/reverse', [FxRevaluationController::class, 'reverse'])
        ->name('businesses.fx-revaluations.reverse');
});
