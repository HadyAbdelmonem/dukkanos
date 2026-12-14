<?php

declare(strict_types=1);

use App\Modules\LandedCost\Controllers\LandedCostDocumentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    // The list filter's live supplier search, before the document
    // routes so `supplier-lookup` is never read as an id.
    Route::get('/businesses/{business}/landed-cost/supplier-lookup', [LandedCostDocumentController::class, 'supplierLookup'])
        ->name('businesses.landed-cost.supplier-lookup');

    Route::get('/businesses/{business}/landed-cost', [LandedCostDocumentController::class, 'index'])
        ->name('businesses.landed-cost.index');
    Route::get('/businesses/{business}/landed-cost/create', [LandedCostDocumentController::class, 'create'])
        ->name('businesses.landed-cost.create');
    Route::post('/businesses/{business}/landed-cost', [LandedCostDocumentController::class, 'store'])
        ->name('businesses.landed-cost.store');
    Route::get('/businesses/{business}/landed-cost/{document}', [LandedCostDocumentController::class, 'show'])
        ->name('businesses.landed-cost.show');
    Route::post('/businesses/{business}/landed-cost/{document}/post', [LandedCostDocumentController::class, 'post'])
        ->name('businesses.landed-cost.post');
    Route::patch('/businesses/{business}/landed-cost/{document}/cancel', [LandedCostDocumentController::class, 'cancel'])
        ->name('businesses.landed-cost.cancel');
});
