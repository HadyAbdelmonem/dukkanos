<?php

use App\Modules\Projects\Controllers\ProjectController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    // Projects + BOQ (F15.2): list, create, show (BOQ + fulfillment
    // + statement), add BOQ lines, convert the BOQ to a quotation,
    // close, cancel. All require `projects.manage`
    // (owner/manager/accountant).
    Route::get('/businesses/{business}/projects', [ProjectController::class, 'index'])
        ->name('businesses.projects.index');
    Route::get('/businesses/{business}/projects/create', [ProjectController::class, 'create'])
        ->name('businesses.projects.create');
    Route::post('/businesses/{business}/projects', [ProjectController::class, 'store'])
        ->name('businesses.projects.store');
    Route::get('/businesses/{business}/projects/{project}', [ProjectController::class, 'show'])
        ->whereNumber('project')
        ->name('businesses.projects.show');
    Route::post('/businesses/{business}/projects/{project}/boq-lines', [ProjectController::class, 'addLine'])
        ->name('businesses.projects.boq-lines.store');
    Route::post('/businesses/{business}/projects/{project}/from-boq', [ProjectController::class, 'fromBoq'])
        ->name('businesses.projects.from-boq');
    Route::patch('/businesses/{business}/projects/{project}/close', [ProjectController::class, 'close'])
        ->name('businesses.projects.close');
    Route::patch('/businesses/{business}/projects/{project}/cancel', [ProjectController::class, 'cancel'])
        ->name('businesses.projects.cancel');
    Route::patch('/businesses/{business}/projects/{project}', [ProjectController::class, 'update'])
        ->name('businesses.projects.update');
    Route::patch('/businesses/{business}/projects/{project}/hold', [ProjectController::class, 'hold'])
        ->name('businesses.projects.hold');
    Route::patch('/businesses/{business}/projects/{project}/resume', [ProjectController::class, 'resume'])
        ->name('businesses.projects.resume');
    Route::patch('/businesses/{business}/projects/{project}/boq-lines/{line}', [ProjectController::class, 'updateLine'])
        ->name('businesses.projects.boq-lines.update');
    Route::delete('/businesses/{business}/projects/{project}/boq-lines/{line}', [ProjectController::class, 'deleteLine'])
        ->name('businesses.projects.boq-lines.destroy');
});
