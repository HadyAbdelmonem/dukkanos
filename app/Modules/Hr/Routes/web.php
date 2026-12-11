<?php

declare(strict_types=1);

use App\Modules\Hr\Controllers\EmployeesController;
use Illuminate\Support\Facades\Route;

// Employees (HR, Dec 2026). Tenant scoped like every other business
// route; access is the `parties.manage` permission (see the controller).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/hr/employees', [EmployeesController::class, 'index'])
        ->name('businesses.hr.employees.index');
    Route::get('/businesses/{business}/hr/employees/create', [EmployeesController::class, 'create'])
        ->name('businesses.hr.employees.create');
    Route::post('/businesses/{business}/hr/employees', [EmployeesController::class, 'store'])
        ->name('businesses.hr.employees.store');
    Route::get('/businesses/{business}/hr/employees/{employee}', [EmployeesController::class, 'show'])
        ->whereNumber('employee')
        ->name('businesses.hr.employees.show');
    Route::get('/businesses/{business}/hr/employees/{employee}/edit', [EmployeesController::class, 'edit'])
        ->whereNumber('employee')
        ->name('businesses.hr.employees.edit');
    Route::put('/businesses/{business}/hr/employees/{employee}', [EmployeesController::class, 'update'])
        ->whereNumber('employee')
        ->name('businesses.hr.employees.update');
    Route::post('/businesses/{business}/hr/employees/{employee}/transactions', [EmployeesController::class, 'storeTransaction'])
        ->whereNumber('employee')
        ->name('businesses.hr.employees.transactions.store');
    Route::delete('/businesses/{business}/hr/employees/{employee}/transactions/{transaction}', [EmployeesController::class, 'destroyTransaction'])
        ->whereNumber('employee')
        ->whereNumber('transaction')
        ->name('businesses.hr.employees.transactions.destroy');
});
