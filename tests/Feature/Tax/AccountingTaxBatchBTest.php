<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Models\FixedAssetDepreciation;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\ReportExport;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\Payment;
use App\Modules\Tax\Models\EinvoiceSubmission;
use App\Modules\Tax\Models\StampDutyAssessment;
use App\Modules\Tax\Models\StampDutyRemittance;
use App\Modules\Tax\Models\StampDutyRule;
use App\Modules\Tax\Models\VatReturn;
use App\Modules\Tax\Models\WithholdingDeduction;
use App\Modules\Tax\Models\WithholdingRemittance;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-09 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User} */
function batchBBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    actingAs($owner);

    return [$business, $owner];
}

it('filters and paginates the fixed-asset register and previews a depreciation run without posting', function (): void {
    [$business] = batchBBusiness();

    $active = FixedAsset::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'ماكينة لحام',
        'category' => FixedAsset::CATEGORY_EQUIPMENT,
        'acquisition_date' => '2026-01-15',
        'cost' => '1200.0000',
        'salvage_value' => '0.0000',
        'useful_life_months' => 12,
        'status' => FixedAsset::STATUS_ACTIVE,
    ]);
    FixedAsset::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'سيارة نقل',
        'category' => FixedAsset::CATEGORY_VEHICLES,
        'acquisition_date' => '2026-01-15',
        'status' => FixedAsset::STATUS_DISPOSED,
    ]);
    FixedAsset::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'ماكينة جديدة',
        'category' => FixedAsset::CATEGORY_EQUIPMENT,
        'acquisition_date' => '2026-11-15',
        'status' => FixedAsset::STATUS_ACTIVE,
    ]);

    get("/businesses/{$business->getKey()}/accounting/fixed-assets?search=".urlencode('ماكينة').'&status=active&category=equipment')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('assets.total', 2)
            ->where('filters.status', 'active')
            ->where('filters.category', 'equipment'));

    // February 2026: only the January asset is depreciable
    // (1200 / 12 = 100); the disposed asset and the November
    // asset (first month December) are excluded, and the
    // preview posts nothing.
    get("/businesses/{$business->getKey()}/accounting/fixed-assets?preview_period=2026-02")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('depreciationPreview.period', '2026-02')
            ->where('depreciationPreview.assets_count', 1)
            ->where('depreciationPreview.total', '100.0000')
            ->where('depreciationPreview.assets.0.id', (int) $active->getKey())
            ->where('depreciationPreview.assets.0.amount', '100.0000'));

    expect(FixedAssetDepreciation::query()->count())->toBe(0);

    // A current/future month has no preview (the run refuses it).
    get("/businesses/{$business->getKey()}/accounting/fixed-assets?preview_period=2026-12")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('depreciationPreview', null));
});

it('paginates and searches filed VAT returns and labels unmatched GL sources in Arabic', function (): void {
    [$business, $owner] = batchBBusiness();
    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    $business->settings()->firstOrFail()->update(['vat_enabled' => true]);

    $breakdown = [
        'period_start' => '2026-01-01',
        'period_end' => '2026-02-01',
        'due_date' => '2026-02-28',
        'unmatched_gl_lines' => [
            [
                'entry_id' => 999001,
                'document_number' => 'JE-1',
                'date' => '2026-01-10',
                'source_type' => 'sales_invoice',
                'account' => '2140 — ضريبة قيمة مضافة مستحقة',
                'debit' => '0.0000',
                'credit' => '140.0000',
            ],
            [
                'entry_id' => 999002,
                'document_number' => 'JE-2',
                'date' => '2026-01-11',
                'source_type' => 'something_unknown',
                'account' => '1140 — ضريبة قيمة مضافة مدخلات',
                'debit' => '10.0000',
                'credit' => '0.0000',
            ],
        ],
    ];

    VatReturn::query()->create([
        'business_id' => $business->getKey(),
        'period_start' => '2026-01-01',
        'period_end' => '2026-02-01',
        'status' => VatReturn::STATUS_FILED,
        'output_vat' => '140.0000',
        'input_vat' => '0.0000',
        'net_payable' => '140.0000',
        'breakdown' => $breakdown,
        'filed_by' => $owner->getKey(),
        'filed_at' => '2026-02-10 10:00:00',
    ]);
    VatReturn::query()->create([
        'business_id' => $business->getKey(),
        'period_start' => '2025-01-01',
        'period_end' => '2025-02-01',
        'status' => VatReturn::STATUS_FILED,
        'output_vat' => '0.0000',
        'input_vat' => '0.0000',
        'net_payable' => '0.0000',
        'breakdown' => [],
        'filed_by' => $owner->getKey(),
        'filed_at' => '2025-02-10 10:00:00',
    ]);

    get("/businesses/{$business->getKey()}/vat-returns?search=2026-01")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filed.total', 1)
            ->where('filed.data.0.period_start', '2026-01-01')
            ->where('filed.data.0.status', 'filed')
            ->where('current.status', 'draft'));

    get("/businesses/{$business->getKey()}/vat-returns/2026-01-01")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('return.unmatched_gl_lines.0.source_label', 'فاتورة مبيعات')
            ->where('return.unmatched_gl_lines.0.account', '2140 — ضريبة قيمة مضافة مستحقة')
            ->where('return.unmatched_gl_lines.1.source_label', 'مصدر آخر'));
});

it('filters and paginates withholding deductions and remittances', function (): void {
    [$business, $owner] = batchBBusiness();
    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'شركة النور للتوريدات',
    ]);
    $cashbox = CashAccount::factory()->create(['business_id' => $business->getKey()]);

    $make = function (array $overrides) use ($business, $owner, $supplier): WithholdingDeduction {
        $payment = Payment::factory()->create([
            'business_id' => $business->getKey(),
            'created_by' => $owner->getKey(),
            'document_number' => 'PAY-'.fake()->unique()->numerify('####'),
        ]);

        return WithholdingDeduction::query()->create(array_merge([
            'business_id' => $business->getKey(),
            'payment_id' => $payment->getKey(),
            'direction' => WithholdingDeduction::DIRECTION_PAYABLE,
            'party_type' => 'supplier',
            'party_id' => $supplier->getKey(),
            'category' => 'supplies',
            'rate' => '1.00',
            'base_amount' => '10000.0000',
            'withheld_amount' => '100.0000',
            'certificate_number' => 'CERT-1',
            'status' => WithholdingDeduction::STATUS_PENDING,
            'period_start' => '2026-10-01',
        ], $overrides));
    };

    $wanted = $make([]);
    $make(['status' => WithholdingDeduction::STATUS_REMITTED, 'certificate_number' => 'CERT-2']);
    $make(['direction' => WithholdingDeduction::DIRECTION_RECEIVABLE, 'party_type' => 'customer', 'certificate_number' => 'CERT-3']);

    WithholdingRemittance::query()->create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $cashbox->getKey(),
        'period_start' => '2026-10-01',
        'total_amount' => '100.0000',
        'remitted_by' => $owner->getKey(),
        'remitted_at' => '2026-12-01 10:00:00',
    ]);
    WithholdingRemittance::query()->create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $cashbox->getKey(),
        'period_start' => '2026-07-01',
        'total_amount' => '50.0000',
        'remitted_by' => $owner->getKey(),
        'remitted_at' => '2026-10-01 10:00:00',
    ]);

    $search = urlencode('النور');
    get("/businesses/{$business->getKey()}/withholding-deductions?search={$search}&direction=payable&status=pending&period_start=2026-10-01")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('deductions.total', 1)
            ->where('deductions.data.0.id', (int) $wanted->getKey())
            ->where('deductions.data.0.base_amount', '10000.0000')
            ->where('deductions.data.0.certificate_number', 'CERT-1')
            ->where('remittances.total', 1)
            ->where('remittances.data.0.total_amount', '100.0000'));
});

it('filters and paginates stamp-duty assessments and remittances and exposes the rule on show', function (): void {
    [$business, $owner] = batchBBusiness();
    $cashbox = CashAccount::factory()->create(['business_id' => $business->getKey()]);
    $rule = StampDutyRule::query()->create([
        'business_id' => $business->getKey(),
        'document_type' => StampDutyRule::DOCUMENT_CONTRACT,
        'calculation' => StampDutyRule::CALCULATION_FIXED,
        'amount' => '25.0000',
        'rate' => null,
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'minimum_amount' => '0.0000',
        'maximum_amount' => null,
        'is_active' => true,
    ]);

    $wanted = StampDutyAssessment::query()->create([
        'business_id' => $business->getKey(),
        'document_type' => StampDutyRule::DOCUMENT_CONTRACT,
        'document_id' => null,
        'reference' => 'CONTRACT-77',
        'rule_id' => $rule->getKey(),
        'base_amount' => '5000.0000',
        'duty_amount' => '25.0000',
        'status' => StampDutyAssessment::STATUS_PENDING,
        'period_start' => '2026-12-01',
    ]);
    StampDutyAssessment::query()->create([
        'business_id' => $business->getKey(),
        'document_type' => StampDutyRule::DOCUMENT_SALES_INVOICE,
        'document_id' => 424242,
        'reference' => null,
        'rule_id' => null,
        'base_amount' => '1000.0000',
        'duty_amount' => '5.0000',
        'status' => StampDutyAssessment::STATUS_REMITTED,
        'period_start' => '2026-11-01',
        'remitted_at' => '2026-12-01 10:00:00',
    ]);
    StampDutyRemittance::query()->create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $cashbox->getKey(),
        'period_start' => '2026-12-01',
        'total_amount' => '25.0000',
        'remitted_by' => $owner->getKey(),
        'remitted_at' => '2026-12-05 10:00:00',
    ]);

    get("/businesses/{$business->getKey()}/stamp-duty-assessments?search=CONTRACT-77&status=pending&document_type=contract&period_start=2026-12-01")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('assessments.total', 1)
            ->where('assessments.data.0.id', (int) $wanted->getKey())
            ->where('remittances.total', 1));

    get("/businesses/{$business->getKey()}/stamp-duty-assessments/{$wanted->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('assessment.rule.id', (int) $rule->getKey())
            ->where('assessment.rule.amount', '25.0000')
            ->where('assessment.document_url', null));
});

it('filters and paginates e-invoice submissions and links the source document', function (): void {
    [$business] = batchBBusiness();

    $wanted = EinvoiceSubmission::query()->create([
        'business_id' => $business->getKey(),
        'document_type' => EinvoiceSubmission::DOCUMENT_SALES_INVOICE,
        'document_id' => 515151,
        'channel' => EinvoiceSubmission::CHANNEL_B2B,
        'idempotency_key' => 'batch-b-1',
        'status' => EinvoiceSubmission::STATUS_SUBMITTED,
        'submission_uuid' => 'uuid-batch-b-wanted',
        'attempts' => 1,
    ]);
    EinvoiceSubmission::query()->create([
        'business_id' => $business->getKey(),
        'document_type' => EinvoiceSubmission::DOCUMENT_SALES_RETURN,
        'document_id' => 616161,
        'channel' => EinvoiceSubmission::CHANNEL_B2C,
        'idempotency_key' => 'batch-b-2',
        'status' => EinvoiceSubmission::STATUS_CLEARED,
        'submission_uuid' => 'uuid-batch-b-other',
        'attempts' => 1,
    ]);

    get("/businesses/{$business->getKey()}/einvoice-submissions?search=uuid-batch-b-wanted&status=submitted")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('submissions.total', 1)
            ->where('submissions.data.0.id', (int) $wanted->getKey())
            ->where('submissions.data.0.document_url', "/businesses/{$business->getKey()}/sales/invoices/515151")
            ->where('counts.submitted', 1)
            ->where('counts.cleared', 1));
});

it('paginates tax reports, filters by group/basis/kind, lists branches and exports for a chosen branch', function (): void {
    [$business, $owner] = batchBBusiness();
    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = Branch::factory()->create([
        'business_id' => $business->getKey(),
        'name_ar' => 'فرع الفيوم',
        'status' => Branch::STATUS_ACTIVE,
    ]);

    VatReturn::query()->create([
        'business_id' => $business->getKey(),
        'period_start' => '2026-01-01',
        'period_end' => '2026-02-01',
        'status' => VatReturn::STATUS_FILED,
        'output_vat' => '0.0000',
        'input_vat' => '0.0000',
        'net_payable' => '0.0000',
        'breakdown' => [],
        'filed_by' => $owner->getKey(),
        'filed_at' => '2026-02-10 10:00:00',
    ]);
    ReportExport::query()->create([
        'business_id' => $business->getKey(),
        'requested_by' => $owner->getKey(),
        'report_id' => 'tax_form_41',
        'format' => 'csv',
        'params' => [],
        'status' => ReportExport::STATUS_READY,
        'token' => 'batch-b-token',
        'expires_at' => '2026-12-16 12:00:00',
    ]);

    get("/businesses/{$business->getKey()}/tax-reports?group=tax&basis=accrual&kind=runner")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('reports', 3)
            ->where('reports.0.group', 'tax')
            ->where('branches.0.id', (int) $branch->getKey())
            ->where('branches.0.name', 'فرع الفيوم')
            ->where('filedReturns.total', 1)
            ->where('exports.total', 1)
            ->where('exports.data.0.status', 'ready'));

    get("/businesses/{$business->getKey()}/tax-reports?kind=link")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('reports', 0));

    // The branch chosen in the picker reaches the export flow.
    $response = postJson("/businesses/{$business->getKey()}/reports/tax_vat_return/exports", [
        'format' => 'csv',
        'from' => '2026-01-01',
        'to' => '2026-01-31',
        'branch_id' => (int) $branch->getKey(),
    ]);
    $response->assertSuccessful();

    $export = ReportExport::query()
        ->where('business_id', $business->getKey())
        ->where('report_id', 'tax_vat_return')
        ->latest('id')
        ->firstOrFail();
    expect((int) ($export->params['branch_id'] ?? 0))->toBe((int) $branch->getKey());
});
