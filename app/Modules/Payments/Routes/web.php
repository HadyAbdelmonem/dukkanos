<?php

declare(strict_types=1);

use App\Modules\Payments\Controllers\InternalTransfersController;
use App\Modules\Payments\Controllers\PaymentMethodsController;
use App\Modules\Payments\Controllers\PaymentsController;
use Illuminate\Support\Facades\Route;

// Payment methods (F5.5). All routes are tenant
// scoped via the `tenant` middleware.
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/payment-methods', [PaymentMethodsController::class, 'index'])
        ->name('businesses.payment-methods.index');
    Route::get('/businesses/{business}/payment-methods/create', [PaymentMethodsController::class, 'create'])
        ->name('businesses.payment-methods.create');
    Route::post('/businesses/{business}/payment-methods', [PaymentMethodsController::class, 'store'])
        ->name('businesses.payment-methods.store');
    Route::get('/businesses/{business}/payment-methods/{method}/edit', [PaymentMethodsController::class, 'edit'])
        ->name('businesses.payment-methods.edit');
    Route::put('/businesses/{business}/payment-methods/{method}', [PaymentMethodsController::class, 'update'])
        ->name('businesses.payment-methods.update');
    Route::post('/businesses/{business}/payment-methods/{method}/active', [PaymentMethodsController::class, 'setActive'])
        ->name('businesses.payment-methods.active');

    // Payments (F5.6). All routes are tenant
    // scoped via the `tenant` middleware.
    Route::get('/businesses/{business}/payments', [PaymentsController::class, 'index'])
        ->name('businesses.payments.index');
    Route::get('/businesses/{business}/payments/create', [PaymentsController::class, 'create'])
        ->name('businesses.payments.create');
    Route::post('/businesses/{business}/payments', [PaymentsController::class, 'store'])
        ->name('businesses.payments.store');
    Route::get('/businesses/{business}/payments/{payment}/receipt', [PaymentsController::class, 'receipt'])
        ->name('businesses.payments.receipt');

    Route::get('/businesses/{business}/payments/{payment}', [PaymentsController::class, 'show'])
        ->whereNumber('payment')
        ->name('businesses.payments.show');
    Route::post('/businesses/{business}/payments/{payment}/reverse', [PaymentsController::class, 'reverse'])
        ->name('businesses.payments.reverse');
    Route::post('/businesses/{business}/payments/{payment}/allocate', [PaymentsController::class, 'allocate'])
        ->name('businesses.payments.allocate');
    Route::post('/businesses/{business}/payments/{payment}/attachments', [PaymentsController::class, 'attach'])
        ->name('businesses.payments.attachments.store');
    Route::delete('/businesses/{business}/payments/{payment}/attachments/{attachment}', [PaymentsController::class, 'destroyAttachment'])
        ->name('businesses.payments.attachments.destroy');

    // Internal transfers (F5.8). All routes are tenant
    // scoped via the `tenant` middleware.
    Route::get('/businesses/{business}/internal-transfers', [InternalTransfersController::class, 'index'])
        ->name('businesses.internal-transfers.index');
    Route::get('/businesses/{business}/internal-transfers/create', [InternalTransfersController::class, 'create'])
        ->name('businesses.internal-transfers.create');
    Route::post('/businesses/{business}/internal-transfers', [InternalTransfersController::class, 'store'])
        ->name('businesses.internal-transfers.store');
    Route::get('/businesses/{business}/internal-transfers/{transfer}', [InternalTransfersController::class, 'show'])
        ->whereNumber('transfer')
        ->name('businesses.internal-transfers.show');
    Route::post('/businesses/{business}/internal-transfers/{transfer}/approve', [InternalTransfersController::class, 'approve'])
        ->name('businesses.internal-transfers.approve');
    Route::post('/businesses/{business}/internal-transfers/{transfer}/dispatch', [InternalTransfersController::class, 'dispatch'])
        ->name('businesses.internal-transfers.dispatch');
    Route::post('/businesses/{business}/internal-transfers/{transfer}/confirm-receipt', [InternalTransfersController::class, 'confirmReceipt'])
        ->name('businesses.internal-transfers.confirm-receipt');
    Route::post('/businesses/{business}/internal-transfers/{transfer}/reverse', [InternalTransfersController::class, 'reverse'])
        ->name('businesses.internal-transfers.reverse');
    Route::post('/businesses/{business}/internal-transfers/{transfer}/attachments', [InternalTransfersController::class, 'attach'])
        ->name('businesses.internal-transfers.attachments.store');
    Route::delete('/businesses/{business}/internal-transfers/{transfer}/attachments/{attachment}', [InternalTransfersController::class, 'destroyAttachment'])
        ->name('businesses.internal-transfers.attachments.destroy');
});
