<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\CreateManualJournalAction;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\ReverseJournalEntryAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\FinancialStatementService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse as InventoryWarehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    // Fixture day: Tue 2026-12-01 for the pre-period sale,
    // Wed 2026-12-02 for the period under test.
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

test('trial balance debits equal credits with exact figures and drill-down (E11.1)', function (): void {
    [$business, $owner] = fstSetup();
    actingAs($owner);

    $rows = fstReport($business, 'trial_balance', '2026-12-02', '2026-12-02')['rows'];

    // Opening (Dec 1 sale): cashbox Dr 20, revenue Cr 20, COGS Dr 12, inventory Cr 12.
    $cashbox = fstRow($rows, '1110');
    expect($cashbox['opening_debit'])->toBe('20.0000')
        ->and($cashbox['debit'])->toBe('1080.0000')
        ->and($cashbox['credit'])->toBe('100.0000')
        ->and($cashbox['closing_debit'])->toBe('1000.0000')
        ->and($cashbox['url'])->toContain('general_ledger')
        ->and($cashbox['url'])->toContain('account_id=');

    $revenue = fstRow($rows, '4100');
    expect($revenue['opening_credit'])->toBe('20.0000')
        ->and($revenue['credit'])->toBe('80.0000')
        ->and($revenue['closing_credit'])->toBe('100.0000');

    // Receivables had activity but close at zero — the row stays.
    $receivables = fstRow($rows, '1210');
    expect($receivables['debit'])->toBe('80.0000')
        ->and($receivables['credit'])->toBe('80.0000')
        ->and($receivables['closing_debit'])->toBe('0.0000')
        ->and($receivables['closing_credit'])->toBe('0.0000');

    $totals = fstReport($business, 'trial_balance', '2026-12-02', '2026-12-02')['totals'];
    expect($totals['opening_debit'])->toBe('32.0000')
        ->and($totals['opening_credit'])->toBe('32.0000')
        ->and($totals['debit'])->toBe('1858.0000')
        ->and($totals['credit'])->toBe('1858.0000')
        ->and($totals['closing_debit'])->toBe('1710.0000')
        ->and($totals['closing_credit'])->toBe('1710.0000');
});

test('general ledger shows lines in order with running balance and source links', function (): void {
    [$business, $owner] = fstSetup();
    actingAs($owner);

    // The filter takes a GL account id, not the cash account id.
    $glAccount = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '1110')
        ->firstOrFail();

    $report = fstReport($business, 'general_ledger', '2026-12-02', '2026-12-02', ['account_id' => $glAccount->getKey()]);
    $rows = $report['rows'];

    // Opening row first, then the period lines in entry order.
    expect($rows[0]['name'])->toBe('رصيد أول المدة')
        ->and($rows[0]['balance'])->toBe('20.0000')
        ->and($report['totals']['debit'])->toBe('1080.0000')
        ->and($report['totals']['credit'])->toBe('100.0000');

    $last = $rows[count($rows) - 1];
    expect($last['balance'])->toBe('1000.0000');

    // Every line carries a source link (journal or document).
    foreach (array_slice($rows, 1) as $row) {
        expect($row['url'] ?? '')->toContain('/businesses/'.$business->getKey().'/');
    }

    // The drill-down sums equal the trial-balance figures.
    $debits = collect($rows)->whereNotNull('debit')->sum(fn (array $r): float => (float) $r['debit']);
    expect($debits)->toBe(1080.0);
});

test('income statement and balance sheet reconcile with the GL (E11.2)', function (): void {
    [$business, $owner] = fstSetup();
    actingAs($owner);

    $income = fstReport($business, 'income_statement', '2026-12-02', '2026-12-02')['rows'];
    expect(fstRow($income, '4100')['amount'])->toBe('80.0000')
        ->and(fstRow($income, '5100')['amount'])->toBe('48.0000')
        ->and(fstRow($income, '5210')['amount'])->toBe('500.0000');
    $netIncome = collect($income)->firstWhere('name', 'صافي الربح');
    expect($netIncome['amount'])->toBe('-468.0000');

    $sheet = fstReport($business, 'balance_sheet', '2026-12-02', '2026-12-02')['rows'];
    $totalAssets = collect($sheet)->firstWhere('name', 'إجمالي الأصول');
    $totalLiabEquity = collect($sheet)->firstWhere('name', 'إجمالي الالتزامات وحقوق الملكية');
    expect($totalAssets['amount'])->toBe('990.0000')
        ->and($totalLiabEquity['amount'])->toBe('990.0000');

    $cumulative = collect($sheet)->firstWhere('name', 'صافي الربح (تراكمي)');
    expect($cumulative['amount'])->toBe('-460.0000');
});

test('cash flow classifies by counterpart and ties to cash balances (E11.2)', function (): void {
    [$business, $owner, $cashbox, $bank] = fstSetup();
    actingAs($owner);

    $flow = fstReport($business, 'cash_flow', '2026-12-02', '2026-12-02')['rows'];

    // Operating: cash sale +80, instapay receipt +50.
    $operating = fstTotalRow($flow, 'أنشطة التشغيل');
    expect($operating['amount'])->toBe('130.0000');
    // Financing: capital +1000, drawing −100.
    $financing = fstTotalRow($flow, 'أنشطة التمويل');
    expect($financing['amount'])->toBe('900.0000');
    // Investing: nothing in this fixture.
    $investing = fstTotalRow($flow, 'أنشطة الاستثمار');
    expect($investing['amount'])->toBe('0.0000');

    $netChange = fstTotalRow($flow, 'صافي التغير في النقدية');
    $opening = fstTotalRow($flow, 'نقدية أول المدة');
    $closing = fstTotalRow($flow, 'نقدية آخر المدة');
    expect($netChange['amount'])->toBe('1030.0000')
        ->and($opening['amount'])->toBe('20.0000')
        ->and($closing['amount'])->toBe('1050.0000');

    // Closing cash ties to the cash-account balances.
    $movementTotal = BigDecimal::of(CashAccountMovement::balanceFor($cashbox))
        ->plus(BigDecimal::of(CashAccountMovement::balanceFor($bank)));
    expect((string) $movementTotal->toScale(4))->toBe('1050.0000');
});

test('period boundaries follow Cairo days (E11.2)', function (): void {
    [$business, $owner] = fstSetup();

    // 23:30 Cairo on Dec 2 counts; 00:30 Cairo on Dec 3 does not.
    CarbonImmutable::setTestNow('2026-12-02 21:30:00'); // 23:30 Cairo
    fstCashSale($business, $owner, '1');
    CarbonImmutable::setTestNow('2026-12-02 22:30:00'); // 00:30 Cairo, Dec 3
    fstCashSale($business, $owner, '1');

    actingAs($owner);
    $rows = fstReport($business, 'trial_balance', '2026-12-02', '2026-12-02')['rows'];
    expect(fstRow($rows, '1110')['debit'])->toBe('1090.0000');

    $next = fstReport($business, 'trial_balance', '2026-12-03', '2026-12-03')['rows'];
    expect(fstRow($next, '1110')['debit'])->toBe('10.0000');
});

test('branch filter narrows statements to that branch', function (): void {
    [$business, $owner] = fstSetup();
    $branchB = createBranch(['business_id' => $business->getKey()]);

    // An expense of 10 on branch B (a checkout on branch B
    // would hit the known F8.3 per-branch PAY numbering
    // collision, so the branch filter is proven with an
    // expense instead).
    actingAs($owner);
    $category = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '5210')
        ->firstOrFail();
    post("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => $category->getKey(),
        'total_amount' => '10.0000',
        'tax_amount' => '0.0000',
        'incurred_at' => '2026-12-02',
        'branch_id' => (int) $branchB->getKey(),
    ])->assertRedirect();

    $branchA = $business->branches()->firstOrFail();
    $rowsA = fstReport($business, 'trial_balance', '2026-12-02', '2026-12-02', ['branch_id' => (int) $branchA->getKey()])['rows'];
    $rowsB = fstReport($business, 'trial_balance', '2026-12-02', '2026-12-02', ['branch_id' => (int) $branchB->getKey()])['rows'];
    $rowsAll = fstReport($business, 'trial_balance', '2026-12-02', '2026-12-02')['rows'];

    // The fixture's 500 expense, drawing and capital injection
    // carry no branch (head office), so they are in the
    // unfiltered view only — branch A shows just its own sale
    // (D8), branch B shows only its own 10 expense.
    expect(fstRow($rowsA, '1110')['debit'])->toBe('80.0000')
        ->and(fstFindRow($rowsA, '5210'))->toBeNull()
        ->and(fstFindRow($rowsB, '1110'))->toBeNull()
        ->and(fstRow($rowsB, '5210')['debit'])->toBe('10.0000')
        ->and(fstRow($rowsAll, '1110')['debit'])->toBe('1080.0000')
        ->and(fstRow($rowsAll, '5210')['debit'])->toBe('510.0000');
});

test('statements are hidden without sales.view_profit', function (): void {
    [$business, $owner, $cashbox, $bank, $cashier] = fstSetup();

    actingAs($cashier);
    /** @var list<array<string, mixed>> $index */
    $index = getJson("/businesses/{$business->getKey()}/reports")->assertOk()->json('reports');
    $ids = collect($index)->pluck('id')->all();
    foreach (['trial_balance', 'general_ledger', 'income_statement', 'balance_sheet', 'cash_flow'] as $id) {
        expect($ids)->not->toContain($id);
    }
    getJson("/businesses/{$business->getKey()}/reports/trial_balance?from=2026-12-02&to=2026-12-02")->assertForbidden();

    actingAs($owner);
    getJson("/businesses/{$business->getKey()}/reports/trial_balance?from=2026-12-02&to=2026-12-02")->assertOk();
});

/**
 * Run one statement as JSON and return its `report` payload.
 *
 * @param  array<string, mixed>  $extra
 * @return array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, totals: array<string, string>, note: string|null}
 */
function fstReport(Business $business, string $report, string $from, string $to, array $extra = []): array
{
    $query = http_build_query(array_merge(['from' => $from, 'to' => $to], $extra));

    return getJson("/businesses/{$business->getKey()}/reports/{$report}?{$query}")
        ->assertOk()
        ->json('report');
}

/**
 * Find a trial-balance / income-statement row by GL code.
 *
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, mixed>
 */
function fstRow(array $rows, string $code): array
{
    foreach ($rows as $row) {
        if (str_starts_with((string) ($row['name'] ?? ''), $code.' —')) {
            return $row;
        }
    }

    throw new RuntimeException("No row for account {$code}");
}

/**
 * Find a `kind: 'total'` row by label (section rows share the label).
 *
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, mixed>
 */
function fstTotalRow(array $rows, string $label): array
{
    foreach ($rows as $row) {
        if (($row['kind'] ?? '') === 'total' && ($row['name'] ?? '') === $label) {
            return $row;
        }
    }

    throw new RuntimeException("No total row for {$label}");
}

/**
 * Find a row by GL code, or null when the account has no row.
 *
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, mixed>|null
 */
function fstFindRow(array $rows, string $code): ?array
{
    foreach ($rows as $row) {
        if (str_starts_with((string) ($row['name'] ?? ''), $code.' —')) {
            return $row;
        }
    }

    return null;
}

/**
 * Fixture: Dec 1 cash sale (2 × 10 = 20, pre-period), then on
 * Dec 2 a cash sale (8 × 10 = 80), an instapay receipt (50),
 * an accrued expense (500, category 5210), an owner drawing
 * (100) and a capital injection (1000). Cash accounts open
 * at zero so every figure is journal-driven.
 *
 * @return array{0: Business, 1: User, 2: CashAccount, 3: CashAccount, 4: User}
 */
function fstSetup(): array
{
    [$p1, $piece] = conversionProduct();
    $business = $p1->business;
    $owner = auth()->user();

    $p1->update(['tax_class' => 'exempt']);

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $p1->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = InventoryWarehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '0.0000',
    ]);
    $bank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'opening_balance' => '0.0000',
    ]);

    $cashier = User::factory()->create();
    addMemberWithRole($cashier, $business, 'cashier');

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p1->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل القوائم',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);

    // Pre-period sale (Dec 1): 2 pieces = 20.0000.
    CarbonImmutable::setTestNow('2026-12-01 12:00:00');
    fstCashSale($business, $owner, '2');
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');

    // Period sale: 8 pieces = 80.0000, paid into the cashbox.
    fstCashSale($business, $owner, '8');

    // Instapay receipt 50.0000, unallocated (customer advance).
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'instapay')
        ->firstOrFail();
    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => '50.0000',
        'branch_id' => (int) $branch->getKey(),
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $bank->getKey(),
        'amount' => '50.0000',
        'external_reference' => 'FST-RCPT-1',
    ]], [], 'fst-advance-1', $owner);

    // Accrued expense 500.0000 (category 5210, incurred Dec 2).
    actingAs($owner);
    $category = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '5210')
        ->firstOrFail();
    post("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => $category->getKey(),
        'total_amount' => '500.0000',
        'tax_amount' => '0.0000',
        'incurred_at' => '2026-12-02',
    ])->assertRedirect();

    // Owner drawing 100.0000 from the cashbox.
    fstOwnerTransaction($business, $owner, $cashbox, 'owner_drawing', '3200', '100.0000');

    // Capital injection 1000.0000 into the cashbox.
    fstOwnerTransaction($business, $owner, $cashbox, 'capital_injection', '3100', '1000.0000');

    return [$business, $owner, $cashbox, $bank, $cashier];
}

/** A cash sale of $quantity pieces, paid into the cashbox. */
function fstCashSale(Business $business, User $owner, string $quantity): SalesInvoice
{
    $warehouse = InventoryWarehouse::query()->where('business_id', $business->getKey())->firstOrFail();
    $customer = Customer::query()->where('business_id', $business->getKey())->firstOrFail();
    $product = Product::query()->where('business_id', $business->getKey())->firstOrFail();
    $piece = Unit::query()->where('business_id', $business->getKey())->firstOrFail();
    $cashbox = CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_CASHBOX)->firstOrFail();

    $invoiceId = fstDraft($business, $warehouse, $customer, $product, $piece, $quantity);

    actingAs($owner);
    $invoice = SalesInvoice::query()->findOrFail($invoiceId);
    $cashMethod = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) $cashMethod->getKey(),
            'cash_account_id' => (int) $cashbox->getKey(),
            'amount' => (string) $invoice->total_amount,
        ]],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

function fstDraft(Business $business, InventoryWarehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'branch_id' => (int) $warehouse->branch_id,
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => $quantity,
        ]],
    ]);
    $response->assertCreated();

    return (int) $response->json('invoice.id');
}

function fstOwnerTransaction(Business $business, User $user, CashAccount $account, string $kind, string $code, string $amount): void
{
    actingAs($user);
    $gl = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();

    post("/businesses/{$business->getKey()}/owner-transactions", [
        'kind' => $kind,
        'cash_account_id' => $account->getKey(),
        'gl_account_id' => $gl->getKey(),
        'amount' => $amount,
        'occurred_at' => '2026-12-02',
    ])->assertRedirect();
}

test('keeps a reversed manual journal in its original reporting month, with the correction in the next', function (int $day): void {
    [$business, $owner] = fstSetup();
    $cash = AccountMappingResolver::accountFor($business, 'cashbox');
    $sales = AccountMappingResolver::accountFor($business, 'sales');
    $at = CarbonImmutable::parse(sprintf('2026-10-%02d 12:00:00', $day));
    CarbonImmutable::setTestNow($at);
    $original = app(CreateManualJournalAction::class)($business, $at, (string) $business->base_currency, '1', null, [
        ['gl_account_id' => (int) $cash->getKey(), 'debit' => '50', 'credit' => '0'],
        ['gl_account_id' => (int) $sales->getKey(), 'debit' => '0', 'credit' => '50'],
    ], $owner);
    CarbonImmutable::setTestNow('2026-11-11 12:00:00');
    $reversal = app(ReverseJournalEntryAction::class)($original, CarbonImmutable::now(), $owner);
    $service = app(FinancialStatementService::class);
    $report = fn (string $from, string $to): array => $service->trialBalance($business, CarbonImmutable::parse($from), CarbonImmutable::parse($to), null, $from, $to);
    $octRows = $report('2026-10-01', '2026-11-01')['rows'];
    $novRows = $report('2026-11-01', '2026-12-01')['rows'];
    $ledger = $service->generalLedger($business, CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-12-01'), null, (int) $cash->getKey());

    $oct = fstFindRow($octRows, $cash->code);
    $nov = fstFindRow($novRows, $cash->code);

    expect($oct)->not->toBeNull()->and($nov)->not->toBeNull()
        ->and($oct['debit'])->toBe('50.0000')->and($oct['closing_debit'])->toBe('50.0000')
        ->and($nov['opening_debit'])->toBe('50.0000')->and($nov['credit'])->toBe('50.0000')
        ->and($nov['closing_debit'])->toBe('0.0000')->and($nov['closing_credit'])->toBe('0.0000')
        ->and(array_column($ledger['rows'], 'balance'))->toBe(['0.0000', '50.0000', '0.0000'])
        ->and(array_column($ledger['rows'], 'entry'))->toBe([null, $original->document_number, $reversal->document_number])
        ->and($reversal->source_id)->toBe($original->id);
})->with([1, 4, 5, 15, 30]);
