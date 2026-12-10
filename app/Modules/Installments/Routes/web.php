<?php

use App\Modules\Installments\Controllers\InstallmentPlanController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    // Installment plans (F15.1): list, create, show, assess/waive
    // late fees, early settle, restructure, cancel, contract print.
    // All require `installments.manage` (owner/manager/accountant).
    Route::get('/businesses/{business}/installments', [InstallmentPlanController::class, 'index'])
        ->name('businesses.installments.index');
    Route::get('/businesses/{business}/installments/create', [InstallmentPlanController::class, 'create'])
        ->name('businesses.installments.create');
    Route::get('/businesses/{business}/installments/invoice-search', [InstallmentPlanController::class, 'invoiceSearch'])
        ->name('businesses.installments.invoice-search');
    Route::post('/businesses/{business}/installments', [InstallmentPlanController::class, 'store'])
        ->name('businesses.installments.store');
    Route::get('/businesses/{business}/installments/{installment}', [InstallmentPlanController::class, 'show'])
        ->name('businesses.installments.show');
    Route::post('/businesses/{business}/installments/{installment}/rows/{row}/collect', [InstallmentPlanController::class, 'collect'])
        ->name('businesses.installments.rows.collect');
    Route::post('/businesses/{business}/installments/{installment}/rows/{row}/assess', [InstallmentPlanController::class, 'assess'])
        ->name('businesses.installments.rows.assess');
    Route::post('/businesses/{business}/installments/{installment}/rows/{row}/waive', [InstallmentPlanController::class, 'waive'])
        ->name('businesses.installments.rows.waive');
    Route::post('/businesses/{business}/installments/{installment}/settle', [InstallmentPlanController::class, 'settle'])
        ->name('businesses.installments.settle');
    Route::patch('/businesses/{business}/installments/{installment}/restructure', [InstallmentPlanController::class, 'restructure'])
        ->name('businesses.installments.restructure');
    Route::patch('/businesses/{business}/installments/{installment}/cancel', [InstallmentPlanController::class, 'cancel'])
        ->name('businesses.installments.cancel');
    Route::get('/businesses/{business}/installments/{installment}/contract', [InstallmentPlanController::class, 'contract'])
        ->name('businesses.installments.contract');
});
