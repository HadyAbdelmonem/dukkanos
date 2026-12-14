<?php

use App\Modules\Consignment\Controllers\ConsignmentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    // Consignment (F15.3): receipts (create, receive) and unsold
    // returns (create, post). All require `consignment.manage`
    // (owner/manager/accountant). Settlement is the normal
    // supplier payment flow — the payable is a posted purchase
    // invoice (D3/D6).
    // The list filter's live supplier search, before the document
    // routes so `supplier-lookup` is never read as an id.
    Route::get('/businesses/{business}/consignment/supplier-lookup', [ConsignmentController::class, 'supplierLookup'])
        ->name('businesses.consignment.supplier-lookup');

    Route::get('/businesses/{business}/consignment', [ConsignmentController::class, 'index'])
        ->name('businesses.consignment.index');
    Route::get('/businesses/{business}/consignment/product-lookup', [ConsignmentController::class, 'productLookup'])
        ->name('businesses.consignment.product-lookup');
    Route::get('/businesses/{business}/consignment/receipts/create', [ConsignmentController::class, 'createReceipt'])
        ->name('businesses.consignment.receipts.create');
    Route::post('/businesses/{business}/consignment/receipts', [ConsignmentController::class, 'storeReceipt'])
        ->name('businesses.consignment.receipts.store');
    Route::get('/businesses/{business}/consignment/receipts/{receipt}', [ConsignmentController::class, 'showReceipt'])
        ->name('businesses.consignment.receipts.show');
    Route::get('/businesses/{business}/consignment/receipts/{receipt}/print', [ConsignmentController::class, 'printReceipt'])
        ->name('businesses.consignment.receipts.print');
    Route::post('/businesses/{business}/consignment/receipts/{receipt}/receive', [ConsignmentController::class, 'receiveReceipt'])
        ->name('businesses.consignment.receipts.receive');
    Route::get('/businesses/{business}/consignment/returns/create', [ConsignmentController::class, 'createReturn'])
        ->name('businesses.consignment.returns.create');
    Route::post('/businesses/{business}/consignment/returns', [ConsignmentController::class, 'storeReturn'])
        ->name('businesses.consignment.returns.store');
    Route::get('/businesses/{business}/consignment/returns/{return}', [ConsignmentController::class, 'showReturn'])
        ->name('businesses.consignment.returns.show');
    Route::get('/businesses/{business}/consignment/returns/{return}/print', [ConsignmentController::class, 'printReturn'])
        ->name('businesses.consignment.returns.print');
    Route::post('/businesses/{business}/consignment/returns/{return}/post', [ConsignmentController::class, 'postReturn'])
        ->name('businesses.consignment.returns.post');
});
