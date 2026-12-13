<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Services\DayCloseService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-03 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * The F10.3 fixture. Purchases receive the stock (so the
 * inventory GL ties out), sales are posted today first and
 * only then is inv_old backdated to 2026-11-30.
 *
 * Numbers (period 2026-12-01..2026-12-03):
 * net sales 365.00 (190 + 80 + 114 − 19); unpaid 171.00;
 * cheque settlements 114.00; pre-period collections 100.00;
 * advances 50.00; cash collections 230.00.
 * GL: receivables 171.00, payables 1290.00, inventory
 * 540.00, advances 50.00, cheques 114.00, cashbox 80.00,
 * bank 0.00.
 *
 * @return array<int, mixed>
 */
function rcrBusiness(): array
{
    [$p1, $piece] = conversionProduct();
    $business = $p1->business;
    $owner = auth()->user();

    $p1->update(['tax_class' => 'exempt', 'barcode' => '6221234567890']);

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
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    $category2 = createCategory(['business_id' => $business->getKey()]);
    $p2 = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category2->getKey(),
    ]);
    $p2->update(['tax_class' => 'exempt']);
    $piece2 = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة ب', 'precision' => 0]);
    assignUnit($p2, $piece2, 'base', '1');
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $p2->getKey(),
        'unit_id' => $piece2->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '19.0000',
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

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل المطابقة',
        'phone' => '01001234567',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);

    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'payment_terms_days' => 30,
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);

    // Purchases receive the stock AND post the inventory
    // journal — the GL tie-out needs both halves. They post
    // unpaid here: the supplier payment comes after the
    // receipts, because the bank opens at 0 and refuses an
    // overdraft.
    $pur1 = rcrPurchase($business, $owner, $supplier, $warehouse, $p1, '30', '40');
    rcrPurchase($business, $owner, $supplier, $warehouse, $p2, '20', '12');

    // All four invoices post TODAY first (the F8.6 overdue
    // rule would refuse a checkout once one is overdue),
    // and only then is inv_old backdated to 2026-11-30.
    $invOld = rcrCreditSale($business, $warehouse, $customer, $p1, $piece, '10');
    $invNew = rcrCreditSale($business, $warehouse, $customer, $p2, $piece2, '10');
    $invCash = rcrCashSale($business, $owner, $warehouse, $customer, $p1, $piece, '8', $cashbox);
    $invCheque = rcrCreditSale($business, $warehouse, $customer, $p2, $piece2, '6');

    $invOld->update(['posted_at' => '2026-11-30 12:00:00']);

    rcrReceive($business, $owner, $customer, $invOld, '100.0000', 'rcr-collect-1', $bank, 'instapay', 'RCR-REF-1');
    rcrReceive($business, $owner, $customer, null, '50.0000', 'rcr-advance-1', $bank, 'instapay', 'RCR-REF-2');

    rcrCheque($business, $owner, $customer, $invCheque);
    rcrReturn($business, $invNew, $customer, $warehouse, $p2, $piece2, '1');

    // Now the bank holds 150.00 (100 + 50), so the supplier
    // payment clears without an overdraft.
    rcrPaySupplier($business, $owner, $supplier, $pur1, $bank, '150.0000');

    return [$business, $owner, $cashier, $accountant, $warehouse, $customer, $supplier, $p1, $p2, $cashbox, $bank, $invOld, $invNew, $invCash, $invCheque];
}

/**
 * A minimal business: one product with stock, one customer.
 * For the boundary tests, where the full fixture would
 * pollute the period.
 *
 * @return array<int, mixed>
 */
function rcrMinimalBusiness(): array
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
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p1->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-RCR-1',
        'unit_quantity' => '10.000',
        'unit_cost' => '6.0000',
    ], $owner);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل الحدود',
        'phone' => '01001234568',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);

    return [$business, $owner, $warehouse, $customer, $p1, $piece];
}

/**
 * A draft invoice for the given lines.
 *
 * @param  list<array<string, mixed>>  $lines
 */
function rcrDraft(Business $business, Warehouse $warehouse, Customer $customer, array $lines): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'branch_id' => (int) $warehouse->branch_id,
        'lines' => $lines,
    ]);
    $response->assertCreated();

    return (int) $response->json('invoice.id');
}

/** A credit sale of $quantity pieces (no receipt at sale time). */
function rcrCreditSale(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity): SalesInvoice
{
    $invoiceId = rcrDraft($business, $warehouse, $customer, [
        ['product_id' => (int) $product->getKey(), 'unit_id' => (int) $piece->getKey(), 'unit_quantity' => $quantity],
    ]);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A cash sale of $quantity pieces of $product at its list price, paid into $cashbox. */
function rcrCashSale(Business $business, User $owner, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity, CashAccount $cashbox): SalesInvoice
{
    $invoiceId = rcrDraft($business, $warehouse, $customer, [
        ['product_id' => (int) $product->getKey(), 'unit_id' => (int) $piece->getKey(), 'unit_quantity' => $quantity],
    ]);

    actingAs($owner);

    $cashMethod = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    $invoice = SalesInvoice::query()->findOrFail($invoiceId);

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

/**
 * A receipt of $amount into $account, allocated to $invoice when
 * given (a collection) and unallocated otherwise (an advance).
 */
function rcrReceive(Business $business, User $owner, Customer $customer, ?SalesInvoice $invoice, string $amount, string $key, CashAccount $account, string $methodCode, string $reference): void
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $methodCode)
        ->firstOrFail();

    $allocations = $invoice === null ? [] : [[
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => $amount,
    ]];

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => $amount,
        'branch_id' => (int) $account->branch_id,
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $account->getKey(),
        'amount' => $amount,
        'external_reference' => $reference,
    ]], $allocations, $key, $owner);
}

/** A received cheque of 114.00 due 2026-12-10, settling $invoice in full. */
function rcrCheque(Business $business, User $owner, Customer $customer, SalesInvoice $invoice): void
{
    actingAs($owner);

    post("/businesses/{$business->getKey()}/cheques", [
        'direction' => 'received',
        'customer_id' => (int) $customer->getKey(),
        'bank_name' => 'البنك الأهلي',
        'cheque_number' => '200001',
        'amount' => '114.0000',
        'received_at' => '2026-12-03',
        'due_date' => '2026-12-10',
        'allocations' => [[
            'invoice_id' => (int) $invoice->getKey(),
            'amount' => '114.0000',
        ]],
    ])->assertRedirect();
}

/** A posted linked return of $quantity pieces, settlement credit (no cash moves). */
function rcrReturn(Business $business, SalesInvoice $invoice, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity): void
{
    $line = $invoice->lines()->firstOrFail();

    $response = postJson("/businesses/{$business->getKey()}/sales/returns", [
        'sales_invoice_id' => (int) $invoice->getKey(),
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'disposition' => 'restock',
        'reason' => 'Customer changed their mind',
        'lines' => [[
            'sales_invoice_line_id' => (int) $line->getKey(),
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => $quantity,
        ]],
    ]);
    $response->assertCreated();

    $returnId = (int) $response->json('salesReturn.id');

    postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/post", [
        'settlement' => 'credit',
    ])->assertOk();
}

/**
 * A posted purchase invoice. Posts the inventory journal
 * and receives stock; payment is a separate step.
 */
function rcrPurchase(Business $business, User $owner, Supplier $supplier, Warehouse $warehouse, Product $product, string $quantity, string $unitCost): PurchaseInvoice
{
    post("/businesses/{$business->getKey()}/purchasing/invoices", [
        'supplier_id' => (int) $supplier->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'branch_id' => null,
        'freight_amount' => '0',
        'freight_allocation' => 'by_value',
        'discount_amount' => '0',
        'is_tax_inclusive' => false,
        'notes' => null,
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => $quantity,
            'unit_cost' => $unitCost,
            'discount_amount' => '0',
        ]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();

    post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}/post", [
        'idempotency_key' => (string) Str::uuid(),
    ])->assertRedirect();

    $invoice->refresh();

    return $invoice;
}

/** A supplier payment of $amount from $account, allocated to $invoice. */
function rcrPaySupplier(Business $business, User $owner, Supplier $supplier, PurchaseInvoice $invoice, CashAccount $account, string $amount): void
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'bank_transfer')
        ->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => $amount,
        'branch_id' => (int) $account->branch_id,
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $account->getKey(),
        'amount' => $amount,
        'external_reference' => 'RCR-SUP-'.(string) $invoice->getKey(),
    ]], [[
        'allocatable_type' => 'purchase_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => $amount,
    ]], 'rcr-supplier-pay-'.(string) $invoice->getKey(), $owner);
}

/**
 * The report JSON for $user on $business (period Dec 1–3 by default).
 *
 * @return array<string, mixed>
 */
function rcrJson(Business $business, User $user, string $report, string $query = '?from=2026-12-01&to=2026-12-03'): array
{
    actingAs($user);

    $response = getJson("/businesses/{$business->getKey()}/reports/{$report}{$query}");
    $response->assertOk();

    return $response->json('report');
}

/**
 * @param  array<string, mixed>  $report
 * @return list<array<string, mixed>>
 */
function rcrRows(array $report): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = $report['rows'];

    return $rows;
}

/**
 * The dashboard JSON for $user on $business.
 *
 * @return array<string, mixed>
 */
function rcrDashboardJson(Business $business, User $user, string $query = ''): array
{
    actingAs($user);

    $response = getJson("/businesses/{$business->getKey()}/dashboard{$query}");
    $response->assertOk();

    return $response->json('dashboard');
}

it('bridges accrual net sales to cash collections (E10.2)', function (): void {
    [$business, $owner] = rcrBusiness();
    $report = rcrJson($business, $owner, 'sales_cash_vs_accrual');
    $rows = rcrRows($report);

    // Rows are in fixed order: accrual net sales, less unpaid,
    // less cheque settlements, plus pre-period collections,
    // plus advances, equals cash collections, memo refunds.
    expect($report['basis'])->toBe('comparison')
        ->and($rows[0]['amount'])->toBe('365.0000')
        ->and($rows[1]['amount'])->toBe('-171.0000')
        ->and($rows[2]['amount'])->toBe('-114.0000')
        ->and($rows[3]['amount'])->toBe('100.0000')
        ->and($rows[4]['amount'])->toBe('50.0000')
        ->and($rows[5]['amount'])->toBe('230.0000')
        ->and($rows[6]['amount'])->toBe('0.0000')
        ->and($report['totals']['collections'])->toBe('230.0000');

    // The bridge balances: 365 − 171 − 114 + 100 + 50 = 230.
    $computed = (float) $rows[0]['amount'] + (float) $rows[1]['amount'] + (float) $rows[2]['amount']
        + (float) $rows[3]['amount'] + (float) $rows[4]['amount'];
    expect($computed)->toBe(230.0);

    // The same figures from the equivalent reports: the accrual
    // side equals sales_summary, the cash side equals the
    // direct movement sum — the unpaid 190 and the
    // cheque-settled 114 contribute nothing to collections.
    $summary = rcrJson($business, $owner, 'sales_summary');
    expect($summary['totals']['net_sales'])->toBe('365.0000');

    $movements = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->whereIn('movement_type', ['customer_collection', 'customer_advance'])
        ->where('transaction_at', '>=', '2026-11-30 22:00:00')
        ->where('transaction_at', '<', '2026-12-03 22:00:00')
        ->sum('signed_amount');
    expect(number_format((float) $movements, 4, '.', ''))->toBe('230.0000');
});

it('counts cash refunds as a memo, not as collections (E10.2)', function (): void {
    [$business, $owner, $warehouse, $customer, $p1, $piece] = rcrMinimalBusiness();

    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '0.0000',
    ]);

    $invoice = rcrCashSale($business, $owner, $warehouse, $customer, $p1, $piece, '8', $cashbox);

    // One piece back, refunded in cash from the cashbox.
    $line = $invoice->lines()->firstOrFail();
    $response = postJson("/businesses/{$business->getKey()}/sales/returns", [
        'sales_invoice_id' => (int) $invoice->getKey(),
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'disposition' => 'restock',
        'reason' => 'Defective unit',
        'lines' => [[
            'sales_invoice_line_id' => (int) $line->getKey(),
            'product_id' => (int) $p1->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ]);
    $response->assertCreated();
    $returnId = (int) $response->json('salesReturn.id');

    $cashMethod = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/post", [
        'settlement' => 'refund',
        'cash_account_id' => (int) $cashbox->getKey(),
        'payment_method_id' => (int) $cashMethod->getKey(),
    ])->assertOk();

    $report = rcrJson($business, $owner, 'sales_cash_vs_accrual');
    $rows = rcrRows($report);

    // Net sales 70 (80 − 10 return); the refund is a memo
    // only — collections stay 80, the cash the sale took in.
    expect($rows[0]['amount'])->toBe('70.0000')
        ->and($rows[5]['amount'])->toBe('80.0000')
        ->and($rows[6]['amount'])->toBe('10.0000')
        ->and($report['totals']['collections'])->toBe('80.0000');
});

it('keeps midnight transactions on their Cairo day (E10.3)', function (): void {
    CarbonImmutable::setTestNow('2026-12-05 12:00:00');
    [$business, $owner, $warehouse, $customer, $p1, $piece] = rcrMinimalBusiness();

    // Both instants are Dec 3 in UTC; in Cairo they are
    // 23:30 on Dec 3 and 00:30 on Dec 4. Both sales post
    // today first, then both are backdated (the F8.6 overdue
    // rule would refuse the second checkout otherwise).
    $first = rcrCreditSale($business, $warehouse, $customer, $p1, $piece, '1');
    $second = rcrCreditSale($business, $warehouse, $customer, $p1, $piece, '1');
    $first->update(['posted_at' => '2026-12-03 21:30:00']);
    $second->update(['posted_at' => '2026-12-03 22:30:00']);

    $dec3 = rcrJson($business, $owner, 'sales_summary', '?from=2026-12-03&to=2026-12-03');
    $dec4 = rcrJson($business, $owner, 'sales_summary', '?from=2026-12-04&to=2026-12-04');

    expect($dec3['totals']['net_sales'])->toBe('10.0000')
        ->and($dec4['totals']['net_sales'])->toBe('10.0000');
});

it('keeps month and year boundaries on their Cairo day (E10.3)', function (): void {
    CarbonImmutable::setTestNow('2027-01-02 12:00:00');
    [$business, $owner, $warehouse, $customer, $p1, $piece] = rcrMinimalBusiness();

    // The sales post in January 2027, so the 2027 fiscal
    // periods must exist or checkout refuses (no period).
    app(GenerateFiscalYearPeriodsAction::class)($business, 2027, $owner);

    $first = rcrCreditSale($business, $warehouse, $customer, $p1, $piece, '1');
    $second = rcrCreditSale($business, $warehouse, $customer, $p1, $piece, '1');
    $first->update(['posted_at' => '2026-12-31 21:59:00']);
    $second->update(['posted_at' => '2026-12-31 22:01:00']);

    $dec31 = rcrJson($business, $owner, 'sales_summary', '?from=2026-12-31&to=2026-12-31');
    $jan1 = rcrJson($business, $owner, 'sales_summary', '?from=2027-01-01&to=2027-01-01');

    expect($dec31['totals']['net_sales'])->toBe('10.0000')
        ->and($jan1['totals']['net_sales'])->toBe('10.0000');
});

it('bounds DST transition days to the Cairo day (E10.3)', function (): void {
    [$business, $owner, $warehouse, $customer, $p1, $piece] = rcrMinimalBusiness();

    $dayCloses = app(DayCloseService::class);

    // Spring forward (23h day): Apr 24 00:00 Cairo is 22:00
    // UTC Apr 23, and Apr 25 00:00 Cairo is 21:00 UTC Apr 24.
    [$springStart, $springEnd] = $dayCloses->dayBounds($business, '2026-04-24');
    expect($springStart->toDateTimeString())->toBe('2026-04-23 22:00:00')
        ->and($springEnd->toDateTimeString())->toBe('2026-04-24 21:00:00');

    // Autumn back (25h day): Oct 29 00:00 Cairo is 21:00 UTC
    // Oct 28, and Oct 30 00:00 Cairo is 22:00 UTC Oct 29.
    [$autumnStart, $autumnEnd] = $dayCloses->dayBounds($business, '2026-10-29');
    expect($autumnStart->toDateTimeString())->toBe('2026-10-28 21:00:00')
        ->and($autumnEnd->toDateTimeString())->toBe('2026-10-29 22:00:00');

    // A normal day is unchanged: exactly 24h.
    [$normalStart, $normalEnd] = $dayCloses->dayBounds($business, '2026-12-03');
    expect($normalStart->toDateTimeString())->toBe('2026-12-02 22:00:00')
        ->and($normalEnd->toDateTimeString())->toBe('2026-12-03 22:00:00');

    // 00:30 Cairo Apr 25 (= 21:30 UTC Apr 24) is NOT in
    // Apr 24 — the old start + 24h range included it.
    // Both boundary sales post today first, then backdate.
    $springSale = rcrCreditSale($business, $warehouse, $customer, $p1, $piece, '1');
    $autumnSale = rcrCreditSale($business, $warehouse, $customer, $p1, $piece, '1');
    $springSale->update(['posted_at' => '2026-04-24 21:30:00']);
    $autumnSale->update(['posted_at' => '2026-10-29 21:30:00']);
    $apr24 = rcrJson($business, $owner, 'sales_summary', '?from=2026-04-24&to=2026-04-24');
    $apr25 = rcrJson($business, $owner, 'sales_summary', '?from=2026-04-25&to=2026-04-25');
    expect($apr24['totals']['net_sales'])->toBe('0.0000')
        ->and($apr25['totals']['net_sales'])->toBe('10.0000');

    // 23:30 Cairo Oct 29, second occurrence of the repeated
    // hour (= 21:30 UTC), IS in Oct 29 — the old range cut
    // it off at 21:00 UTC.
    $oct29 = rcrJson($business, $owner, 'sales_summary', '?from=2026-10-29&to=2026-10-29');
    expect($oct29['totals']['net_sales'])->toBe('10.0000');
});

it('shows a cash-session variance on its Cairo close day (E10.3)', function (): void {
    [$business, $owner, $warehouse, $customer, $p1, $piece] = rcrMinimalBusiness();

    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '0.0000',
    ]);

    // Closed at 00:30 Cairo on Dec 3 — 22:30 UTC on Dec 2.
    CashSession::create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
        'cash_account_id' => $cashbox->getKey(),
        'session_number' => 'SES-0001',
        'opened_by' => $owner->getKey(),
        'current_holder_id' => $owner->getKey(),
        'opened_at' => '2026-12-02 10:00:00',
        'float_amount' => '0.0000',
        'opening_balance' => '0.0000',
        'status' => CashSession::STATUS_LOCKED,
        'closed_by' => $owner->getKey(),
        'closed_at' => '2026-12-02 22:30:00',
        'variance' => '-25.0000',
    ]);

    $dec2 = rcrDashboardJson($business, $owner, '?from=2026-12-02&to=2026-12-02');
    $dec3 = rcrDashboardJson($business, $owner, '?from=2026-12-03&to=2026-12-03');

    expect($dec2['variances'])->toBe([])
        ->and($dec3['variances'])->toHaveCount(1)
        ->and($dec3['variances'][0]['variance'])->toBe('-25.0000')
        ->and($dec3['variances'][0]['kind'])->toBe('cash_session');
});

it('ties every sub-ledger to its GL control account (Phase 10 gate)', function (): void {
    [$business, $owner] = rcrBusiness();
    $report = rcrJson($business, $owner, 'gl_reconciliation');
    $rows = rcrRows($report);

    // Fixed rows first, then cash codes ascending.
    expect($report['basis'])->toBe('point_in_time')
        ->and($rows)->toHaveCount(7)
        ->and($rows[0]['sub_ledger'])->toBe('171.0000')
        ->and($rows[0]['gl'])->toBe('171.0000')
        ->and($rows[0]['variance'])->toBe('0.0000')
        ->and($rows[1]['sub_ledger'])->toBe('1290.0000')
        ->and($rows[1]['gl'])->toBe('1290.0000')
        ->and($rows[1]['variance'])->toBe('0.0000')
        ->and($rows[2]['sub_ledger'])->toBe('540.0000')
        ->and($rows[2]['gl'])->toBe('540.0000')
        ->and($rows[2]['variance'])->toBe('0.0000')
        ->and($rows[3]['sub_ledger'])->toBe('50.0000')
        ->and($rows[3]['gl'])->toBe('50.0000')
        ->and($rows[3]['variance'])->toBe('0.0000')
        ->and($rows[4]['sub_ledger'])->toBe('114.0000')
        ->and($rows[4]['gl'])->toBe('114.0000')
        ->and($rows[4]['variance'])->toBe('0.0000')
        ->and($rows[5]['sub_ledger'])->toBe('80.0000')
        ->and($rows[5]['gl'])->toBe('80.0000')
        ->and($rows[5]['variance'])->toBe('0.0000')
        ->and($rows[6]['sub_ledger'])->toBe('0.0000')
        ->and($rows[6]['gl'])->toBe('0.0000')
        ->and($rows[6]['variance'])->toBe('0.0000')
        ->and($report['totals']['variance'])->toBe('0.0000');
});

it('surfaces a manual journal as a receivables variance (deliberate failure)', function (): void {
    [$business, $owner] = rcrBusiness();

    $receivables = AccountMappingResolver::accountFor($business, 'receivables');
    $equity = AccountMappingResolver::accountFor($business, 'opening_balance_equity');
    expect($receivables)->not->toBeNull()->and($equity)->not->toBeNull();

    // A journal with no source document: Dr 1210 / Cr 3300.
    app(PostingService::class)->post(
        $business,
        'test_manual',
        1,
        'TEST-1',
        'EGP',
        '1.00000000',
        CarbonImmutable::parse('2026-12-03 12:00:00'),
        [
            ['gl_account_id' => (int) $receivables->getKey(), 'debit' => '7.5000', 'credit' => '0.0000'],
            ['gl_account_id' => (int) $equity->getKey(), 'debit' => '0.0000', 'credit' => '7.5000'],
        ],
        null,
        $owner,
    );

    $report = rcrJson($business, $owner, 'gl_reconciliation');
    $rows = rcrRows($report);

    expect($rows[0]['sub_ledger'])->toBe('171.0000')
        ->and($rows[0]['gl'])->toBe('178.5000')
        ->and($rows[0]['variance'])->toBe('-7.5000')
        ->and($report['totals']['variance'])->toBe('-7.5000');

    foreach (array_slice($rows, 1) as $row) {
        expect($row['variance'])->toBe('0.0000');
    }
});

it('labels the slow-movers run-out as an estimate (D6)', function (): void {
    [$business, $owner] = rcrBusiness();
    $report = rcrJson($business, $owner, 'slow_movers');

    expect($report['note'])->toContain('تقدير');
});

it('gates the GL reconciliation on profit visibility and lists both new reports', function (): void {
    [$business, $owner, $cashier] = rcrBusiness();

    actingAs($owner);
    /** @var list<array<string, mixed>> $index */
    $index = getJson("/businesses/{$business->getKey()}/reports")->assertOk()->json('reports');
    expect($index)->toHaveCount(81) // Phase 20: +13 by-user attribution reports
        ->and(collect($index)->where('id', 'sales_cash_vs_accrual')->count())->toBe(1)
        ->and(collect($index)->where('id', 'gl_reconciliation')->count())->toBe(1);

    actingAs($cashier);
    /** @var list<array<string, mixed>> $cashierIndex */
    $cashierIndex = getJson("/businesses/{$business->getKey()}/reports")->assertOk()->json('reports');
    expect($cashierIndex)->toHaveCount(63); // Phase 20: +12 non-profit by-user reports

    getJson("/businesses/{$business->getKey()}/reports/gl_reconciliation?from=2026-12-01&to=2026-12-03")->assertForbidden();
    getJson("/businesses/{$business->getKey()}/reports/sales_cash_vs_accrual?from=2026-12-01&to=2026-12-03")->assertOk();

    actingAs($owner);
    getJson("/businesses/{$business->getKey()}/reports/gl_reconciliation?from=2026-12-01&to=2026-12-03")->assertOk();
    get("/businesses/{$business->getKey()}/reports/gl_reconciliation?from=2026-12-01&to=2026-12-03")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Reports/Show'));
});
