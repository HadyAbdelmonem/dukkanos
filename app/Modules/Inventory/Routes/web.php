<?php

use App\Modules\Inventory\Controllers\CableRollCutController;
use App\Modules\Inventory\Controllers\ItemCardController;
use App\Modules\Inventory\Controllers\OpeningStockController;
use App\Modules\Inventory\Controllers\StockAdjustmentsController;
use App\Modules\Inventory\Controllers\StockBalancesController;
use App\Modules\Inventory\Controllers\StockCostsController;
use App\Modules\Inventory\Controllers\StockCountsController;
use App\Modules\Inventory\Controllers\StockMovementsController;
use App\Modules\Inventory\Controllers\StockReconciliationController;
use App\Modules\Inventory\Controllers\StockReportsController;
use App\Modules\Inventory\Controllers\StockReservationsController;
use App\Modules\Inventory\Controllers\StockTransfersController;
use App\Modules\Inventory\Controllers\WarehousesController;
use Illuminate\Support\Facades\Route;

// Warehouse master data (F6.1).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/warehouses', [WarehousesController::class, 'index'])
        ->name('businesses.warehouses.index');
    Route::get('/businesses/{business}/warehouses/create', [WarehousesController::class, 'create'])
        ->name('businesses.warehouses.create');
    Route::post('/businesses/{business}/warehouses', [WarehousesController::class, 'store'])
        ->name('businesses.warehouses.store');
    Route::get('/businesses/{business}/warehouses/{warehouse}', [WarehousesController::class, 'show'])
        ->name('businesses.warehouses.show');
    Route::get('/businesses/{business}/warehouses/{warehouse}/edit', [WarehousesController::class, 'edit'])
        ->name('businesses.warehouses.edit');
    Route::put('/businesses/{business}/warehouses/{warehouse}', [WarehousesController::class, 'update'])
        ->name('businesses.warehouses.update');
    Route::post('/businesses/{business}/warehouses/{warehouse}/status', [WarehousesController::class, 'setStatus'])
        ->name('businesses.warehouses.status');
});

// Stock ledger & balances (F6.2).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/warehouses/{warehouse}/movements', [StockMovementsController::class, 'index'])
        ->name('businesses.warehouses.movements.index');
    Route::post('/businesses/{business}/stock-movements/{movement}/reverse', [StockMovementsController::class, 'reverse'])
        ->name('businesses.stock-movements.reverse');
    Route::get('/businesses/{business}/warehouses/{warehouse}/balances', [StockBalancesController::class, 'index'])
        ->name('businesses.warehouses.balances.index');
});

// Opening stock (F6.3).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/inventory/opening-stock/create', [OpeningStockController::class, 'create'])
        ->name('businesses.inventory.opening-stock.create');
    Route::post('/businesses/{business}/inventory/opening-stock', [OpeningStockController::class, 'store'])
        ->name('businesses.inventory.opening-stock.store');
});

// Stock adjustments (F6.4).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/inventory/adjustments', [StockAdjustmentsController::class, 'index'])
        ->name('businesses.inventory.adjustments.index');
    Route::get('/businesses/{business}/inventory/adjustments/create', [StockAdjustmentsController::class, 'create'])
        ->name('businesses.inventory.adjustments.create');
    Route::post('/businesses/{business}/inventory/adjustments', [StockAdjustmentsController::class, 'store'])
        ->name('businesses.inventory.adjustments.store');
    Route::post('/businesses/{business}/inventory/adjustments/{adjustment}/approve', [StockAdjustmentsController::class, 'approve'])
        ->name('businesses.inventory.adjustments.approve');
    Route::post('/businesses/{business}/inventory/adjustments/{adjustment}/reverse', [StockAdjustmentsController::class, 'reverse'])
        ->name('businesses.inventory.adjustments.reverse');
});

// Stock transfers (F6.5).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/inventory/transfers', [StockTransfersController::class, 'index'])
        ->name('businesses.inventory.transfers.index');
    Route::get('/businesses/{business}/inventory/transfers/create', [StockTransfersController::class, 'create'])
        ->name('businesses.inventory.transfers.create');
    Route::post('/businesses/{business}/inventory/transfers', [StockTransfersController::class, 'store'])
        ->name('businesses.inventory.transfers.store');
    Route::get('/businesses/{business}/inventory/transfers/{transfer}', [StockTransfersController::class, 'show'])
        ->whereNumber('transfer')
        ->name('businesses.inventory.transfers.show');
    Route::post('/businesses/{business}/inventory/transfers/{transfer}/approve', [StockTransfersController::class, 'approve'])
        ->name('businesses.inventory.transfers.approve');
    Route::post('/businesses/{business}/inventory/transfers/{transfer}/dispatch', [StockTransfersController::class, 'dispatch'])
        ->name('businesses.inventory.transfers.dispatch');
    Route::post('/businesses/{business}/inventory/transfers/{transfer}/receive', [StockTransfersController::class, 'receive'])
        ->name('businesses.inventory.transfers.receive');
    Route::post('/businesses/{business}/inventory/transfers/{transfer}/cancel', [StockTransfersController::class, 'cancel'])
        ->name('businesses.inventory.transfers.cancel');
    Route::post('/businesses/{business}/inventory/transfers/{transfer}/reverse', [StockTransfersController::class, 'reverse'])
        ->name('businesses.inventory.transfers.reverse');
});

// Stock counts (F6.6).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/inventory/counts', [StockCountsController::class, 'index'])
        ->name('businesses.inventory.counts.index');
    Route::get('/businesses/{business}/inventory/counts/create', [StockCountsController::class, 'create'])
        ->name('businesses.inventory.counts.create');
    Route::post('/businesses/{business}/inventory/counts', [StockCountsController::class, 'store'])
        ->name('businesses.inventory.counts.store');
    Route::get('/businesses/{business}/inventory/counts/{count}', [StockCountsController::class, 'show'])
        ->name('businesses.inventory.counts.show');
    Route::post('/businesses/{business}/inventory/counts/{count}/snapshot', [StockCountsController::class, 'snapshot'])
        ->name('businesses.inventory.counts.snapshot');
    Route::post('/businesses/{business}/inventory/counts/{count}/count', [StockCountsController::class, 'count'])
        ->name('businesses.inventory.counts.count');
    Route::post('/businesses/{business}/inventory/counts/{count}/review', [StockCountsController::class, 'review'])
        ->name('businesses.inventory.counts.review');
    Route::post('/businesses/{business}/inventory/counts/{count}/apply', [StockCountsController::class, 'apply'])
        ->name('businesses.inventory.counts.apply');
});

// Explicit cost adjustment (F6.7).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/inventory/costs/create', [StockCostsController::class, 'create'])
        ->name('businesses.inventory.costs.create');
    Route::post('/businesses/{business}/inventory/costs', [StockCostsController::class, 'store'])
        ->name('businesses.inventory.costs.store');
});

// Stock reservations (F6.8).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/inventory/reservations', [StockReservationsController::class, 'index'])
        ->name('businesses.inventory.reservations.index');
    Route::get('/businesses/{business}/inventory/reservations/create', [StockReservationsController::class, 'create'])
        ->name('businesses.inventory.reservations.create');
    Route::post('/businesses/{business}/inventory/reservations', [StockReservationsController::class, 'store'])
        ->name('businesses.inventory.reservations.store');
    Route::get('/businesses/{business}/inventory/reservations/{reservation}', [StockReservationsController::class, 'show'])
        ->name('businesses.inventory.reservations.show');
    Route::post('/businesses/{business}/inventory/reservations/{reservation}/release', [StockReservationsController::class, 'release'])
        ->name('businesses.inventory.reservations.release');
    Route::post('/businesses/{business}/inventory/reservations/{reservation}/consume', [StockReservationsController::class, 'consume'])
        ->name('businesses.inventory.reservations.consume');
    Route::post('/businesses/{business}/inventory/reservations/{reservation}/cancel', [StockReservationsController::class, 'cancel'])
        ->name('businesses.inventory.reservations.cancel');
});

// Stock reconciliation (F6.10).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/inventory/reconciliation', [StockReconciliationController::class, 'index'])
        ->name('businesses.inventory.reconciliation.index');
    Route::post('/businesses/{business}/inventory/reconciliation/rebuild', [StockReconciliationController::class, 'rebuild'])
        ->name('businesses.inventory.reconciliation.rebuild');
});

// Reports & item card (F6.11).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/inventory/item-card/{product}', [ItemCardController::class, 'show'])
        ->whereNumber('product')
        ->name('businesses.inventory.item-card.show');
    Route::get('/businesses/{business}/inventory/item-card/{product}/export', [ItemCardController::class, 'export'])
        ->name('businesses.inventory.item-card.export');
    Route::get('/businesses/{business}/inventory/reports', [StockReportsController::class, 'index'])
        ->name('businesses.inventory.reports.index');
    Route::get('/businesses/{business}/inventory/reports/on-hand/export', [StockReportsController::class, 'exportOnHand'])
        ->name('businesses.inventory.reports.on-hand-export');
});

// Cable-roll cut workflow (F6.12).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::post('/businesses/{business}/catalog/cable-rolls/{roll}/cut', [CableRollCutController::class, 'cut'])
        ->name('businesses.inventory.cable-rolls.cut');
    Route::post('/businesses/{business}/catalog/cable-rolls/{roll}/transfer', [CableRollCutController::class, 'transfer'])
        ->name('businesses.inventory.cable-rolls.transfer');
    Route::post('/businesses/{business}/catalog/cable-rolls/{roll}/damage', [CableRollCutController::class, 'damage'])
        ->name('businesses.inventory.cable-rolls.damage');
    Route::post('/businesses/{business}/catalog/cable-rolls/{roll}/scrap', [CableRollCutController::class, 'scrap'])
        ->name('businesses.inventory.cable-rolls.scrap');
    Route::post('/businesses/{business}/catalog/cable-rolls/{roll}/return', [CableRollCutController::class, 'returnCut'])
        ->name('businesses.inventory.cable-rolls.return');
});
