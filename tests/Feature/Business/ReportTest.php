<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\Expense;
use App\Modules\Business\Services\DayCloseService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\CreateInternalTransferAction;
use App\Modules\Payments\Actions\DispatchInternalTransferAction;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\ReversePaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\Warranty;
use App\Modules\Sales\Models\WarrantyClaim;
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
 * The F10.2 fixture. Same skeleton as the F10.1 dashboard
 * fixture, with the report library's extra cases: a discounted
 * line on inv1, a partially-applied receipt (the overpayment),
 * two receipts sharing one reference (the duplicate warning),
 * one reversed receipt, a dead-stock product P3, a dormant
 * cashbox, and a warranty claim on inv1.
 *
 * Numbers (period 2026-12-01..2026-12-03):
 * gross sales 443.20, returns 19, net sales 424.20, 4 invoices;
 * collections 319.20 (cash 234.20, instapay 65, bank_transfer 20);
 * receivables 40.00 (inv3, aged 2 days; inv2 is fully settled by
 * the 100.00 overpayment receipt);
 * payables 250.00; bank expected 435.00, cashbox 484.20.
 *
 * @return array<int, mixed>
 */
function rptBusiness(): array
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

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p1->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

    $category2 = createCategory(['business_id' => $business->getKey()]);
    $p2 = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category2->getKey(),
        'minimum_stock' => '60.000',
        'reorder_quantity' => '10.000',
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
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p2->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0002',
        'unit_quantity' => '50.000',
        'unit_cost' => '12.0000',
    ], $owner);

    // P3: dead stock — 20 on hand at cost 5.00, never sold.
    $category3 = createCategory(['business_id' => $business->getKey()]);
    $p3 = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category3->getKey(),
    ]);
    $p3->update(['tax_class' => 'exempt']);
    $piece3 = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة ج', 'precision' => 0]);
    assignUnit($p3, $piece3, 'base', '1');
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p3->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0003',
        'unit_quantity' => '20.000',
        'unit_cost' => '5.0000',
    ], $owner);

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
        'opening_balance' => '1000.0000',
    ]);
    // Dormant: active, never touched.
    $dormant = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '0.0000',
    ]);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل التقارير',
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

    // All four invoices are posted TODAY first (the F8.6 overdue
    // rule would refuse a checkout once an invoice is overdue),
    // and only then is inv3 backdated to 2026-12-01.
    $inv1 = rptCashSale($business, $owner, $warehouse, $customer, $p1, $piece, $p2, $piece2, $cashbox);
    $inv2 = rptCreditSale($business, $warehouse, $customer, $p2, $piece2, '5');
    $inv3 = rptCreditSale($business, $warehouse, $customer, $p1, $piece, '10');
    $inv4 = rptCreditSale($business, $warehouse, $customer, $p2, $piece2, '6');

    $inv3->update(['posted_at' => '2026-12-01 12:00:00']);

    rptReceive($business, $owner, $customer, $inv3, '40.0000', 'rpt-collect-1', $bank, 'instapay', 'RPT-REF-1');
    rptReceive($business, $owner, $customer, null, '25.0000', 'rpt-advance-1', $bank, 'instapay', 'RPT-REF-2');

    rptCheque($business, $owner, $customer, $inv4);
    rptReturn($business, $inv2, $customer, $warehouse, $p2, $piece2, '1');

    // Overpayment: 100.00 against inv2's remaining 76.00 — the
    // allocation caps at the outstanding, so 24.00 stays unapplied.
    rptReceive($business, $owner, $customer, $inv2, '100.0000', 'rpt-overpay-1', $cashbox, 'cash', 'RPT-REF-3', '76.0000');

    // Duplicate reference: two receipts, one reference, both
    // allocated to inv3 (outstanding 60.00 after the first 40).
    rptReceive($business, $owner, $customer, $inv3, '10.0000', 'rpt-dup-1', $bank, 'bank_transfer', 'RPT-DUP-1');
    rptReceive($business, $owner, $customer, $inv3, '10.0000', 'rpt-dup-2', $bank, 'bank_transfer', 'RPT-DUP-1');

    // One reversed receipt: 30.00 unallocated, then reversed.
    rptReceive($business, $owner, $customer, null, '30.0000', 'rpt-reverse-1', $cashbox, 'cash', 'RPT-REF-4');
    $reversed = Payment::query()
        ->where('business_id', $business->getKey())
        ->where('idempotency_key', 'rpt-reverse-1')
        ->firstOrFail();
    app(ReversePaymentAction::class)($business, $reversed, $owner);

    rptPurchase($business, $owner, $supplier, $warehouse, $p1, $bank);
    rptExpense($business, $owner, $bank);
    rptTransferInTransit($business, $owner, $cashbox, $bank, '50.0000');
    rptOwnerTx($business, $owner, $bank, 'owner_drawing', '300.0000');
    rptOwnerTx($business, $owner, $cashbox, 'other_income', '300.0000');

    // A filed warranty claim on inv1's first line (P1).
    $warranty = Warranty::create([
        'business_id' => $business->getKey(),
        'customer_id' => $customer->getKey(),
        'sales_invoice_id' => $inv1->getKey(),
        'sales_invoice_line_id' => $inv1->lines()->firstOrFail()->getKey(),
        'product_id' => $p1->getKey(),
        'warranty_number' => 'WRT-0001',
        'coverage_start_date' => '2026-12-02',
        'coverage_end_date' => '2027-12-02',
        'status' => 'active',
        'created_by' => $owner->getKey(),
    ]);
    WarrantyClaim::create([
        'business_id' => $business->getKey(),
        'warranty_id' => $warranty->getKey(),
        'status' => WarrantyClaim::STATUS_FILED,
        'description' => 'The unit stopped working.',
        'created_by' => $owner->getKey(),
    ]);

    return [$business, $owner, $cashier, $accountant, $warehouse, $customer, $supplier, $p1, $p2, $p3, $cashbox, $bank, $dormant, $inv1, $inv2, $inv3, $inv4];
}

/**
 * A draft invoice for the given lines.
 *
 * @param  list<array<string, mixed>>  $lines
 */
function rptDraft(Business $business, Warehouse $warehouse, Customer $customer, array $lines): int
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

/**
 * A cash sale: 10× P1 = 100.00 plus 2× P2 at 19.00 with a 10%
 * line discount (38.00 − 3.80 = 34.20), total 134.20, paid into
 * the cashbox.
 */
function rptCashSale(Business $business, User $owner, Warehouse $warehouse, Customer $customer, Product $p1, Unit $piece, Product $p2, Unit $piece2, CashAccount $cashbox): SalesInvoice
{
    $invoiceId = rptDraft($business, $warehouse, $customer, [
        ['product_id' => (int) $p1->getKey(), 'unit_id' => (int) $piece->getKey(), 'unit_quantity' => '10'],
        ['product_id' => (int) $p2->getKey(), 'unit_id' => (int) $piece2->getKey(), 'unit_quantity' => '2', 'discount_percent' => '10'],
    ]);

    actingAs($owner);

    $cashMethod = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) $cashMethod->getKey(),
            'cash_account_id' => (int) $cashbox->getKey(),
            'amount' => '134.2000',
        ]],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A credit sale of $quantity pieces (no receipt at sale time). */
function rptCreditSale(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity): SalesInvoice
{
    $invoiceId = rptDraft($business, $warehouse, $customer, [
        ['product_id' => (int) $product->getKey(), 'unit_id' => (int) $piece->getKey(), 'unit_quantity' => $quantity],
    ]);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/**
 * A receipt of $amount into $account, allocated to $invoice when
 * given (a collection) and unallocated otherwise (an advance).
 * $allocatedAmount defaults to the full amount; pass less to
 * leave part of the receipt unapplied (an overpayment).
 */
function rptReceive(Business $business, User $owner, Customer $customer, ?SalesInvoice $invoice, string $amount, string $key, CashAccount $account, string $methodCode, string $reference, ?string $allocatedAmount = null): void
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $methodCode)
        ->firstOrFail();

    $allocations = $invoice === null ? [] : [[
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => $allocatedAmount ?? $amount,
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
function rptCheque(Business $business, User $owner, Customer $customer, SalesInvoice $invoice): void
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
function rptReturn(Business $business, SalesInvoice $invoice, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity): void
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

/** A posted purchase invoice of 400.00, 150.00 of it paid from the bank. */
function rptPurchase(Business $business, User $owner, Supplier $supplier, Warehouse $warehouse, Product $product, CashAccount $bank): PurchaseInvoice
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
            'unit_quantity' => '10',
            'unit_cost' => '40',
            'discount_amount' => '0',
        ]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();

    post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}/post", [
        'idempotency_key' => 'rpt-purchase-1',
    ])->assertRedirect();

    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'bank_transfer')
        ->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '150.0000',
        'branch_id' => (int) $bank->branch_id,
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $bank->getKey(),
        'amount' => '150.0000',
        'external_reference' => 'RPT-REF-5',
    ]], [[
        'allocatable_type' => 'purchase_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => '150.0000',
    ]], 'rpt-supplier-pay-1', $owner);

    $invoice->refresh();

    return $invoice;
}

/** An expense of 500.00 accrued today, 200.00 of it paid from the bank. */
function rptExpense(Business $business, User $owner, CashAccount $account): void
{
    $rent = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '5210')
        ->firstOrFail();

    actingAs($owner);

    post("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => $rent->getKey(),
        'total_amount' => '500.0000',
        'tax_amount' => '0.0000',
        'incurred_at' => '2026-12-03',
        'branch_id' => (int) $account->branch_id,
    ])->assertRedirect();

    $expenseId = (int) Expense::query()->latest('id')->firstOrFail()->getKey();

    post("/businesses/{$business->getKey()}/expenses/{$expenseId}/pay", [
        'cash_account_id' => $account->getKey(),
        'amount' => '200.0000',
    ])->assertRedirect();
}

/** A transfer of $amount from $from to $to, dispatched but NOT confirmed (in transit). */
function rptTransferInTransit(Business $business, User $owner, CashAccount $from, CashAccount $to, string $amount): void
{
    $transfer = app(CreateInternalTransferAction::class)($business, [
        'from_account_id' => $from->getKey(),
        'to_account_id' => $to->getKey(),
        'amount' => $amount,
        'fee_amount' => '0.0000',
        'in_transit' => true,
    ], $owner);

    app(DispatchInternalTransferAction::class)($business, $transfer, $owner);
}

/**
 * An owner transaction of $amount on $account.
 *
 * @param  array<string, mixed>  $overrides
 */
function rptOwnerTx(Business $business, User $owner, CashAccount $account, string $kind, string $amount, array $overrides = []): void
{
    $income = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '4500')
        ->firstOrFail();

    actingAs($owner);

    $payload = array_merge([
        'kind' => $kind,
        'cash_account_id' => $account->getKey(),
        'gl_account_id' => $kind === 'other_income' ? $income->getKey() : null,
        'amount' => $amount,
        'occurred_at' => '2026-12-03',
    ], $overrides);

    post("/businesses/{$business->getKey()}/owner-transactions", $payload)->assertRedirect();
}

/**
 * The report JSON for $user on $business (period Dec 1–3 by default).
 *
 * @return array<string, mixed>
 */
function rptJson(Business $business, User $user, string $report, string $query = '?from=2026-12-01&to=2026-12-03'): array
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
function rptRows(array $report): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = $report['rows'];

    return $rows;
}

it('reconciles the sales summary with the posted invoices and returns', function (): void {
    [$business, $owner] = rptBusiness();
    $report = rptJson($business, $owner, 'sales_summary');

    // Rows are in fixed order: net sales, invoice count, average
    // invoice, gross sales, refunds (labels translate, values do not).
    expect($report['basis'])->toBe('accrual')
        ->and($report['totals']['net_sales'])->toBe('424.2000')
        ->and(rptRows($report)[0]['value'])->toBe('424.2000')
        ->and(rptRows($report)[1]['value'])->toBe('4')
        ->and(rptRows($report)[2]['value'])->toBe('106.0500')
        ->and(rptRows($report)[3]['value'])->toBe('443.2000')
        ->and(rptRows($report)[4]['value'])->toBe('19.0000');
});

it('breaks sales down by branch, product, category, customer, cashier and payment method', function (): void {
    [$business, $owner] = rptBusiness();

    $branch = rptJson($business, $owner, 'sales_by_branch');
    expect(rptRows($branch))->toHaveCount(1)
        ->and(rptRows($branch)[0]['gross_sales'])->toBe('443.2000')
        ->and(rptRows($branch)[0]['refunds'])->toBe('19.0000')
        ->and(rptRows($branch)[0]['net_sales'])->toBe('424.2000')
        ->and(rptRows($branch)[0]['invoice_count'])->toBe('4');

    $byProduct = rptJson($business, $owner, 'sales_by_product');
    expect($byProduct['totals']['net_sales'])->toBe('443.2000')
        ->and(collect(rptRows($byProduct))->firstWhere('net_sales', '200.0000')['quantity'])->toBe('20.000')
        ->and(collect(rptRows($byProduct))->firstWhere('net_sales', '243.2000')['quantity'])->toBe('13.000');

    $byCategory = rptJson($business, $owner, 'sales_by_category');
    expect($byCategory['totals']['net_sales'])->toBe('443.2000')
        ->and(rptRows($byCategory))->toHaveCount(2);

    $byCustomer = rptJson($business, $owner, 'sales_by_customer');
    expect(rptRows($byCustomer))->toHaveCount(1)
        ->and(rptRows($byCustomer)[0]['net_sales'])->toBe('443.2000');

    $byCashier = rptJson($business, $owner, 'sales_by_cashier');
    expect(rptRows($byCashier))->toHaveCount(1)
        ->and(rptRows($byCashier)[0]['net_sales'])->toBe('443.2000')
        ->and(rptRows($byCashier)[0]['invoice_count'])->toBe('4');

    $byMethod = rptJson($business, $owner, 'sales_by_payment_method');
    expect($byMethod['basis'])->toBe('cash')
        ->and($byMethod['totals']['collections'])->toBe('319.2000')
        ->and(collect(rptRows($byMethod))->firstWhere('collections', '234.2000')['receipt_count'])->toBe('4')
        ->and(collect(rptRows($byMethod))->firstWhere('collections', '65.0000')['receipt_count'])->toBe('2')
        ->and(collect(rptRows($byMethod))->firstWhere('collections', '20.0000')['receipt_count'])->toBe('2');
});

it('reports profit by product, invoice and customer — and hides it without sales.view_profit', function (): void {
    [$business, $owner, $cashier] = rptBusiness();

    $byProduct = rptJson($business, $owner, 'profit_by_product');
    expect($byProduct['totals']['net_revenue'])->toBe('424.2000')
        ->and($byProduct['totals']['cost'])->toBe('264.0000')
        ->and($byProduct['totals']['profit'])->toBe('160.2000')
        ->and(collect(rptRows($byProduct))->firstWhere('net_revenue', '200.0000')['profit'])->toBe('80.0000')
        ->and(collect(rptRows($byProduct))->firstWhere('net_revenue', '224.2000')['profit'])->toBe('80.2000')
        ->and(collect(rptRows($byProduct))->firstWhere('net_revenue', '224.2000')['margin_percent'])->toBe('36.00');

    $byInvoice = rptJson($business, $owner, 'profit_by_invoice');
    expect($byInvoice['totals']['profit'])->toBe('160.2000')
        ->and(rptRows($byInvoice))->toHaveCount(4);

    $byCustomer = rptJson($business, $owner, 'profit_by_customer');
    expect(rptRows($byCustomer))->toHaveCount(1)
        ->and(rptRows($byCustomer)[0]['profit'])->toBe('160.2000')
        ->and(rptRows($byCustomer)[0]['margin_percent'])->toBe('38.00');

    // The cashier sees no profit report anywhere: not in the
    // index, and the runner refuses with 403.
    actingAs($cashier);
    /** @var list<array<string, mixed>> $index */
    $index = getJson("/businesses/{$business->getKey()}/reports")->assertOk()->json('reports');
    expect(collect($index)->pluck('id')->all())->not->toContain('profit_by_product', 'profit_by_invoice', 'profit_by_customer');

    getJson("/businesses/{$business->getKey()}/reports/profit_by_product?from=2026-12-01&to=2026-12-03")->assertForbidden();
});

it('reports discounts, returns and price variation', function (): void {
    [$business, $owner] = rptBusiness();

    $discounts = rptJson($business, $owner, 'discounts');
    expect(rptRows($discounts))->toHaveCount(1)
        ->and(rptRows($discounts)[0]['discount_amount'])->toBe('3.8000')
        ->and(rptRows($discounts)[0]['discount_percent'])->toBe('10.0000')
        ->and($discounts['totals']['discount_amount'])->toBe('3.8000');

    $returns = rptJson($business, $owner, 'returns');
    expect(rptRows($returns))->toHaveCount(1)
        ->and(rptRows($returns)[0]['value_amount'])->toBe('19.0000')
        ->and(rptRows($returns)[0]['disposition'])->toBe('restock')
        ->and(rptRows($returns)[0]['settlement'])->toBe('credit');

    $variation = rptJson($business, $owner, 'price_variation');
    expect(rptRows($variation))->toHaveCount(2)
        ->and(collect(rptRows($variation))->firstWhere('last_price', '10.0000')['current_price'])->toBe('10.0000')
        ->and(collect(rptRows($variation))->firstWhere('last_price', '10.0000')['variance_percent'])->toBe('0.00')
        ->and(collect(rptRows($variation))->firstWhere('last_price', '19.0000')['current_price'])->toBe('19.0000')
        ->and(collect(rptRows($variation))->firstWhere('last_price', '19.0000')['average_price'])->toBe('19.0000');
});

it('reports purchases by summary, supplier, product and last price', function (): void {
    [$business, $owner] = rptBusiness();

    $summary = rptJson($business, $owner, 'purchases_summary');
    expect($summary['totals']['purchase_total'])->toBe('400.0000')
        ->and(rptRows($summary)[1]['value'])->toBe('1')
        ->and(rptRows($summary)[2]['value'])->toBe('150.0000')
        ->and(rptRows($summary)[3]['value'])->toBe('250.0000');

    $bySupplier = rptJson($business, $owner, 'purchases_by_supplier');
    expect(rptRows($bySupplier))->toHaveCount(1)
        ->and(rptRows($bySupplier)[0]['purchase_total'])->toBe('400.0000')
        ->and(rptRows($bySupplier)[0]['paid'])->toBe('150.0000')
        ->and(rptRows($bySupplier)[0]['outstanding'])->toBe('250.0000');

    $byProduct = rptJson($business, $owner, 'purchases_by_product');
    expect(rptRows($byProduct))->toHaveCount(1)
        ->and(rptRows($byProduct)[0]['quantity'])->toBe('10.000')
        ->and(rptRows($byProduct)[0]['purchase_total'])->toBe('400.0000');

    // The purchase receipt moved the average cost: (80×6 + 10×40)
    // / 90 = 9.7778 — the comparison is against the CURRENT
    // average, not the old one.
    $comparison = rptJson($business, $owner, 'supplier_price_comparison');
    expect(rptRows($comparison))->toHaveCount(1)
        ->and(rptRows($comparison)[0]['last_cost'])->toBe('40.0000')
        ->and(rptRows($comparison)[0]['average_cost'])->toBe('9.7778')
        ->and(rptRows($comparison)[0]['difference'])->toBe('30.2222');
});

it('reports inventory valuation, slow movers, ABC and dead stock', function (): void {
    [$business, $owner] = rptBusiness();

    // P1 90 × 9.7778 = 880.0020 (the purchase moved its average),
    // P2 38 × 12 = 456, P3 20 × 5 = 100.
    $valuation = rptJson($business, $owner, 'inventory_valuation');
    $direct = StockBalance::query()->where('business_id', $business->getKey())->get()
        ->sum(fn (StockBalance $b): float => (float) $b->on_hand * (float) $b->average_cost);
    expect($valuation['totals']['value_amount'])->toBe('1436.0020')
        ->and((float) $valuation['totals']['value_amount'])->toBe($direct);

    $slow = rptJson($business, $owner, 'slow_movers');
    expect(rptRows($slow))->toHaveCount(1)
        ->and(rptRows($slow)[0]['velocity_per_day'])->toBe('0.000')
        ->and(rptRows($slow)[0]['quantity'])->toBe('20.000');

    $abc = rptJson($business, $owner, 'abc_analysis');
    expect($abc['totals']['net_sales'])->toBe('443.2000')
        ->and(collect(rptRows($abc))->firstWhere('net_sales', '243.2000')['class'])->toBe('A')
        ->and(collect(rptRows($abc))->firstWhere('net_sales', '200.0000')['class'])->toBe('C');

    $dead = rptJson($business, $owner, 'dead_stock');
    expect(rptRows($dead))->toHaveCount(1)
        ->and(rptRows($dead)[0]['quantity'])->toBe('20.000');
});

it('ages customer and supplier balances into buckets that sum to the ledgers', function (): void {
    [$business, $owner] = rptBusiness();

    // inv2 is fully settled by the overpayment receipt; only
    // inv3 (40.00, due 2026-12-01, aged 2 days) is outstanding.
    $customer = rptJson($business, $owner, 'customer_aging');
    expect($customer['totals']['current'])->toBe('0.0000')
        ->and($customer['totals']['bucket_1_30'])->toBe('40.0000')
        ->and($customer['totals']['bucket_31_60'])->toBe('0.0000')
        ->and(rptRows($customer))->toHaveCount(1)
        ->and(rptRows($customer)[0]['bucket'])->toBe('bucket_1_30')
        ->and(rptRows($customer)[0]['age_days'])->toBe('2');

    $supplier = rptJson($business, $owner, 'supplier_aging');
    expect($supplier['totals']['current'])->toBe('250.0000')
        ->and($supplier['totals']['bucket_1_30'])->toBe('0.0000')
        ->and(rptRows($supplier))->toHaveCount(1);
});

it('reports payment and account exceptions from the ledger', function (): void {
    [$business, $owner, , , , , , , , , $cashbox, $bank] = rptBusiness();

    $flows = rptJson($business, $owner, 'destination_breakdown');
    expect($flows['totals']['inflows'])->toBe('649.2000')
        ->and($flows['totals']['outflows'])->toBe('730.0000')
        ->and(collect(rptRows($flows))->firstWhere('net', '484.2000')['inflows'])->toBe('564.2000')
        ->and(collect(rptRows($flows))->firstWhere('net', '-565.0000')['outflows'])->toBe('650.0000');

    $receipts = rptJson($business, $owner, 'receipts_by_cashier');
    expect(rptRows($receipts))->toHaveCount(1)
        ->and(rptRows($receipts)[0]['collections'])->toBe('319.2000')
        ->and(rptRows($receipts)[0]['receipt_count'])->toBe('8');

    $unallocated = rptJson($business, $owner, 'unallocated_receipts');
    expect(rptRows($unallocated))->toHaveCount(1)
        ->and(rptRows($unallocated)[0]['unapplied_amount'])->toBe('25.0000');

    $overpayments = rptJson($business, $owner, 'overpayments');
    expect(rptRows($overpayments))->toHaveCount(1)
        ->and(rptRows($overpayments)[0]['total_amount'])->toBe('100.0000')
        ->and(rptRows($overpayments)[0]['allocated_amount'])->toBe('76.0000')
        ->and(rptRows($overpayments)[0]['unapplied_amount'])->toBe('24.0000');

    $reversed = rptJson($business, $owner, 'reversed_payments');
    expect(rptRows($reversed))->toHaveCount(1)
        ->and(rptRows($reversed)[0]['total_amount'])->toBe('30.0000')
        ->and(rptRows($reversed)[0]['payment_type'])->toBe('receipt');

    $duplicates = rptJson($business, $owner, 'duplicate_reference_warnings');
    expect(rptRows($duplicates))->toHaveCount(1)
        ->and(rptRows($duplicates)[0]['reference'])->toBe('RPT-DUP-1');

    $transit = rptJson($business, $owner, 'transfers_in_transit');
    expect(rptRows($transit))->toHaveCount(1)
        ->and(rptRows($transit)[0]['amount'])->toBe('50.0000')
        ->and($transit['totals']['amount'])->toBe('50.0000');

    $dormant = rptJson($business, $owner, 'dormant_accounts');
    expect(rptRows($dormant))->toHaveCount(1)
        ->and(rptRows($dormant)[0]['currency'])->toBe('EGP');

    $negative = rptJson($business, $owner, 'negative_accounts');
    expect(rptRows($negative))->toHaveCount(0);
});

it('reports variances from locked sessions and locked day-closes', function (): void {
    [$business, $owner, , , , , , , , , , $bank] = rptBusiness();

    expect(rptRows(rptJson($business, $owner, 'variances')))->toHaveCount(0);

    $close = app(DayCloseService::class)->createOrRefresh($business, '2026-12-03', $owner);
    $expected = $close->fresh()->lines()->where('cash_account_id', $bank->getKey())->firstOrFail()->expected_close;
    $actual = (string) ((float) $expected - 50);
    app(DayCloseService::class)->recordActuals($close, [(int) $bank->getKey() => $actual], $owner);
    app(DayCloseService::class)->lock($close, null, $owner);

    $variances = rptJson($business, $owner, 'variances');
    expect(rptRows($variances))->toHaveCount(1)
        ->and(rptRows($variances)[0]['kind'])->toBe('day_close')
        ->and(rptRows($variances)[0]['variance'])->toBe('-50.0000')
        ->and(rptRows($variances)[0]['url'])->toContain("/day-closes/{$close->getKey()}");
});

it('reports warranty claims as counts, with no invented cost', function (): void {
    [$business, $owner] = rptBusiness();

    $claims = rptJson($business, $owner, 'warranty_claims');
    expect(rptRows($claims))->toHaveCount(1)
        ->and(rptRows($claims)[0]['status'])->toBe('filed')
        ->and(rptRows($claims)[0]['claim_count'])->toBe('1')
        ->and($claims['totals']['claim_count'])->toBe('1')
        ->and($claims['note'])->toContain('لا توجد بيانات تكلفة');
});

it('lists the library with unavailable reports greyed, and enforces access', function (): void {
    [$business, $owner, $cashier] = rptBusiness();

    actingAs($owner);
    /** @var list<array<string, mixed>> $index */
    $index = getJson("/businesses/{$business->getKey()}/reports")->assertOk()->json('reports');
    expect($index)->toHaveCount(81) // Phase 20: +13 by-user attribution reports
        ->and(collect($index)->where('kind', 'unavailable')->pluck('id')->sort()->values()->all())
        ->toBe(['delivery_performance', 'fraud_voided_lines', 'promotion_usage'])
        ->and(collect($index)->where('kind', 'link')->pluck('id')->sort()->values()->all())
        ->toBe(['account_statement', 'fraud_duplicate_references', 'movements_by_document'])
        // The three tax reports (F13.5) are in the library for
        // the owner (tax.manage) and hidden from the cashier.
        ->and(collect($index)->where('group', 'tax')->pluck('id')->sort()->values()->all())
        ->toBe(['tax_form_41', 'tax_stamp_duty', 'tax_vat_return']);

    actingAs($cashier);
    $cashierIndex = getJson("/businesses/{$business->getKey()}/reports")->assertOk()->json('reports');
    expect($cashierIndex)->toHaveCount(63); // Phase 20: +12 non-profit by-user reports

    // Link reports redirect to the existing pages.
    getJson("/businesses/{$business->getKey()}/reports/account_statement")->assertRedirect("/businesses/{$business->getKey()}/cash-accounts");
    getJson("/businesses/{$business->getKey()}/reports/movements_by_document")->assertRedirect("/businesses/{$business->getKey()}/cash/search");

    // The period the viewer asked for travels with the link: the
    // linked pages name it date_from/date_to, so `from`/`to` are
    // renamed on the way and the ledger opens filtered instead of
    // on its own default period.
    getJson("/businesses/{$business->getKey()}/reports/movements_by_document?from=2026-12-01&to=2026-12-02")
        ->assertRedirect("/businesses/{$business->getKey()}/cash/search?date_from=2026-12-01&date_to=2026-12-02");
    getJson("/businesses/{$business->getKey()}/reports/account_statement?from=2026-12-01&to=2026-12-02&q=cash")
        ->assertRedirect("/businesses/{$business->getKey()}/cash-accounts?date_from=2026-12-01&date_to=2026-12-02&q=cash");

    // Unknown report, future period, and access rules.
    getJson("/businesses/{$business->getKey()}/reports/no_such_report")->assertNotFound();
    getJson("/businesses/{$business->getKey()}/reports/sales_summary?from=2026-12-04&to=2026-12-05")->assertStatus(422);

    $roleless = createUser();
    BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $roleless->getKey(),
        'status' => BusinessMember::STATUS_ACTIVE,
        'invited_at' => now(),
        'joined_at' => now(),
    ]);
    actingAs($roleless);
    getJson("/businesses/{$business->getKey()}/reports")->assertForbidden();
    getJson("/businesses/{$business->getKey()}/reports/sales_summary?from=2026-12-01&to=2026-12-03")->assertForbidden();

    $stranger = createUser();
    actingAs($stranger);
    getJson("/businesses/{$business->getKey()}/reports")->assertNotFound();
});

it('renders the library and a runner page as Inertia', function (): void {
    [$business, $owner] = rptBusiness();

    actingAs($owner);
    get("/businesses/{$business->getKey()}/reports")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Reports/Index'));

    get("/businesses/{$business->getKey()}/reports/sales_summary?from=2026-12-01&to=2026-12-03")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Reports/Show')
            ->where('report.totals.net_sales', '424.2000'));
});

it('batch C: profit by product honours period and branch filters with returns deducted', function (): void {
    [$business, $owner] = rptBusiness();

    // Full period (existing fixture): returns already deducted.
    $full = rptJson($business, $owner, 'profit_by_product');
    expect($full['totals']['net_revenue'])->toBe('424.2000')
        ->and($full['totals']['cost'])->toBe('264.0000')
        ->and($full['totals']['profit'])->toBe('160.2000')
        ->and(array_column($full['columns'], 'key'))
        ->toBe(['name', 'net_revenue', 'cost', 'profit', 'margin_percent']);

    // 2026-12-01 only: inv3 (10 x P1 @ 10.00, cost 6.00).
    $day = getJson("/businesses/{$business->getKey()}/reports/profit_by_product?from=2026-12-01&to=2026-12-01")
        ->assertOk()->json('report');
    expect($day['totals']['net_revenue'])->toBe('100.0000')
        ->and($day['totals']['cost'])->toBe('60.0000')
        ->and($day['totals']['profit'])->toBe('40.0000')
        ->and($day['rows'][0]['margin_percent'])->toBe('40.00');

    // The fixture branch carries every invoice; a foreign branch
    // id is a validation error on branch_id, an empty branch
    // yields no rows.
    $branch = Branch::query()
        ->where('business_id', $business->getKey())->firstOrFail();
    $byBranch = getJson("/businesses/{$business->getKey()}/reports/profit_by_product?from=2026-12-01&to=2026-12-03&branch_id={$branch->getKey()}")
        ->assertOk()->json('report');
    expect($byBranch['totals']['profit'])->toBe('160.2000');

    $emptyBranch = createBranch(['business_id' => $business->getKey()]);
    $empty = getJson("/businesses/{$business->getKey()}/reports/profit_by_product?from=2026-12-01&to=2026-12-03&branch_id={$emptyBranch->getKey()}")
        ->assertOk()->json('report');
    expect($empty['rows'])->toBe([]);

    $foreignBranch = createBranch(['business_id' => rptBusiness()[0]->getKey()]);
    actingAs($owner);
    getJson("/businesses/{$business->getKey()}/reports/profit_by_product?from=2026-12-01&to=2026-12-03&branch_id={$foreignBranch->getKey()}")
        ->assertStatus(422)->assertJsonValidationErrors('branch_id');

    // Invalid period is a validation error on `to`.
    getJson("/businesses/{$business->getKey()}/reports/profit_by_product?from=2026-12-03&to=2026-12-01")
        ->assertStatus(422)->assertJsonValidationErrors('to');
});
