<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Tax\Models\StampDutyAssessment;
use App\Modules\Tax\Models\StampDutyRemittance;
use App\Modules\Tax\Models\StampDutyRule;
use App\Modules\Tax\Services\StampDutyService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with the chart, the mappings, fiscal periods for
 * 2026, a priced standard-tax product with stock, a warehouse
 * and a customer. The pinned now is 2026-12-02, so the
 * assessments land in the month starting 2026-12-01. Posting
 * a draft with a quantity of 200 at 10.0000 + 14% VAT gives a
 * total of 2280.0000 (subtotal 2000, tax 280).
 *
 * @return array{0: Business, 1: User, 2: Product, 3: Unit, 4: Warehouse, 5: Customer, 6: CashAccount}
 */
function stdBusiness(): array
{
    [$product, $piece, $carton] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['tax_class' => 'standard', 'barcode' => '6221234567890']);

    TaxRate::create([
        'business_id' => $business->getKey(),
        'name' => 'ضريبة 14%',
        'rate' => '14',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
    ]);

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '1000.000',
        'unit_cost' => '6.0000',
    ], $owner);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    // Funded: the remittance is cash OUT and the account
    // refuses a negative balance by default.
    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'currency' => 'EGP',
        'opening_balance' => '100000.0000',
    ]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox];
}

function stdRule(Business $business, string $documentType, string $calculation, ?string $amount, ?string $rate, string $from, ?string $to = null, string $minimum = '0.0000', ?string $maximum = null): StampDutyRule
{
    return StampDutyRule::query()->create([
        'business_id' => $business->getKey(),
        'document_type' => $documentType,
        'calculation' => $calculation,
        'amount' => $amount,
        'rate' => $rate,
        'effective_from' => $from,
        'effective_to' => $to,
        'minimum_amount' => $minimum,
        'maximum_amount' => $maximum,
        'is_active' => true,
    ]);
}

function stdAccount(Business $business, string $role): ChartOfAccount
{
    return AccountMappingResolver::accountFor($business, $role) ?? throw new RuntimeException("No account for role {$role}");
}

/**
 * Posts a draft sales invoice (quantity $qty at 10.0000 +
 * 14% VAT) through the checkout endpoint — the route the
 * F13.3 assessment hook lives on.
 */
function stdPostInvoice(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, string $qty = '200'): SalesInvoice
{
    post("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $unit->getKey(),
            'unit_quantity' => $qty,
        ]],
    ])->assertRedirect();

    $draftId = (int) SalesInvoice::query()->orderByDesc('id')->firstOrFail()->getKey();

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertRedirect();

    return SalesInvoice::query()->findOrFail($draftId);
}

/**
 * @return list<array{code: string, side: string, amount: string}>
 */
function stdJournalLines(Business $business, string $sourceType, int $sourceId): array
{
    $entry = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', $sourceType)
        ->where('source_id', $sourceId)
        ->where('status', 'posted')
        ->firstOrFail();

    return JournalEntryLine::query()
        ->where('journal_entry_id', $entry->getKey())
        ->join('chart_of_accounts', 'chart_of_accounts.id', '=', 'journal_entry_lines.gl_account_id')
        ->orderBy('journal_entry_lines.id')
        ->toBase()
        ->get(['chart_of_accounts.code as code', 'journal_entry_lines.base_debit', 'journal_entry_lines.base_credit'])
        ->map(fn ($line): array => [
            'code' => (string) $line->code,
            'side' => ((float) $line->base_debit) > 0 ? 'debit' : 'credit',
            // The base query returns raw SQLite values ('5'),
            // not the model's decimal:4 casts ('5.0000').
            'amount' => (string) BigDecimal::of((string) ((float) $line->base_debit > 0 ? $line->base_debit : $line->base_credit))->toScale(4),
        ])
        ->all();
}

function stdPayable(Business $business): string
{
    return (string) app(StampDutyService::class)->payableBalance($business)->toScale(4);
}

it('assesses a fixed duty on a posted sales invoice (E13.4)', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox] = stdBusiness();

    stdRule($business, 'sales_invoice', 'fixed', '5.0000', null, '2026-01-01');

    $invoice = stdPostInvoice($business, $warehouse, $customer, $product, $piece);

    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->total_amount)->toBe('2280.0000');

    $assessment = StampDutyAssessment::query()
        ->where('business_id', $business->getKey())
        ->where('document_type', 'sales_invoice')
        ->where('document_id', $invoice->getKey())
        ->firstOrFail();

    expect($assessment->base_amount)->toBe('2280.0000')
        ->and($assessment->duty_amount)->toBe('5.0000')
        ->and($assessment->status)->toBe(StampDutyAssessment::STATUS_PENDING)
        ->and($assessment->period_start->format('Y-m-d'))->toBe('2026-12-01');

    // Dr stamp duty expense 5 / Cr stamp duty payable 5.
    expect(stdJournalLines($business, 'stamp_duty', (int) $assessment->getKey()))->toBe([
        ['code' => '5520', 'side' => 'debit', 'amount' => '5.0000'],
        ['code' => '2430', 'side' => 'credit', 'amount' => '5.0000'],
    ]);

    expect(stdPayable($business))->toBe('5.0000');
});

it('assesses a percentage duty with a minimum and a cap (E13.4)', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox] = stdBusiness();

    // 0.3% of the document value, no duty below 1000, capped at 50.
    stdRule($business, 'sales_invoice', 'percentage', null, '0.30', '2026-01-01', null, '1000.0000', '50.0000');

    // A small invoice (2 × 10 + 14% = 22.80) is below the minimum.
    $small = stdPostInvoice($business, $warehouse, $customer, $product, $piece, '2');

    expect(StampDutyAssessment::query()->where('business_id', $business->getKey())->count())->toBe(0);

    // The large invoice (2280) is dutiable: 2280 × 0.3% = 6.84.
    $large = stdPostInvoice($business, $warehouse, $customer, $product, $piece, '200');

    $assessment = StampDutyAssessment::query()
        ->where('business_id', $business->getKey())
        ->where('document_id', $large->getKey())
        ->firstOrFail();

    expect($assessment->base_amount)->toBe('2280.0000')
        ->and($assessment->duty_amount)->toBe('6.8400');

    // The cap: a rule at 10% would charge 228 but caps at 50.
    StampDutyRule::query()->where('business_id', $business->getKey())->update(['is_active' => false]);
    stdRule($business, 'sales_invoice', 'percentage', null, '10.00', '2026-01-01', null, '0.0000', '50.0000');

    $capped = stdPostInvoice($business, $warehouse, $customer, $product, $piece, '200');

    $cappedAssessment = StampDutyAssessment::query()
        ->where('business_id', $business->getKey())
        ->where('document_id', $capped->getKey())
        ->firstOrFail();

    expect($cappedAssessment->duty_amount)->toBe('50.0000');
});

it('posts normally with no rule in force (E13.4)', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox] = stdBusiness();

    $invoice = stdPostInvoice($business, $warehouse, $customer, $product, $piece);

    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and(StampDutyAssessment::query()->where('business_id', $business->getKey())->count())->toBe(0)
        ->and(stdPayable($business))->toBe('0.0000');
});

it('reverses the assessment when the invoice is cancelled (E13.4)', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox] = stdBusiness();

    stdRule($business, 'sales_invoice', 'fixed', '5.0000', null, '2026-01-01');

    $invoice = stdPostInvoice($business, $warehouse, $customer, $product, $piece);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/cancel", [
        'cancel_reason' => 'Wrong customer',
    ])->assertOk();

    $assessment = StampDutyAssessment::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();

    expect($assessment->status)->toBe(StampDutyAssessment::STATUS_REVERSED)
        ->and(stdPayable($business))->toBe('0.0000');

    // The reversal journal flips the lines.
    expect(stdJournalLines($business, 'stamp_duty_reversal', (int) $assessment->getKey()))->toBe([
        ['code' => '2430', 'side' => 'debit', 'amount' => '5.0000'],
        ['code' => '5520', 'side' => 'credit', 'amount' => '5.0000'],
    ]);
});

it('assesses a contract manually and remits the month (E13.4)', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox] = stdBusiness();

    $rule = stdRule($business, 'contract', 'percentage', null, '0.30', '2026-01-01');

    post("/businesses/{$business->getKey()}/stamp-duty-assessments", [
        'rule_id' => $rule->getKey(),
        'document_type' => 'contract',
        'base_amount' => '10000.0000',
        'reference' => 'CTR-2026-001',
    ])->assertRedirect();

    $assessment = StampDutyAssessment::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();

    expect($assessment->duty_amount)->toBe('30.0000')
        ->and($assessment->reference)->toBe('CTR-2026-001')
        ->and($assessment->document_id)->toBeNull()
        ->and(stdPayable($business))->toBe('30.0000');

    post("/businesses/{$business->getKey()}/stamp-duty-assessments/remit", [
        'period_start' => '2026-12-01',
        'cash_account_id' => $cashbox->getKey(),
    ])->assertRedirect();

    expect($assessment->fresh()->status)->toBe(StampDutyAssessment::STATUS_REMITTED)
        ->and(stdPayable($business))->toBe('0.0000');

    $remittance = StampDutyRemittance::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();

    expect($remittance->total_amount)->toBe('30.0000');

    // Dr stamp duty payable 30 / Cr cash 30.
    expect(stdJournalLines($business, 'stamp_duty_remittance', (int) $remittance->getKey()))->toBe([
        ['code' => '2430', 'side' => 'debit', 'amount' => '30.0000'],
        ['code' => '1110', 'side' => 'credit', 'amount' => '30.0000'],
    ]);

    // The remittance is a cash OUT of the cashbox.
    $movement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('movement_type', 'stamp_duty_remittance')
        ->firstOrFail();

    expect((string) $movement->signed_amount)->toBe('-30.0000');
});

it('refuses a remittance with nothing pending and a rule mismatch (E13.4)', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox] = stdBusiness();

    postJson("/businesses/{$business->getKey()}/stamp-duty-assessments/remit", [
        'period_start' => '2026-12-01',
        'cash_account_id' => $cashbox->getKey(),
    ])->assertStatus(422);

    $contractRule = stdRule($business, 'contract', 'fixed', '5.0000', null, '2026-01-01');

    // A contract rule cannot assess a receipt.
    postJson("/businesses/{$business->getKey()}/stamp-duty-assessments", [
        'rule_id' => $contractRule->getKey(),
        'document_type' => 'receipt',
        'base_amount' => '1000.0000',
    ])->assertStatus(422);
});

it('refuses the cashier on the stamp duty pages (E13.4)', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox] = stdBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/stamp-duty-assessments")->assertForbidden();
    get("/businesses/{$business->getKey()}/stamp-duty-rules")->assertForbidden();
});
