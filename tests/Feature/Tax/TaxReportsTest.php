<?php

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoiceLine;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Tax\Models\StampDutyAssessment;
use App\Modules\Tax\Models\WithholdingRule;
use App\Modules\Tax\Services\TaxReportService;
use App\Modules\Tax\Services\VatReturnService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User} */
function txrBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2027, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'currency' => 'EGP',
        'opening_balance' => '100000.0000',
    ]);

    $business->settings()->firstOrFail()->update(['vat_enabled' => true]);

    TaxRate::query()->create([
        'business_id' => $business->getKey(),
        'name' => 'VAT 14%',
        'rate' => '14.00',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => true,
    ]);

    return [$business, $owner];
}

function txrAccount(Business $business, string $role): ChartOfAccount
{
    return AccountMappingResolver::accountFor($business, $role) ?? throw new RuntimeException("No account for role {$role}");
}

/**
 * @param  list<array{gl_account_id: int, debit: string, credit: string}>  $lines
 */
function txrPost(Business $business, User $actor, string $sourceType, int $sourceId, string $number, CarbonImmutable $at, array $lines): void
{
    app(PostingService::class)->post(
        $business,
        $sourceType,
        $sourceId,
        $number,
        'EGP',
        '1',
        $at,
        $lines,
        null,
        $actor,
    );
}

function txrSalesInvoice(Business $business, User $owner, Customer $customer, string $net, string $tax, string $number, ?string $taxClass, string $taxClassOfProduct = 'standard'): SalesInvoice
{
    $total = (string) ((float) $net + (float) $tax);

    $invoice = SalesInvoice::factory()->create([
        'business_id' => $business->getKey(),
        'customer_id' => $customer->getKey(),
        'document_number' => $number,
        'status' => SalesInvoice::STATUS_POSTED,
        'subtotal_amount' => $net,
        'tax_amount' => $tax,
        'total_amount' => $total,
        'posted_at' => '2026-12-01 10:00:00',
    ]);

    $product = createProduct(['business_id' => $business->getKey(), 'tax_class' => $taxClassOfProduct]);
    $unit = createUnit(['business_id' => $business->getKey()]);
    assignUnit($product, $unit);

    SalesInvoiceLine::factory()->create([
        'sales_invoice_id' => $invoice->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'tax_amount' => $tax,
        'tax_class' => $taxClass,
        'line_total' => $total,
    ]);

    $lines = [
        ['gl_account_id' => (int) txrAccount($business, 'receivables')->getKey(), 'debit' => $total, 'credit' => '0'],
        ['gl_account_id' => (int) txrAccount($business, 'sales')->getKey(), 'debit' => '0', 'credit' => $net],
    ];

    if (BigDecimal::of($tax)->isPositive()) {
        $lines[] = ['gl_account_id' => (int) txrAccount($business, 'vat_output')->getKey(), 'debit' => '0', 'credit' => $tax];
    }

    txrPost($business, $owner, 'sales_invoice', (int) $invoice->getKey(), $number, CarbonImmutable::parse('2026-12-01 10:00:00'), $lines);

    return $invoice;
}

function txrRule(Business $business, string $category, string $rate, string $from): WithholdingRule
{
    return WithholdingRule::query()->create([
        'business_id' => $business->getKey(),
        'category' => $category,
        'rate' => $rate,
        'effective_from' => $from,
        'effective_to' => null,
        'minimum_amount' => '300.0000',
        'is_active' => true,
    ]);
}

function txrPurchaseInvoice(Business $business, User $owner, Supplier $supplier, string $net, string $tax, string $number): PurchaseInvoice
{
    $total = (string) ((float) $net + (float) $tax);

    $invoice = PurchaseInvoice::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'document_number' => $number,
        'status' => PurchaseInvoice::STATUS_POSTED,
        'total_amount' => $total,
        'currency' => 'EGP',
        'posted_at' => '2026-12-01 10:00:00',
    ]);

    $product = createProduct(['business_id' => $business->getKey()]);
    $unit = createUnit(['business_id' => $business->getKey()]);
    assignUnit($product, $unit);

    PurchaseInvoiceLine::factory()->create([
        'purchase_invoice_id' => $invoice->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'tax_amount' => $tax,
        'tax_class' => 'standard',
        'line_total' => $total,
    ]);

    $lines = [
        ['gl_account_id' => (int) txrAccount($business, 'inventory')->getKey(), 'debit' => $net, 'credit' => '0'],
        ['gl_account_id' => (int) txrAccount($business, 'payables')->getKey(), 'debit' => '0', 'credit' => $total],
    ];

    if (BigDecimal::of($tax)->isPositive()) {
        $lines[] = ['gl_account_id' => (int) txrAccount($business, 'vat_input')->getKey(), 'debit' => $tax, 'credit' => '0'];
    }

    txrPost($business, $owner, 'purchase_invoice', (int) $invoice->getKey(), $number, CarbonImmutable::parse('2026-12-01 10:00:00'), $lines);

    return $invoice;
}

/** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
function txrMonth(): array
{
    return [CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2027-01-01')];
}

it('breaks the VAT return down by tax class', function (): void {
    [$business, $owner] = txrBusiness();
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    txrSalesInvoice($business, $owner, $customer, '1000.0000', '140.0000', 'INV-1', 'standard');
    txrSalesInvoice($business, $owner, $customer, '500.0000', '0.0000', 'INV-2', 'exempt');

    [$start, $end] = txrMonth();
    $computed = app(VatReturnService::class)->compute($business, $start, $end);

    // The return itself is unchanged by the breakdown.
    expect($computed['output']['total'])->toBe('140.0000');

    $breakdown = $computed['class_breakdown'];
    expect($breakdown['estimated'])->toBeFalse();
    expect($breakdown['estimated_lines'])->toBe(0);
    expect($breakdown['output']['standard']['net'])->toBe('1000.0000');
    expect($breakdown['output']['standard']['tax'])->toBe('140.0000');
    expect($breakdown['output']['exempt']['net'])->toBe('500.0000');
    expect($breakdown['output']['exempt']['tax'])->toBe('0.0000');
    expect($breakdown['output']['zero_rated']['net'])->toBe('0.0000');
});

it('flags the breakdown estimated when a line has no snapshot', function (): void {
    [$business, $owner] = txrBusiness();
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    // An old line: no snapshot. The product's CURRENT class is
    // standard, so the net is derived as standard — and the
    // breakdown says so.
    txrSalesInvoice($business, $owner, $customer, '1000.0000', '140.0000', 'INV-1', null, 'standard');

    [$start, $end] = txrMonth();
    $computed = app(VatReturnService::class)->compute($business, $start, $end);

    $breakdown = $computed['class_breakdown'];
    expect($breakdown['estimated'])->toBeTrue();
    expect($breakdown['estimated_lines'])->toBe(1);
    expect($breakdown['output']['standard']['net'])->toBe('1000.0000');
});

it('exports the VAT return with the same net payable as the computed return', function (): void {
    [$business, $owner] = txrBusiness();
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    txrSalesInvoice($business, $owner, $customer, '1000.0000', '140.0000', 'INV-1', 'standard');

    [$start, $end] = txrMonth();
    $computed = app(VatReturnService::class)->compute($business, $start, $end);
    $report = app(TaxReportService::class)->vatReturn($business, $start, $end);

    expect($report['totals']['net_payable'])->toBe($computed['net_payable']);
    expect($report['totals']['output_tax'])->toBe('140.0000');

    $classes = array_values(array_filter(
        $report['rows'],
        fn (array $row): bool => $row['section'] === 'class_breakdown' && $row['source'] === 'output' && $row['label'] === 'standard',
    ));
    expect($classes)->toHaveCount(1);
    expect($classes[0]['net'])->toBe('1000.0000');
});

it('exports the Form 41 data for the quarter', function (): void {
    [$business, $owner] = txrBusiness();
    $rule = txrRule($business, WithholdingRule::CATEGORY_SUPPLIES, '1.00', '2026-01-01');
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey(), 'name' => 'المورد الأول', 'tax_id' => '111222333']);
    $invoice = txrPurchaseInvoice($business, $owner, $supplier, '1000.0000', '140.0000', 'PINV-1');

    $cashbox = CashAccount::query()->where('business_id', $business->getKey())->firstOrFail();
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();

    app(RecordPaymentAction::class)(
        $business,
        [
            'payment_type' => Payment::TYPE_PAYMENT,
            'party_type' => 'supplier',
            'party_id' => $supplier->getKey(),
            'payment_date' => '2026-12-01',
            'total_amount' => '1140.0000',
            'currency' => 'EGP',
        ],
        [['payment_method_id' => $method->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '1140.0000']],
        [['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '1140.0000']],
        (string) Str::uuid(),
        $owner,
        ['rule_id' => $rule->getKey()],
    );

    $report = app(TaxReportService::class)->form41(
        $business,
        CarbonImmutable::parse('2026-10-01'),
        CarbonImmutable::parse('2027-01-01'),
    );

    expect($report['rows'])->toHaveCount(1);
    expect($report['rows'][0]['party'])->toBe('المورد الأول');
    expect($report['rows'][0]['tax_id'])->toBe('111222333');
    expect($report['rows'][0]['category'])->toBe(WithholdingRule::CATEGORY_SUPPLIES);
    expect($report['rows'][0]['base_amount'])->toBe('1000.0000');
    expect($report['rows'][0]['rate'])->toBe('1.00');
    expect($report['rows'][0]['withheld_amount'])->toBe('10.0000');
    // The totals are the sum of the rows — the export must
    // match its own source, never a separately computed number.
    expect($report['totals']['total_withheld'])->toBe('10.0000');
    expect($report['totals']['total_base'])->toBe('1000.0000');
});

it('exports the stamp-duty assessments for the month', function (): void {
    [$business] = txrBusiness();

    StampDutyAssessment::query()->create([
        'business_id' => $business->getKey(),
        'document_type' => 'sales_invoice',
        'document_id' => null,
        'reference' => 'INV-1',
        'rule_id' => null,
        'base_amount' => '1000.0000',
        'duty_amount' => '5.0000',
        'status' => StampDutyAssessment::STATUS_PENDING,
        'period_start' => '2026-12-01',
        'journal_entry_id' => null,
        'remitted_at' => null,
    ]);

    [$start, $end] = txrMonth();
    $report = app(TaxReportService::class)->stampDuty($business, $start, $end);

    expect($report['rows'])->toHaveCount(1);
    expect($report['rows'][0]['reference'])->toBe('INV-1');
    expect($report['rows'][0]['base_amount'])->toBe('1000.0000');
    expect($report['rows'][0]['duty_amount'])->toBe('5.0000');
    expect($report['totals']['total_duty'])->toBe('5.0000');
});

it('gates the tax reports page and the export on tax.manage', function (): void {
    [$business, $owner] = txrBusiness();

    // The cashier has reports.view but not tax.manage.
    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/tax-reports")->assertForbidden();

    postJson("/businesses/{$business->getKey()}/reports/tax_form_41/exports", [
        'format' => 'csv',
        'from' => '2026-10-01',
        'to' => '2026-12-02',
    ])->assertForbidden();

    // The accountant has tax.manage (and no reports.view):
    // the page and the export both open.
    $accountant = createUser();
    addMemberWithRole($accountant, $business, 'accountant');
    actingAs($accountant);

    get("/businesses/{$business->getKey()}/tax-reports")->assertOk();

    postJson("/businesses/{$business->getKey()}/reports/tax_form_41/exports", [
        'format' => 'csv',
        'from' => '2026-10-01',
        'to' => '2026-12-02',
    ])->assertOk();
});

it('downloads the Form 41 CSV and the XLSX round-trips', function (): void {
    [$business, $owner] = txrBusiness();
    $rule = txrRule($business, WithholdingRule::CATEGORY_SUPPLIES, '1.00', '2026-01-01');
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey(), 'name' => 'المورد الأول', 'tax_id' => '111222333']);
    $invoice = txrPurchaseInvoice($business, $owner, $supplier, '1000.0000', '140.0000', 'PINV-1');

    $cashbox = CashAccount::query()->where('business_id', $business->getKey())->firstOrFail();
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();

    app(RecordPaymentAction::class)(
        $business,
        [
            'payment_type' => Payment::TYPE_PAYMENT,
            'party_type' => 'supplier',
            'party_id' => $supplier->getKey(),
            'payment_date' => '2026-12-01',
            'total_amount' => '1140.0000',
            'currency' => 'EGP',
        ],
        [['payment_method_id' => $method->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '1140.0000']],
        [['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '1140.0000']],
        (string) Str::uuid(),
        $owner,
        ['rule_id' => $rule->getKey()],
    );

    actingAs($owner);

    $csv = postJson("/businesses/{$business->getKey()}/reports/tax_form_41/exports", [
        'format' => 'csv',
        'from' => '2026-10-01',
        'to' => '2026-12-02',
    ])->assertOk()->json('export');

    $download = get("/businesses/{$business->getKey()}/report-exports/{$csv['id']}/download")->assertOk();
    $csvContent = $download->streamedContent();
    expect($csvContent)->toContain('المورد الأول');
    expect($csvContent)->toContain('10.0000');

    $xlsx = postJson("/businesses/{$business->getKey()}/reports/tax_form_41/exports", [
        'format' => 'xlsx',
        'from' => '2026-10-01',
        'to' => '2026-12-02',
    ])->assertOk()->json('export');

    $xlsxDownload = get("/businesses/{$business->getKey()}/report-exports/{$xlsx['id']}/download")->assertOk();
    $path = '/tmp/txr_form41.xlsx';
    file_put_contents($path, $xlsxDownload->streamedContent());

    $sheet = IOFactory::load($path)->getActiveSheet();
    $partyCell = null;
    foreach ($sheet->getRowIterator() as $row) {
        foreach ($row->getCellIterator() as $cell) {
            if ($cell->getValue() === 'المورد الأول') {
                $partyCell = $cell->getValue();
            }
        }
    }
    expect($partyCell)->toBe('المورد الأول');
});
