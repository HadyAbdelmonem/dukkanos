<?php

declare(strict_types=1);

use App\Modules\Business\Controllers\BranchController;
use App\Modules\Business\Controllers\BranchSettingController;
use App\Modules\Business\Controllers\BusinessController;
use App\Modules\Business\Controllers\BusinessSettingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Business routes (F2.3)
|--------------------------------------------------------------------------
|
| Required from routes/web.php. All routes are behind `auth` and the
| `two-factor` middleware (same as profile/sessions): a user must be
| logged in and 2FA-satisfied to manage businesses. Records are
| resolved scoped to the acting user's businesses, so a foreign id
| 404s instead of leaking existence (plan §0.4, §0.7).
|
*/

Route::middleware(['auth', 'two-factor'])->group(function (): void {
    Route::get('/businesses', [BusinessController::class, 'index'])
        ->name('businesses.index');
    Route::get('/businesses/create', [BusinessController::class, 'create'])
        ->name('businesses.create');
    Route::post('/businesses', [BusinessController::class, 'store'])
        ->name('businesses.store');
    Route::get('/businesses/{business}', [BusinessController::class, 'show'])
        ->name('businesses.show');
    Route::get('/businesses/{business}/edit', [BusinessController::class, 'edit'])
        ->name('businesses.edit');
    Route::patch('/businesses/{business}', [BusinessController::class, 'update'])
        ->name('businesses.update');
    Route::post('/businesses/{business}/archive', [BusinessController::class, 'archive'])
        ->name('businesses.archive');

    Route::get('/businesses/{business}/settings/edit', [BusinessSettingsController::class, 'edit'])
        ->name('businesses.settings.edit');
    Route::patch('/businesses/{business}/settings', [BusinessSettingsController::class, 'update'])
        ->name('businesses.settings.update');

    Route::get('/businesses/{business}/branches/create', [BranchController::class, 'create'])
        ->name('businesses.branches.create');
    Route::post('/businesses/{business}/branches', [BranchController::class, 'store'])
        ->name('businesses.branches.store');
    Route::get('/businesses/{business}/branches/{branch}', [BranchController::class, 'show'])
        ->name('businesses.branches.show');
    Route::get('/businesses/{business}/branches/{branch}/edit', [BranchController::class, 'edit'])
        ->name('businesses.branches.edit');
    Route::patch('/businesses/{business}/branches/{branch}', [BranchController::class, 'update'])
        ->name('businesses.branches.update');
    Route::post('/businesses/{business}/branches/{branch}/archive', [BranchController::class, 'archive'])
        ->name('businesses.branches.archive');

    Route::post('/businesses/{business}/branches/{branch}/settings', [BranchSettingController::class, 'store'])
        ->name('businesses.branches.settings.store');
});
