<?php

declare(strict_types=1);

use App\Modules\Business\Controllers\ApprovalRuleController;
use App\Modules\Business\Controllers\AttachmentController;
use App\Modules\Business\Controllers\AuditLogController;
use App\Modules\Business\Controllers\BranchController;
use App\Modules\Business\Controllers\BranchSettingController;
use App\Modules\Business\Controllers\BusinessController;
use App\Modules\Business\Controllers\BusinessMemberController;
use App\Modules\Business\Controllers\BusinessSettingsController;
use App\Modules\Business\Controllers\CashAccountController;
use App\Modules\Business\Controllers\CashAccountMovementsController;
use App\Modules\Business\Controllers\CashReconciliationsController;
use App\Modules\Business\Controllers\InviteController;
use App\Modules\Business\Controllers\LinkedRecordsController;
use App\Modules\Business\Controllers\RoleController;
use App\Modules\Business\Controllers\SetupWizardController;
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

    Route::get('/businesses/{business}/cash-accounts', [CashAccountController::class, 'index'])
        ->name('businesses.cash-accounts.index');
    Route::get('/businesses/{business}/cash-accounts/create', [CashAccountController::class, 'create'])
        ->name('businesses.cash-accounts.create');
    Route::post('/businesses/{business}/cash-accounts', [CashAccountController::class, 'store'])
        ->name('businesses.cash-accounts.store');
    Route::get('/businesses/{business}/cash-accounts/{account}', [CashAccountController::class, 'show'])
        ->name('businesses.cash-accounts.show');
    Route::get('/businesses/{business}/cash-accounts/{account}/edit', [CashAccountController::class, 'edit'])
        ->name('businesses.cash-accounts.edit');
    Route::put('/businesses/{business}/cash-accounts/{account}', [CashAccountController::class, 'update'])
        ->name('businesses.cash-accounts.update');
    Route::post('/businesses/{business}/cash-accounts/{account}/status', [CashAccountController::class, 'setStatus'])
        ->name('businesses.cash-accounts.status');
    Route::get('/businesses/{business}/cash-accounts/{account}/movements', [CashAccountMovementsController::class, 'index'])
        ->name('businesses.cash-accounts.movements');
    Route::get('/businesses/{business}/cash-accounts/{account}/reconciliations', [CashReconciliationsController::class, 'index'])
        ->name('businesses.cash-accounts.reconciliations.index');
    Route::get('/businesses/{business}/cash-accounts/{account}/reconciliations/create', [CashReconciliationsController::class, 'create'])
        ->name('businesses.cash-accounts.reconciliations.create');
    Route::post('/businesses/{business}/cash-accounts/{account}/reconciliations', [CashReconciliationsController::class, 'store'])
        ->name('businesses.cash-accounts.reconciliations.store');
    Route::get('/businesses/{business}/cash-accounts/{account}/reconciliations/{reconciliation}', [CashReconciliationsController::class, 'show'])
        ->name('businesses.cash-accounts.reconciliations.show');
    Route::post('/businesses/{business}/cash-accounts/{account}/reconciliations/{reconciliation}/approve', [CashReconciliationsController::class, 'approve'])
        ->name('businesses.cash-accounts.reconciliations.approve');
    Route::post('/businesses/{business}/cash-accounts/{account}/reconciliations/{reconciliation}/match', [CashReconciliationsController::class, 'match'])
        ->name('businesses.cash-accounts.reconciliations.match');
    Route::get('/businesses/{business}/linked-records/{type}/{id}', [LinkedRecordsController::class, 'show'])
        ->name('businesses.linked-records.show');
    Route::get('/businesses/{business}/approval-rules', [ApprovalRuleController::class, 'index'])
        ->name('businesses.approval-rules.index');
    Route::patch('/businesses/{business}/approval-rules', [ApprovalRuleController::class, 'update'])
        ->name('businesses.approval-rules.update');

    Route::get('/invites', [InviteController::class, 'index'])
        ->name('invites.index');
    Route::post('/invites/{member}/accept', [InviteController::class, 'accept'])
        ->name('invites.accept');
    Route::post('/invites/{member}/decline', [InviteController::class, 'decline'])
        ->name('invites.decline');
});

// First-run wizard (F2.8). No `tenant` middleware: the wizard
// creates the business, so there is no context yet.
Route::middleware(['auth', 'two-factor'])->group(function (): void {
    Route::get('/setup', [SetupWizardController::class, 'router'])->name('setup.index');
    Route::get('/setup/business', [SetupWizardController::class, 'business'])->name('setup.business');
    Route::post('/setup/business', [SetupWizardController::class, 'storeBusiness'])->name('setup.business.store');
    Route::get('/setup/settings', [SetupWizardController::class, 'settings'])->name('setup.settings');
    Route::post('/setup/settings', [SetupWizardController::class, 'storeSettings'])->name('setup.settings.store');
    Route::get('/setup/branch', [SetupWizardController::class, 'branch'])->name('setup.branch');
    Route::post('/setup/branch', [SetupWizardController::class, 'storeBranch'])->name('setup.branch.store');
    Route::get('/setup/finish', [SetupWizardController::class, 'finish'])->name('setup.finish');
    Route::post('/setup/finish', [SetupWizardController::class, 'storeFinish'])->name('setup.finish.store');
    Route::get('/setup/done', [SetupWizardController::class, 'done'])->name('setup.done');
});
