<?php

declare(strict_types=1);

use App\Modules\Hr\Controllers\AttendanceController;
use App\Modules\Hr\Controllers\EmployeesController;
use App\Modules\Hr\Controllers\LeavesController;
use App\Modules\Hr\Controllers\PayrollController;
use Illuminate\Support\Facades\Route;

// Employees, payroll and leave (HR, Dec 2026). Tenant scoped like every
// other business route; access is hr.view / hr.manage / hr.payroll
// (see the controllers).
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
    Route::get('/businesses/{business}/hr/employees/{employee}/statement.pdf', [EmployeesController::class, 'statementPdf'])
        ->whereNumber('employee')
        ->name('businesses.hr.employees.statement.pdf');
    Route::post('/businesses/{business}/hr/employees/{employee}/transactions', [EmployeesController::class, 'storeTransaction'])
        ->whereNumber('employee')
        ->name('businesses.hr.employees.transactions.store');
    Route::delete('/businesses/{business}/hr/employees/{employee}/transactions/{transaction}', [EmployeesController::class, 'destroyTransaction'])
        ->whereNumber('employee')
        ->whereNumber('transaction')
        ->name('businesses.hr.employees.transactions.destroy');

    // Payroll runs: one month for the whole shop.
    Route::get('/businesses/{business}/hr/payroll', [PayrollController::class, 'index'])
        ->name('businesses.hr.payroll.index');
    Route::post('/businesses/{business}/hr/payroll', [PayrollController::class, 'store'])
        ->name('businesses.hr.payroll.store');
    Route::get('/businesses/{business}/hr/payroll/{run}', [PayrollController::class, 'show'])
        ->whereNumber('run')
        ->name('businesses.hr.payroll.show');
    Route::patch('/businesses/{business}/hr/payroll/{run}/payslips/{payslip}', [PayrollController::class, 'updatePayslip'])
        ->whereNumber('run')
        ->whereNumber('payslip')
        ->name('businesses.hr.payroll.payslips.update');
    Route::post('/businesses/{business}/hr/payroll/{run}/close', [PayrollController::class, 'close'])
        ->whereNumber('run')
        ->name('businesses.hr.payroll.close');
    Route::post('/businesses/{business}/hr/payroll/{run}/refresh', [PayrollController::class, 'refresh'])
        ->whereNumber('run')
        ->name('businesses.hr.payroll.refresh');
    Route::delete('/businesses/{business}/hr/payroll/{run}', [PayrollController::class, 'destroy'])
        ->whereNumber('run')
        ->name('businesses.hr.payroll.destroy');
    Route::get('/businesses/{business}/hr/payroll/{run}/pdf', [PayrollController::class, 'pdf'])
        ->whereNumber('run')
        ->name('businesses.hr.payroll.pdf');
    Route::get('/businesses/{business}/hr/payslips/{payslip}/pdf', [PayrollController::class, 'payslipPdf'])
        ->whereNumber('payslip')
        ->name('businesses.hr.payslips.pdf');

    // Attendance: one day at a time, marked by the owner.
    Route::get('/businesses/{business}/hr/attendance', [AttendanceController::class, 'index'])
        ->name('businesses.hr.attendance.index');
    Route::post('/businesses/{business}/hr/attendance', [AttendanceController::class, 'save'])
        ->name('businesses.hr.attendance.save');

    // Leave requests and balances.
    Route::get('/businesses/{business}/hr/leaves', [LeavesController::class, 'index'])
        ->name('businesses.hr.leaves.index');
    Route::post('/businesses/{business}/hr/leaves', [LeavesController::class, 'store'])
        ->name('businesses.hr.leaves.store');
    Route::post('/businesses/{business}/hr/leaves/{leave}/{decision}', [LeavesController::class, 'decide'])
        ->whereNumber('leave')
        ->name('businesses.hr.leaves.decide');
    Route::delete('/businesses/{business}/hr/leaves/{leave}', [LeavesController::class, 'destroy'])
        ->whereNumber('leave')
        ->name('businesses.hr.leaves.destroy');
});
