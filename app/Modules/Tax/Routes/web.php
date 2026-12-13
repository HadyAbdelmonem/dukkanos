<?php

declare(strict_types=1);

use App\Modules\Platform\Support\ShopAddress;
use App\Modules\Tax\Controllers\EinvoiceConnectionController;
use App\Modules\Tax\Controllers\EinvoiceSubmissionController;
use App\Modules\Tax\Controllers\EinvoiceWebhookController;
use App\Modules\Tax\Controllers\StampDutyAssessmentController;
use App\Modules\Tax\Controllers\StampDutyRuleController;
use App\Modules\Tax\Controllers\TaxReportController;
use App\Modules\Tax\Controllers\VatReturnController;
use App\Modules\Tax\Controllers\WithholdingDeductionController;
use App\Modules\Tax\Controllers\WithholdingRuleController;
use Illuminate\Support\Facades\Route;

// VAT returns (F13.1): the monthly return, its reconciliation
// with the GL, and the filing that freezes it. All `tax.manage`
// (owner/manager/accountant — the F3.9 permission).
Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/vat-returns', [VatReturnController::class, 'index'])
        ->name('businesses.vat-returns.index');
    Route::get('/businesses/{business}/vat-returns/{period}', [VatReturnController::class, 'show'])
        ->where('period', '\d{4}-(0[1-9]|1[0-2])(-\d{2})?')
        ->name('businesses.vat-returns.show');
    Route::post('/businesses/{business}/vat-returns/file', [VatReturnController::class, 'file'])
        ->name('businesses.vat-returns.file');

    // Withholding/deduction taxes (F13.2): the rules, the
    // deductions on payments/receipts, the certificate
    // reference, the quarterly remittance to the ETA and the
    // claim of the tax credit. All `tax.manage`.
    Route::get('/businesses/{business}/withholding-rules', [WithholdingRuleController::class, 'index'])
        ->name('businesses.withholding-rules.index');
    Route::post('/businesses/{business}/withholding-rules', [WithholdingRuleController::class, 'store'])
        ->name('businesses.withholding-rules.store');
    Route::patch('/businesses/{business}/withholding-rules/{rule}/deactivate', [WithholdingRuleController::class, 'deactivate'])
        ->whereNumber('rule')
        ->name('businesses.withholding-rules.deactivate');
    Route::get('/businesses/{business}/withholding-deductions', [WithholdingDeductionController::class, 'index'])
        ->name('businesses.withholding-deductions.index');
    Route::get('/businesses/{business}/withholding-deductions/{deduction}', [WithholdingDeductionController::class, 'show'])
        ->name('businesses.withholding-deductions.show');
    Route::patch('/businesses/{business}/withholding-deductions/{deduction}/certificate', [WithholdingDeductionController::class, 'updateCertificate'])
        ->name('businesses.withholding-deductions.certificate');
    Route::post('/businesses/{business}/withholding-deductions/remit', [WithholdingDeductionController::class, 'remit'])
        ->name('businesses.withholding-deductions.remit');
    Route::post('/businesses/{business}/withholding-deductions/{deduction}/claim', [WithholdingDeductionController::class, 'claim'])
        ->name('businesses.withholding-deductions.claim');

    // Stamp duty (F13.3): the rules, the assessments on
    // documents, the monthly remittance to the ETA. All
    // `tax.manage`.
    Route::get('/businesses/{business}/stamp-duty-rules', [StampDutyRuleController::class, 'index'])
        ->name('businesses.stamp-duty-rules.index');
    Route::post('/businesses/{business}/stamp-duty-rules', [StampDutyRuleController::class, 'store'])
        ->name('businesses.stamp-duty-rules.store');
    Route::patch('/businesses/{business}/stamp-duty-rules/{rule}/deactivate', [StampDutyRuleController::class, 'deactivate'])
        ->whereNumber('rule')
        ->name('businesses.stamp-duty-rules.deactivate');
    Route::get('/businesses/{business}/stamp-duty-assessments', [StampDutyAssessmentController::class, 'index'])
        ->name('businesses.stamp-duty-assessments.index');
    Route::get('/businesses/{business}/stamp-duty-assessments/{assessment}', [StampDutyAssessmentController::class, 'show'])
        ->name('businesses.stamp-duty-assessments.show');
    Route::post('/businesses/{business}/stamp-duty-assessments', [StampDutyAssessmentController::class, 'store'])
        ->name('businesses.stamp-duty-assessments.store');
    Route::post('/businesses/{business}/stamp-duty-assessments/remit', [StampDutyAssessmentController::class, 'remit'])
        ->name('businesses.stamp-duty-assessments.remit');
    // E-invoice / e-receipt (F13.4): the ETA connection and
    // the submissions for posted sales invoices and sales
    // returns. All `tax.manage`.
    Route::get('/businesses/{business}/einvoice-connection', [EinvoiceConnectionController::class, 'index'])
        ->name('businesses.einvoice-connection.index');
    Route::post('/businesses/{business}/einvoice-connection', [EinvoiceConnectionController::class, 'store'])
        ->name('businesses.einvoice-connection.store');
    Route::delete('/businesses/{business}/einvoice-connection', [EinvoiceConnectionController::class, 'destroy'])
        ->name('businesses.einvoice-connection.destroy');
    Route::get('/businesses/{business}/einvoice-submissions', [EinvoiceSubmissionController::class, 'index'])
        ->name('businesses.einvoice-submissions.index');
    Route::get('/businesses/{business}/einvoice-submissions/{submission}', [EinvoiceSubmissionController::class, 'show'])
        ->name('businesses.einvoice-submissions.show');
    Route::post('/businesses/{business}/einvoice-submissions/{documentType}/{documentId}/submit', [EinvoiceSubmissionController::class, 'submit'])
        ->name('businesses.einvoice-submissions.submit');
    Route::post('/businesses/{business}/einvoice-submissions/{submission}/poll', [EinvoiceSubmissionController::class, 'poll'])
        ->name('businesses.einvoice-submissions.poll');
    Route::post('/businesses/{business}/einvoice-submissions/{submission}/cancel', [EinvoiceSubmissionController::class, 'cancel'])
        ->name('businesses.einvoice-submissions.cancel');
    Route::post('/businesses/{business}/einvoice-submissions/retry', [EinvoiceSubmissionController::class, 'retry'])
        ->name('businesses.einvoice-submissions.retry');
    // Tax reports & exports (F13.5): the VAT return, the
    // Form 41 withholding filing data and the stamp-duty
    // remittance. All `tax.manage`.
    Route::get('/businesses/{business}/tax-reports', [TaxReportController::class, 'index'])
        ->name('businesses.tax-reports.index');
});

// The ETA webhook (F13.4): no session authentication — the
// HMAC-SHA256 signature header (DukkanOS's own scheme, see
// EinvoiceWebhookController) IS the authentication.
// Root-only: the webhook is machine-to-machine, never under a
// shop address (Phase 18), and its CSRF exception is root-scoped.
if (! ShopAddress::$registeringPrefixedRoutes) {
    Route::post('/einvoice/webhooks/{business}', [EinvoiceWebhookController::class, 'handle'])
        ->middleware('throttle:60,1')
        ->name('einvoice.webhooks.handle');
}
