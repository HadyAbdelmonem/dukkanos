<?php

use App\Modules\Projects\Controllers\ProjectController;
use Illuminate\Support\Facades\Route;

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
    ->name('businesses.projects.show');
Route::post('/businesses/{business}/projects/{project}/boq-lines', [ProjectController::class, 'addLine'])
    ->name('businesses.projects.boq-lines.store');
Route::post('/businesses/{business}/projects/{project}/from-boq', [ProjectController::class, 'fromBoq'])
    ->name('businesses.projects.from-boq');
Route::patch('/businesses/{business}/projects/{project}/close', [ProjectController::class, 'close'])
    ->name('businesses.projects.close');
Route::patch('/businesses/{business}/projects/{project}/cancel', [ProjectController::class, 'cancel'])
    ->name('businesses.projects.cancel');
