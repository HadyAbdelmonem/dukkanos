<?php

declare(strict_types=1);

use App\Modules\Business\Controllers\AlertController;
use App\Modules\Business\Controllers\ApprovalRuleController;
use App\Modules\Business\Controllers\AttachmentController;
use App\Modules\Business\Controllers\AuditLogController;
use App\Modules\Business\Controllers\BackupController;
use App\Modules\Business\Controllers\BankStatementsController;
use App\Modules\Business\Controllers\BranchController;
use App\Modules\Business\Controllers\BranchSettingController;
use App\Modules\Business\Controllers\BusinessController;
use App\Modules\Business\Controllers\BusinessMemberController;
use App\Modules\Business\Controllers\BusinessSettingsController;
use App\Modules\Business\Controllers\CashAccountController;
use App\Modules\Business\Controllers\CashAccountMovementsController;
use App\Modules\Business\Controllers\CashReconciliationsController;
use App\Modules\Business\Controllers\CashSessionsController;
use App\Modules\Business\Controllers\CashTransactionsSearchController;
use App\Modules\Business\Controllers\ChequesController;
use App\Modules\Business\Controllers\CustodyController;
use App\Modules\Business\Controllers\DashboardController;
use App\Modules\Business\Controllers\DataQualityController;
use App\Modules\Business\Controllers\DayCloseController;
use App\Modules\Business\Controllers\DigestController;
use App\Modules\Business\Controllers\ExpensesController;
use App\Modules\Business\Controllers\InvitationController;
use App\Modules\Business\Controllers\InviteController;
use App\Modules\Business\Controllers\LinkedRecordsController;
use App\Modules\Business\Controllers\MobileHomeController;
use App\Modules\Business\Controllers\OwnerTransactionsController;
use App\Modules\Business\Controllers\RecurringExpensesController;
use App\Modules\Business\Controllers\ReportController;
use App\Modules\Business\Controllers\ReportExportController;
use App\Modules\Business\Controllers\RoleController;
use App\Modules\Business\Controllers\SetupWizardController;
use App\Modules\Business\Controllers\SupportController;
use App\Modules\Business\Controllers\TeamSessionController;
use App\Modules\Platform\Support\ShopAddress;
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
    // Business creation is platform-owner only (Phase 17, F17.9):
    // a shop user gets 403 from the endpoint, not just a hidden
    // button. Shops are created from the platform console.
    Route::get('/businesses/create', [BusinessController::class, 'create'])
        ->middleware('platform')
        ->name('businesses.create');
    Route::post('/businesses', [BusinessController::class, 'store'])
        ->middleware('platform')
        ->name('businesses.store');
    Route::get('/businesses/{business}', [BusinessController::class, 'show'])
        ->name('businesses.show');
    Route::get('/businesses/{business}/edit', [BusinessController::class, 'edit'])
        ->name('businesses.edit');
    Route::patch('/businesses/{business}', [BusinessController::class, 'update'])
        ->name('businesses.update');
    Route::post('/businesses/{business}/archive', [BusinessController::class, 'archive'])
        ->name('businesses.archive');
    Route::post('/businesses/{business}/unarchive', [BusinessController::class, 'unarchive'])
        ->name('businesses.unarchive');
    Route::get('/businesses/{business}/setup', [BusinessController::class, 'setup'])
        ->name('businesses.setup.index');
    Route::get('/businesses/{business}/privacy', [BusinessController::class, 'privacy'])
        ->name('businesses.privacy.show');

    // Backup management center (F12.11).
    Route::get('/businesses/{business}/backups', [BackupController::class, 'index'])
        ->name('businesses.backups.index');
    Route::post('/businesses/{business}/backups', [BackupController::class, 'store'])
        ->name('businesses.backups.store');
    Route::post('/businesses/{business}/backups/pause', [BackupController::class, 'pause'])
        ->name('businesses.backups.pause');
    Route::post('/businesses/{business}/backups/resume', [BackupController::class, 'resume'])
        ->name('businesses.backups.resume');
    Route::get('/businesses/{business}/backups/{point}/download', [BackupController::class, 'download'])
        ->name('businesses.backups.download');
    Route::get('/businesses/{business}/backups/{point}/restore', [BackupController::class, 'restorePreview'])
        ->name('businesses.backups.restore.preview');
    Route::post('/businesses/{business}/backups/{point}/restore', [BackupController::class, 'restoreConfirm'])
        ->name('businesses.backups.restore.confirm');

    // Google Drive backup connector (F12.12) — all actions are
    // owner-only on top of `backup.manage`, and the gate
    // (DriveDestinationGate) refuses while Drive is disabled.
    Route::post('/businesses/{business}/backups/drive/approval', [BackupController::class, 'driveApproval'])
        ->name('businesses.backups.drive.approval');
    Route::get('/businesses/{business}/backups/drive/connect', [BackupController::class, 'driveConnect'])
        ->name('businesses.backups.drive.connect');
    Route::get('/businesses/{business}/backups/drive/callback', [BackupController::class, 'driveCallback'])
        ->name('businesses.backups.drive.callback');
    Route::post('/businesses/{business}/backups/drive/disconnect', [BackupController::class, 'driveDisconnect'])
        ->name('businesses.backups.drive.disconnect');
    Route::post('/businesses/{business}/backups/drive/test', [BackupController::class, 'driveTest'])
        ->name('businesses.backups.drive.test');

    // Support center (F12.14): the in-app bug report, the queue,
    // the pilot checklist and the runbook. Filing is open to every
    // member (support.report); the queue and the attestations are
    // owner/manager (support.manage); the contact fields are owner
    // only.
    Route::get('/businesses/{business}/support', [SupportController::class, 'index'])
        ->name('businesses.support.index');
    Route::post('/businesses/{business}/support/reports', [SupportController::class, 'storeReport'])
        ->name('businesses.support.reports.store');
    Route::post('/businesses/{business}/support/reports/{report}', [SupportController::class, 'updateReport'])
        ->whereNumber('report')
        ->name('businesses.support.reports.update');
    Route::post('/businesses/{business}/support/contacts', [SupportController::class, 'updateContacts'])
        ->name('businesses.support.contacts.update');
    Route::post('/businesses/{business}/support/checklist/attest', [SupportController::class, 'attest'])
        ->name('businesses.support.checklist.attest');
    Route::post('/businesses/{business}/demo-data', [BusinessController::class, 'seedDemoData'])
        ->name('businesses.demo-data.store');

    // Data quality (F12.8): duplicate-customer detection and merge.
    Route::get('/businesses/{business}/data-quality', [DataQualityController::class, 'index'])
        ->name('businesses.data-quality.index');
    Route::post('/businesses/{business}/parties/customers/{customer}/merge', [DataQualityController::class, 'merge'])
        ->name('businesses.parties.customers.merge');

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
    Route::post('/businesses/{business}/branches/{branch}/unarchive', [BranchController::class, 'unarchive'])
        ->name('businesses.branches.unarchive');

    Route::post('/businesses/{business}/branches/{branch}/settings', [BranchSettingController::class, 'store'])
        ->name('businesses.branches.settings.store');

    Route::get('/businesses/{business}/members', [BusinessMemberController::class, 'index'])
        ->name('businesses.members.index');
    Route::post('/businesses/{business}/members', [BusinessMemberController::class, 'store'])
        ->name('businesses.members.store');
    Route::patch('/businesses/{business}/members/{member}', [BusinessMemberController::class, 'update'])
        ->name('businesses.members.update');
    Route::post('/businesses/{business}/members/{member}/suspend', [BusinessMemberController::class, 'suspend'])
        ->name('businesses.members.suspend');
    Route::post('/businesses/{business}/members/{member}/reactivate', [BusinessMemberController::class, 'reactivate'])
        ->name('businesses.members.reactivate');
    Route::delete('/businesses/{business}/members/{member}', [BusinessMemberController::class, 'remove'])
        ->name('businesses.members.remove');
    // Phase 21 owner team sessions & devices (F21.1/F21.2):
    // shop-scoped visibility, opaque session reference only.
    Route::get('/businesses/{business}/members/{member}/sessions', [TeamSessionController::class, 'index'])
        ->whereNumber(['business', 'member'])
        ->name('businesses.members.sessions.index');
    Route::post('/businesses/{business}/members/{member}/sessions/revoke-all', [TeamSessionController::class, 'revokeAll'])
        ->whereNumber(['business', 'member'])
        ->name('businesses.members.sessions.revoke_all');
    Route::delete('/businesses/{business}/members/{member}/sessions/{reference}', [TeamSessionController::class, 'revoke'])
        ->whereNumber(['business', 'member'])
        ->where('reference', '[a-f0-9]{16}')
        ->name('businesses.members.sessions.revoke');
    // Phase 19 invitation resend/revoke (F19.6).
    Route::post('/businesses/{business}/invitations/{invitation}/resend', [BusinessMemberController::class, 'resendInvitation'])
        ->name('businesses.invitations.resend');
    Route::post('/businesses/{business}/invitations/{invitation}/revoke', [BusinessMemberController::class, 'revokeInvitation'])
        ->name('businesses.invitations.revoke');

    Route::get('/businesses/{business}/roles', [RoleController::class, 'index'])
        ->name('businesses.roles.index');
    Route::post('/businesses/{business}/roles', [RoleController::class, 'store'])
        ->name('businesses.roles.store');
    Route::get('/businesses/{business}/roles/{role}/edit', [RoleController::class, 'edit'])
        ->whereNumber('role')
        ->name('businesses.roles.edit');
    Route::patch('/businesses/{business}/roles/{role}', [RoleController::class, 'update'])
        ->whereNumber('role')
        ->name('businesses.roles.update');
    Route::delete('/businesses/{business}/roles/{role}', [RoleController::class, 'destroy'])
        ->whereNumber('role')
        ->name('businesses.roles.destroy');

    Route::get('/businesses/{business}/audit', [AuditLogController::class, 'index'])
        ->name('businesses.audit.index');
    Route::get('/businesses/{business}/audit/export', [AuditLogController::class, 'export'])
        ->name('businesses.audit.export');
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
    Route::get('/businesses/{business}/cash/search', [CashTransactionsSearchController::class, 'index'])
        ->name('businesses.cash.search');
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
    Route::get('/businesses/{business}/cash-accounts/{account}/statements', [BankStatementsController::class, 'index'])
        ->name('businesses.cash-accounts.statements.index');
    Route::get('/businesses/{business}/cash-accounts/{account}/statements/create', [BankStatementsController::class, 'create'])
        ->name('businesses.cash-accounts.statements.create');
    Route::post('/businesses/{business}/cash-accounts/{account}/statements', [BankStatementsController::class, 'store'])
        ->name('businesses.cash-accounts.statements.store');
    Route::get('/businesses/{business}/cash-accounts/{account}/statements/{statement}', [BankStatementsController::class, 'show'])
        ->name('businesses.cash-accounts.statements.show');
    Route::post('/businesses/{business}/cash-accounts/{account}/statements/{statement}/items', [BankStatementsController::class, 'addItem'])
        ->name('businesses.cash-accounts.statements.add-item');
    Route::post('/businesses/{business}/cash-accounts/{account}/statements/{statement}/match', [BankStatementsController::class, 'match'])
        ->name('businesses.cash-accounts.statements.match');
    Route::post('/businesses/{business}/cash-accounts/{account}/statements/{statement}/unmatch', [BankStatementsController::class, 'unmatch'])
        ->name('businesses.cash-accounts.statements.unmatch');
    Route::post('/businesses/{business}/cash-accounts/{account}/statements/{statement}/complete', [BankStatementsController::class, 'complete'])
        ->name('businesses.cash-accounts.statements.complete');
    Route::get('/businesses/{business}/cash-accounts/{account}/sessions', [CashSessionsController::class, 'index'])
        ->name('businesses.cash-accounts.sessions.index');
    Route::get('/businesses/{business}/cash-accounts/{account}/sessions/create', [CashSessionsController::class, 'create'])
        ->name('businesses.cash-accounts.sessions.create');
    Route::post('/businesses/{business}/cash-accounts/{account}/sessions', [CashSessionsController::class, 'store'])
        ->name('businesses.cash-accounts.sessions.store');
    Route::get('/businesses/{business}/cash-accounts/{account}/sessions/{session}', [CashSessionsController::class, 'show'])
        ->whereNumber('session')
        ->name('businesses.cash-accounts.sessions.show');
    Route::get('/businesses/{business}/cash-accounts/{account}/sessions/{session}/close', [CashSessionsController::class, 'closeForm'])
        ->whereNumber('session')
        ->name('businesses.cash-accounts.sessions.close-form');
    Route::post('/businesses/{business}/cash-accounts/{account}/sessions/{session}/close', [CashSessionsController::class, 'close'])
        ->whereNumber('session')
        ->name('businesses.cash-accounts.sessions.close');
    Route::post('/businesses/{business}/cash-accounts/{account}/sessions/{session}/review', [CashSessionsController::class, 'review'])
        ->whereNumber('session')
        ->name('businesses.cash-accounts.sessions.review');
    Route::post('/businesses/{business}/cash-accounts/{account}/sessions/{session}/handover', [CashSessionsController::class, 'handover'])
        ->whereNumber('session')
        ->name('businesses.cash-accounts.sessions.handover');
    Route::post('/businesses/{business}/cash-accounts/{account}/sessions/{session}/handovers/{handover}/confirm', [CashSessionsController::class, 'confirmHandover'])
        ->whereNumber(['session', 'handover'])
        ->name('businesses.cash-accounts.sessions.handovers.confirm');
    Route::get('/businesses/{business}/expenses', [ExpensesController::class, 'index'])
        ->name('businesses.expenses.index');
    Route::get('/businesses/{business}/expenses/create', [ExpensesController::class, 'create'])
        ->name('businesses.expenses.create');
    Route::post('/businesses/{business}/expenses', [ExpensesController::class, 'store'])
        ->name('businesses.expenses.store');
    Route::get('/businesses/{business}/expenses/{expense}', [ExpensesController::class, 'show'])
        ->whereNumber('expense')
        ->name('businesses.expenses.show');
    Route::post('/businesses/{business}/expenses/{expense}/pay', [ExpensesController::class, 'pay'])
        ->name('businesses.expenses.pay');
    Route::post('/businesses/{business}/expenses/{expense}/cancel', [ExpensesController::class, 'cancel'])
        ->name('businesses.expenses.cancel');
    Route::post('/businesses/{business}/expenses/{expense}/attachments', [ExpensesController::class, 'attach'])
        ->name('businesses.expenses.attachments.store');
    Route::get('/businesses/{business}/owner-transactions', [OwnerTransactionsController::class, 'index'])
        ->name('businesses.owner-transactions.index');
    Route::get('/businesses/{business}/owner-transactions/create', [OwnerTransactionsController::class, 'create'])
        ->name('businesses.owner-transactions.create');
    Route::post('/businesses/{business}/owner-transactions', [OwnerTransactionsController::class, 'store'])
        ->name('businesses.owner-transactions.store');
    Route::get('/businesses/{business}/owner-transactions/{record}', [OwnerTransactionsController::class, 'show'])
        ->name('businesses.owner-transactions.show');
    Route::post('/businesses/{business}/owner-transactions/{record}/reverse', [OwnerTransactionsController::class, 'reverse'])
        ->name('businesses.owner-transactions.reverse');
    Route::post('/businesses/{business}/owner-transactions/{record}/attachments', [OwnerTransactionsController::class, 'attach'])
        ->name('businesses.owner-transactions.attachments.store');
    Route::get('/businesses/{business}/cheques', [ChequesController::class, 'index'])
        ->name('businesses.cheques.index');
    Route::get('/businesses/{business}/cheques/create', [ChequesController::class, 'create'])
        ->name('businesses.cheques.create');
    Route::post('/businesses/{business}/cheques', [ChequesController::class, 'store'])
        ->name('businesses.cheques.store');
    Route::get('/businesses/{business}/cheques/{cheque}', [ChequesController::class, 'show'])
        ->whereNumber('cheque')
        ->name('businesses.cheques.show');
    Route::post('/businesses/{business}/cheques/{cheque}/deposit', [ChequesController::class, 'deposit'])
        ->name('businesses.cheques.deposit');
    Route::post('/businesses/{business}/cheques/{cheque}/collect', [ChequesController::class, 'collect'])
        ->name('businesses.cheques.collect');
    Route::post('/businesses/{business}/cheques/{cheque}/bounce', [ChequesController::class, 'bounce'])
        ->name('businesses.cheques.bounce');
    Route::post('/businesses/{business}/cheques/{cheque}/return', [ChequesController::class, 'returnCheque'])
        ->name('businesses.cheques.return');
    Route::post('/businesses/{business}/cheques/{cheque}/endorse', [ChequesController::class, 'endorse'])
        ->name('businesses.cheques.endorse');
    Route::post('/businesses/{business}/cheques/{cheque}/cancel', [ChequesController::class, 'cancel'])
        ->name('businesses.cheques.cancel');
    Route::post('/businesses/{business}/cheques/{cheque}/clear', [ChequesController::class, 'clear'])
        ->name('businesses.cheques.clear');
    Route::post('/businesses/{business}/cheques/{cheque}/attachments', [ChequesController::class, 'attach'])
        ->name('businesses.cheques.attachments.store');
    // Employee custody & advances (F9.7): the employee
    // statement route is registered BEFORE the custody show
    // route so "employees" is never read as a custody id.
    Route::get('/businesses/{business}/custody', [CustodyController::class, 'index'])
        ->name('businesses.custody.index');
    Route::get('/businesses/{business}/custody/employees/{user}', [CustodyController::class, 'employee'])
        ->name('businesses.custody.employee');
    Route::get('/businesses/{business}/custody/{custody}', [CustodyController::class, 'show'])
        ->name('businesses.custody.show');
    Route::post('/businesses/{business}/custody', [CustodyController::class, 'store'])
        ->name('businesses.custody.store');
    Route::post('/businesses/{business}/custody/{custody}/settle', [CustodyController::class, 'settle'])
        ->name('businesses.custody.settle');
    Route::post('/businesses/{business}/custody/{custody}/return', [CustodyController::class, 'returnCustody'])
        ->name('businesses.custody.return');
    Route::post('/businesses/{business}/advances', [CustodyController::class, 'storeAdvance'])
        ->name('businesses.advances.store');
    Route::post('/businesses/{business}/advances/{advance}/repay', [CustodyController::class, 'repayAdvance'])
        ->name('businesses.advances.repay');
    // End-of-day close (F9.8): the history, the per-account
    // summary with drill-down, the actuals, the lock, the
    // printable A4 and the CSV export.
    Route::get('/businesses/{business}/day-closes', [DayCloseController::class, 'index'])
        ->name('businesses.day-closes.index');
    Route::post('/businesses/{business}/day-closes', [DayCloseController::class, 'store'])
        ->name('businesses.day-closes.store');
    Route::get('/businesses/{business}/day-closes/{close}', [DayCloseController::class, 'show'])
        ->name('businesses.day-closes.show');
    Route::patch('/businesses/{business}/day-closes/{close}/actuals', [DayCloseController::class, 'recordActuals'])
        ->name('businesses.day-closes.actuals');
    Route::post('/businesses/{business}/day-closes/{close}/lock', [DayCloseController::class, 'lock'])
        ->name('businesses.day-closes.lock');
    Route::get('/businesses/{business}/day-closes/{close}/pdf', [DayCloseController::class, 'pdf'])
        ->name('businesses.day-closes.pdf');

    Route::get('/businesses/{business}/documents/{type}/{id}/whatsapp', [\App\Modules\Business\Controllers\DocumentShareController::class, 'whatsapp'])
        ->name('businesses.documents.whatsapp');
    Route::post('/businesses/{business}/documents/{type}/{id}/phone', [\App\Modules\Business\Controllers\DocumentShareController::class, 'savePhone'])
        ->name('businesses.documents.phone');

    Route::get('/businesses/{business}/day-closes/{close}/print', [DayCloseController::class, 'print'])
        ->name('businesses.day-closes.print');
    Route::get('/businesses/{business}/day-closes/{close}/export', [DayCloseController::class, 'export'])
        ->name('businesses.day-closes.export');
    // Executive & account-level dashboard (F10.1): one read-only
    // page over the source ledgers.
    Route::get('/businesses/{business}/dashboard', [DashboardController::class, 'show'])
        ->name('businesses.dashboard.show');
    // Owner mobile home (F12.5, PWA read-only): one compact screen over
    // today's KPIs, open alerts, pending transfers and the price-override
    // trail — the only write it exposes is the transfer approve POST.
    Route::get('/businesses/{business}/mobile', [MobileHomeController::class, 'show'])
        ->name('businesses.mobile.show');
    // Operational & financial report library (F10.2): an index
    // plus one generic runner page per report.
    Route::get('/businesses/{business}/reports', [ReportController::class, 'index'])
        ->name('businesses.reports.index');
    Route::get('/businesses/{business}/reports/{report}', [ReportController::class, 'show'])
        ->name('businesses.reports.show');
    // Report exports (F10.4, E10.9): CSV/XLSX/PDF of a runner
    // report; large ones queue, downloads re-authorize.
    Route::post('/businesses/{business}/reports/{report}/exports', [ReportExportController::class, 'store'])
        ->name('businesses.reports.exports.store');
    Route::get('/businesses/{business}/report-exports/{export}', [ReportExportController::class, 'show'])
        ->name('businesses.report-exports.show');
    Route::get('/businesses/{business}/report-exports/{export}/download', [ReportExportController::class, 'download'])
        ->name('businesses.report-exports.download');
    // Alert center (F10.5, E10.6): the in-app list, read
    // state, rule management, per-user subscriptions and
    // manual evaluation. Rules come before the {alert} id
    // so /alerts/rules is never read as an alert id.
    Route::get('/businesses/{business}/alerts', [AlertController::class, 'index'])
        ->name('businesses.alerts.index');
    Route::post('/businesses/{business}/alerts/read-all', [AlertController::class, 'readAll'])
        ->name('businesses.alerts.read-all');
    Route::post('/businesses/{business}/alerts/{alert}/read', [AlertController::class, 'read'])
        ->name('businesses.alerts.read');
    Route::get('/businesses/{business}/alerts/rules', [AlertController::class, 'rules'])
        ->name('businesses.alerts.rules');
    Route::patch('/businesses/{business}/alerts/rules/{rule}', [AlertController::class, 'updateRule'])
        ->name('businesses.alerts.rules.update');
    Route::post('/businesses/{business}/alerts/evaluate', [AlertController::class, 'evaluate'])
        ->name('businesses.alerts.evaluate');
    Route::post('/businesses/{business}/alerts/subscriptions/{rule}', [AlertController::class, 'toggleSubscription'])
        ->name('businesses.alerts.subscriptions.toggle');
    // Owner digest (F10.7): history, detail, manual send,
    // and per-recipient schedules.
    Route::get('/businesses/{business}/digests', [DigestController::class, 'index'])
        ->name('businesses.digests.index');
    Route::get('/businesses/{business}/digests/{delivery}', [DigestController::class, 'show'])
        ->name('businesses.digests.show');
    Route::post('/businesses/{business}/digests/send-now', [DigestController::class, 'sendNow'])
        ->name('businesses.digests.send-now');
    Route::post('/businesses/{business}/digests/recipients', [DigestController::class, 'storeRecipient'])
        ->name('businesses.digests.recipients.store');
    Route::patch('/businesses/{business}/digests/recipients/{recipient}', [DigestController::class, 'updateRecipient'])
        ->name('businesses.digests.recipients.update');
    Route::delete('/businesses/{business}/digests/recipients/{recipient}', [DigestController::class, 'destroyRecipient'])
        ->name('businesses.digests.recipients.destroy');
    Route::get('/businesses/{business}/shortage-charges/create', [CustodyController::class, 'createCharge'])
        ->name('businesses.shortage-charges.create');
    Route::post('/businesses/{business}/shortage-charges', [CustodyController::class, 'storeCharge'])
        ->name('businesses.shortage-charges.store');
    Route::get('/businesses/{business}/recurring-expenses', [RecurringExpensesController::class, 'index'])
        ->name('businesses.recurring-expenses.index');
    Route::get('/businesses/{business}/recurring-expenses/create', [RecurringExpensesController::class, 'create'])
        ->name('businesses.recurring-expenses.create');
    Route::post('/businesses/{business}/recurring-expenses', [RecurringExpensesController::class, 'store'])
        ->name('businesses.recurring-expenses.store');
    Route::get('/businesses/{business}/recurring-expenses/{recurring}', [RecurringExpensesController::class, 'show'])
        ->name('businesses.recurring-expenses.show');
    Route::get('/businesses/{business}/recurring-expenses/{recurring}/edit', [RecurringExpensesController::class, 'edit'])
        ->name('businesses.recurring-expenses.edit');
    Route::patch('/businesses/{business}/recurring-expenses/{recurring}', [RecurringExpensesController::class, 'update'])
        ->name('businesses.recurring-expenses.update');
    Route::post('/businesses/{business}/recurring-expenses/{recurring}/status', [RecurringExpensesController::class, 'setStatus'])
        ->name('businesses.recurring-expenses.status');
    Route::post('/businesses/{business}/recurring-expenses/{recurring}/generate', [RecurringExpensesController::class, 'generate'])
        ->name('businesses.recurring-expenses.generate');
    Route::get('/businesses/{business}/linked-records/{type}/{id}', [LinkedRecordsController::class, 'show'])
        ->name('businesses.linked-records.show');
    Route::get('/businesses/{business}/approval-rules', [ApprovalRuleController::class, 'index'])
        ->name('businesses.approval-rules.index');
    Route::patch('/businesses/{business}/approval-rules', [ApprovalRuleController::class, 'update'])
        ->name('businesses.approval-rules.update');

    // Invites are cross-business (the invitee may join any shop),
    // so they never live under one shop's address (Phase 18).
    if (! ShopAddress::$registeringPrefixedRoutes) {
        Route::get('/invites', [InviteController::class, 'index'])
            ->name('invites.index');
        Route::post('/invites/{member}/accept', [InviteController::class, 'accept'])
            ->name('invites.accept');
        Route::post('/invites/{member}/decline', [InviteController::class, 'decline'])
            ->name('invites.decline');
        // Phase 19: confirm/decline a token invitation while
        // signed in as the invited email (existing account).
        Route::post('/invites/invitations/{invitation}/accept', [InvitationController::class, 'confirm'])
            ->name('invites.invitations.accept');
        Route::post('/invites/invitations/{invitation}/decline', [InvitationController::class, 'decline'])
            ->name('invites.invitations.decline');
    }
});

// Phase 19 invitation acceptance (F19.3): public token routes —
// the invitee may have no account yet. Registered at the root
// and under the shop address (the emailed link points at
// /s/<slug>/invitations/<token>); ResolveShopSlug asserts the
// slug and the controller asserts the token belongs to that
// shop. Acceptance posts are throttled per IP.
if (! ShopAddress::$registeringPrefixedRoutes) {
    Route::get('/invitations/{token}', [InvitationController::class, 'show'])
        ->name('invitations.show');
    Route::post('/invitations/{token}', [InvitationController::class, 'accept'])
        ->middleware('throttle:invitation-accept')
        ->name('invitations.accept');

    Route::middleware('shop-slug')
        ->prefix(ShopAddress::prefix().'/{shopSlug}')
        ->name('shop.')
        ->group(function (): void {
            Route::get('/invitations/{token}', [InvitationController::class, 'show'])
                ->name('invitations.show');
            Route::post('/invitations/{token}', [InvitationController::class, 'accept'])
                ->middleware('throttle:invitation-accept')
                ->name('invitations.accept');
        });
}

// First-run wizard (F2.8), root-only — never under a shop
// address (Phase 18). No `tenant` middleware: the wizard
// creates the business, so there is no context yet. Business
// creation is platform-owner only (Phase 17, F17.9), so the
// wizard sits behind the `platform` guard too.
if (! ShopAddress::$registeringPrefixedRoutes) {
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
}
