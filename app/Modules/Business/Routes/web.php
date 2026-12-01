<?php

declare(strict_types=1);

use App\Modules\Business\Controllers\AttachmentController;
use App\Modules\Business\Controllers\AuditLogController;
use App\Modules\Business\Controllers\BranchController;
use App\Modules\Business\Controllers\BranchSettingController;
use App\Modules\Business\Controllers\BusinessController;
use App\Modules\Business\Controllers\BusinessMemberController;
use App\Modules\Business\Controllers\BusinessSettingsController;
use App\Modules\Business\Controllers\InviteController;
use App\Modules\Business\Controllers\RoleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Business routes (F2.3, members & roles in F2.4)
|--------------------------------------------------------------------------
|
| Required from routes/web.php. All routes are behind `auth` and the
| `two-factor` middleware (same as profile/sessions): a user must be
| logged in and 2FA-satisfied to manage businesses. Records are
| resolved scoped to the acting user's businesses, so a foreign id
| 404s instead of leaking existence (plan §0.4, §0.7).
|
*/

Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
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

    Route::get('/businesses/{business}/members', [BusinessMemberController::class, 'index'])
        ->name('businesses.members.index');
    Route::post('/businesses/{business}/members', [BusinessMemberController::class, 'store'])
        ->name('businesses.members.store');
    Route::post('/businesses/{business}/members/{member}/suspend', [BusinessMemberController::class, 'suspend'])
        ->name('businesses.members.suspend');
    Route::post('/businesses/{business}/members/{member}/reactivate', [BusinessMemberController::class, 'reactivate'])
        ->name('businesses.members.reactivate');
    Route::delete('/businesses/{business}/members/{member}', [BusinessMemberController::class, 'remove'])
        ->name('businesses.members.remove');

    Route::get('/businesses/{business}/roles', [RoleController::class, 'index'])
        ->name('businesses.roles.index');
    Route::post('/businesses/{business}/roles', [RoleController::class, 'store'])
        ->name('businesses.roles.store');
    Route::get('/businesses/{business}/roles/{role}/edit', [RoleController::class, 'edit'])
        ->name('businesses.roles.edit');
    Route::patch('/businesses/{business}/roles/{role}', [RoleController::class, 'update'])
        ->name('businesses.roles.update');
    Route::delete('/businesses/{business}/roles/{role}', [RoleController::class, 'destroy'])
        ->name('businesses.roles.destroy');

    Route::get('/businesses/{business}/audit', [AuditLogController::class, 'index'])
        ->name('businesses.audit.index');
    Route::get('/businesses/{business}/audit/{auditLog}', [AuditLogController::class, 'show'])
        ->name('businesses.audit.show');

    Route::get('/businesses/{business}/attachments', [AttachmentController::class, 'index'])
        ->name('businesses.attachments.index');
    Route::post('/businesses/{business}/attachments', [AttachmentController::class, 'store'])
        ->name('businesses.attachments.store');
    Route::delete('/businesses/{business}/attachments/{attachment}', [AttachmentController::class, 'destroy'])
        ->name('businesses.attachments.destroy');
    Route::get('/businesses/{business}/attachments/{attachment}/download', [AttachmentController::class, 'download'])
        ->middleware('signed')
        ->name('businesses.attachments.download');

    Route::get('/invites', [InviteController::class, 'index'])
        ->name('invites.index');
    Route::post('/invites/{member}/accept', [InviteController::class, 'accept'])
        ->name('invites.accept');
    Route::post('/invites/{member}/decline', [InviteController::class, 'decline'])
        ->name('invites.decline');
});
