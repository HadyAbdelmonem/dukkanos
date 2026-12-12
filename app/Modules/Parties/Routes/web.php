<?php

declare(strict_types=1);

use App\Modules\Business\Controllers\PartyStatementsController;
use App\Modules\Parties\Controllers\CustomersController;
use App\Modules\Parties\Controllers\SuppliersController;
use Illuminate\Support\Facades\Route;

// Parties (Phase 5). All routes are tenant
// scoped via the `tenant` middleware.
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    // Customers (F5.1).
    Route::get('/businesses/{business}/parties/customers', [CustomersController::class, 'index'])
        ->name('businesses.parties.customers.index');
    Route::get('/businesses/{business}/parties/customers/create', [CustomersController::class, 'create'])
        ->name('businesses.parties.customers.create');
    Route::post('/businesses/{business}/parties/customers', [CustomersController::class, 'store'])
        ->name('businesses.parties.customers.store');
    Route::get('/businesses/{business}/parties/customers/{customer}', [CustomersController::class, 'show'])
        ->whereNumber('customer')
        ->name('businesses.parties.customers.show');
    Route::get('/businesses/{business}/parties/customers/{customer}/edit', [CustomersController::class, 'edit'])
        ->name('businesses.parties.customers.edit');
    Route::put('/businesses/{business}/parties/customers/{customer}', [CustomersController::class, 'update'])
        ->name('businesses.parties.customers.update');
    Route::post('/businesses/{business}/parties/customers/bulk-update', [CustomersController::class, 'bulkUpdate'])
        ->name('businesses.parties.customers.bulk-update');
    Route::get('/businesses/{business}/parties/customers/{customer}/export', [CustomersController::class, 'export'])
        ->name('businesses.parties.customers.export');
    Route::post('/businesses/{business}/parties/customers/{customer}/anonymize', [CustomersController::class, 'anonymize'])
        ->name('businesses.parties.customers.anonymize');

    // Statements and aging (F5.9).
    Route::get('/businesses/{business}/parties/{partyType}/{party}/statement', [PartyStatementsController::class, 'show'])
        ->name('businesses.parties.statement.show');
    Route::get('/businesses/{business}/parties/{partyType}/{party}/statement/pdf', [PartyStatementsController::class, 'pdf'])
        ->name('businesses.parties.statement.pdf');
    Route::get('/businesses/{business}/parties/{partyType}/aging', [PartyStatementsController::class, 'aging'])
        ->name('businesses.parties.aging.index');

    // Suppliers (F5.2).
    Route::get('/businesses/{business}/parties/suppliers', [SuppliersController::class, 'index'])
        ->name('businesses.parties.suppliers.index');
    Route::get('/businesses/{business}/parties/suppliers/create', [SuppliersController::class, 'create'])
        ->name('businesses.parties.suppliers.create');
    Route::post('/businesses/{business}/parties/suppliers', [SuppliersController::class, 'store'])
        ->name('businesses.parties.suppliers.store');
    Route::get('/businesses/{business}/parties/suppliers/{supplier}', [SuppliersController::class, 'show'])
        ->whereNumber('supplier')
        ->name('businesses.parties.suppliers.show');
    Route::get('/businesses/{business}/parties/suppliers/{supplier}/edit', [SuppliersController::class, 'edit'])
        ->name('businesses.parties.suppliers.edit');
    Route::put('/businesses/{business}/parties/suppliers/{supplier}', [SuppliersController::class, 'update'])
        ->name('businesses.parties.suppliers.update');
});
