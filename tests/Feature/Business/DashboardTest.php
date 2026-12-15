<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\Expense;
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
use App\Modules\Payments\Actions\CreateInternalTransferAction;
use App\Modules\Payments\Actions\DispatchInternalTransferAction;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\SalesProfitService;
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
 * E10.1 — the dashboard fixture. A business with two products
 * (P1 10.00 cost 6.00 in category C1, P2 19.00 cost 12.00 in
 * category C2 with minimum stock 60), a cashbox (opening 0) and
 * a bank (opening 1000.00), a customer (terms 0, limit 10000),
 * a supplier, and a cashier, an accountant and a manager. Time
 * is pinned to 2026-12-03 noon, so the Cairo day boundaries are
 * exact. The day's documents (all amounts EGP):
 *
 * - inv1: cash sale 10× P1 = 100.00, paid cash into the cashbox.
 * - inv2: credit sale 5× P2 = 95.00.
 * - inv3: credit sale 10× P1 = 100.00, backdated to 2026-12-01;
 *   40.00 collected against it into the bank (InstaPay).
 * - inv4: credit sale 6× P2 = 114.00, settled in full by a
 *   received cheque due 2026-12-10.
 * - An unallocated receipt of 25.00 into the bank (InstaPay).
 * - A posted return of 1× P2 from inv2 = 19.00, settlement
 *   credit (no cash moves).
 * - A posted purchase invoice of 400.00, 150.00 paid from the
 *   bank.
 * - An expense of 500.00 accrued today, 200.00 paid from the
 *   bank.
 * - A transfer of 50.00 cashbox → bank; an owner drawing of
 *   300.00 from the bank; other income of 300.00 into the
 *   cashbox.
 *
 * Derived: net sales today 290.0000 (count 3, avg 96.6667);
 * collections 165.0000 (cash 100, InstaPay 65); unapplied 25.0000;
 * receivables 136.0000; payables 250.0000; expenses 500.0000;
 * profit 110.0000 on net revenue 290.0000, cost 180.0000;
 * cashbox 350.0000, bank 465.0000.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: Warehouse, 6: Customer, 7: Supplier, 8: Product, 9: Product, 10: Unit, 11: CashAccount, 12: CashAccount, 13: SalesInvoice, 14: SalesInvoice, 15: SalesInvoice, 16: SalesInvoice}
 */
function dbdBusiness(): array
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

    // Second product: its own category, its own piece unit, price
    // 19.00, cost 12.00, 50 on hand against a minimum of 60.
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

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل لوحة التحكم',
        'phone' => '01001234567',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);

    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    // All four invoices are posted TODAY first (the F8.6 overdue
    // rule would refuse a checkout once an invoice is overdue),
    // and only then is inv3 backdated to 2026-12-01.
    $inv1 = dbdCashSale($business, $owner, $warehouse, $customer, $p1, $piece, $cashbox);
    $inv2 = dbdCreditSale($business, $warehouse, $customer, $p2, $piece2, '5');
    $inv3 = dbdCreditSale($business, $warehouse, $customer, $p1, $piece, '10');
    $inv4 = dbdCreditSale($business, $warehouse, $customer, $p2, $piece2, '6');

    $inv3->update(['posted_at' => '2026-12-01 12:00:00']);

    dbdReceive($business, $owner, $customer, $inv3, '40.0000', 'dbd-collect-1', $bank, 'instapay');
    dbdReceive($business, $owner, $customer, null, '25.0000', 'dbd-advance-1', $bank, 'instapay');

    dbdCheque($business, $owner, $customer, $inv4);

    dbdReturn($business, $inv2, $customer, $warehouse, $p2, $piece2, '1');
    dbdPurchase($business, $owner, $supplier, $warehouse, $p1, $bank);
    dbdExpense($business, $owner, $bank);
    dbdTransfer($business, $owner, $cashbox, $bank, '50.0000');
    dbdOwnerTx($business, $owner, $bank, 'owner_drawing', '300.0000');
    dbdOwnerTx($business, $owner, $cashbox, 'other_income', '300.0000');

    return [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $supplier, $p1, $p2, $piece, $cashbox, $bank, $inv1, $inv2, $inv3, $inv4];
}

/** A draft invoice for $quantity pieces of $product. */
function dbdDraft(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        // The invoice belongs to the warehouse's branch — without
        // it, the branch comparison would see no sales at all.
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

/** A cash sale of 10× P1 = 100.00 paid into the cashbox. */
function dbdCashSale(Business $business, User $owner, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, CashAccount $cashbox): SalesInvoice
{
    $invoiceId = dbdDraft($business, $warehouse, $customer, $product, $piece, '10');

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
            'amount' => '100.0000',
        ]],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A credit sale of $quantity pieces (no receipt at sale time). */
function dbdCreditSale(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity): SalesInvoice
{
    $invoiceId = dbdDraft($business, $warehouse, $customer, $product, $piece, $quantity);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/**
 * A receipt of $amount into $account, allocated to $invoice when
 * given (a collection) and unallocated otherwise (an advance).
 */
function dbdReceive(Business $business, User $owner, Customer $customer, ?SalesInvoice $invoice, string $amount, string $key, CashAccount $account, string $methodCode): void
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

    // The payment belongs to the account's branch: the document
    // sequence is per-branch while the unique is business-wide, so
    // a null branch here would re-issue PAY-0001 and collide with
    // the checkout payment (the known F8.3 residual).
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
        'external_reference' => 'DBD-REF-1',
    ]], $allocations, $key, $owner);
}

/** A received cheque of 114.00 due 2026-12-10, settling $invoice in full. */
function dbdCheque(Business $business, User $owner, Customer $customer, SalesInvoice $invoice): void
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
function dbdReturn(Business $business, SalesInvoice $invoice, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity): void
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
function dbdPurchase(Business $business, User $owner, Supplier $supplier, Warehouse $warehouse, Product $product, CashAccount $bank): PurchaseInvoice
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
        'idempotency_key' => 'dbd-purchase-1',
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
        // bank_transfer requires a reference (like instapay).
        'external_reference' => 'DBD-REF-2',
    ]], [[
        'allocatable_type' => 'purchase_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => '150.0000',
    ]], 'dbd-supplier-pay-1', $owner);

    $invoice->refresh();

    return $invoice;
}

/** An expense of 500.00 accrued today, 200.00 of it paid from the bank. */
function dbdExpense(Business $business, User $owner, CashAccount $account): void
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
        // The expense belongs to the account's branch, like the
        // invoices above — otherwise the branch comparison sees
        // no expenses at all.
        'branch_id' => (int) $account->branch_id,
    ])->assertRedirect();

    $expenseId = (int) Expense::query()->latest('id')->firstOrFail()->getKey();

    post("/businesses/{$business->getKey()}/expenses/{$expenseId}/pay", [
        'cash_account_id' => $account->getKey(),
        'amount' => '200.0000',
    ])->assertRedirect();
}

/** A direct transfer of $amount from $from to $to (both movements at once). */
function dbdTransfer(Business $business, User $owner, CashAccount $from, CashAccount $to, string $amount): void
{
    $transfer = app(CreateInternalTransferAction::class)($business, [
        'from_account_id' => $from->getKey(),
        'to_account_id' => $to->getKey(),
        'amount' => $amount,
        'fee_amount' => '0.0000',
        'in_transit' => false,
    ], $owner);

    app(DispatchInternalTransferAction::class)($business, $transfer, $owner);
}

/**
 * An owner transaction of $amount on $account.
 *
 * @param  array<string, mixed>  $overrides
 */
function dbdOwnerTx(Business $business, User $owner, CashAccount $account, string $kind, string $amount, array $overrides = []): void
{
    $income = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '4500')
        ->firstOrFail();

    actingAs($owner);

    $payload = array_merge([
        'kind' => $kind,
        'cash_account_id' => $account->getKey(),
        // Only other_income takes a GL account (the revenue
        // account); a drawing derives 3200 in the action.
        'gl_account_id' => $kind === 'other_income' ? $income->getKey() : null,
        'amount' => $amount,
        'occurred_at' => '2026-12-03',
    ], $overrides);

    post("/businesses/{$business->getKey()}/owner-transactions", $payload)->assertRedirect();
}

/**
 * The dashboard JSON for $user on $business (today by default).
 *
 * @return array<string, mixed>
 */
function dbdJson(Business $business, User $user, string $query = ''): array
{
    actingAs($user);

    $response = getJson("/businesses/{$business->getKey()}/dashboard{$query}");
    $response->assertOk();

    return $response->json('dashboard');
}

it('reconciles the sales tile with the posted invoices and returns (E10.1)', function (): void {
    [$business, $owner] = dbdBusiness();
    $dashboard = dbdJson($business, $owner);

    expect($dashboard['sales']['net_sales'])->toBe('290.0000')
        ->and($dashboard['sales']['invoice_count'])->toBe(3)
        ->and($dashboard['sales']['average_invoice'])->toBe('96.6667')
        ->and($dashboard['sales']['refunds'])->toBe('19.0000')
        ->and($dashboard['sales']['basis'])->toBe('accrual');

    // The same figures straight from the models.
    $invoices = SalesInvoice::query()
        ->where('business_id', $business->getKey())
        ->where('status', SalesInvoice::STATUS_POSTED)
        ->whereDate('posted_at', '2026-12-03')
        ->get();
    $returns = SalesReturn::query()
        ->where('business_id', $business->getKey())
        ->where('status', SalesReturn::STATUS_POSTED)
        ->whereDate('created_at', '2026-12-03')
        ->get();

    expect($invoices->sum(fn ($invoice) => (float) $invoice->total_amount))->toBe(309.0)
        ->and($returns->sum(fn ($return) => (float) $return->total_amount))->toBe(19.0);

    // The sales trend carries the same day: Dec 1 has the backdated
    // invoice, Dec 2 is an explicit zero, Dec 3 is the net day.
    $trend = dbdJson($business, $owner, '?from=2026-12-01&to=2026-12-03')['sales_trend'];

    expect($trend)->toHaveCount(3)
        ->and($trend[0]['date'])->toBe('2026-12-01')
        ->and($trend[0]['net_sales'])->toBe('100.0000')
        ->and($trend[0]['invoice_count'])->toBe(1)
        ->and($trend[1]['date'])->toBe('2026-12-02')
        ->and($trend[1]['net_sales'])->toBe('0.0000')
        ->and($trend[1]['invoice_count'])->toBe(0)
        ->and($trend[2]['date'])->toBe('2026-12-03')
        ->and($trend[2]['net_sales'])->toBe('290.0000')
        ->and($trend[2]['invoice_count'])->toBe(3);
});

it('reconciles collections, methods and unapplied credits with the movement ledger (E10.1)', function (): void {
    [$business, $owner] = dbdBusiness();
    $dashboard = dbdJson($business, $owner);

    expect($dashboard['collections']['total'])->toBe('165.0000')
        ->and($dashboard['collections']['basis'])->toBe('cash')
        ->and($dashboard['collections']['by_method'])->toHaveCount(2);

    /** @var list<array<string, mixed>> $methodRows */
    $methodRows = $dashboard['collections']['by_method'];
    $byMethod = collect($methodRows)->keyBy('code');

    expect($byMethod['cash']['total'])->toBe('100.0000')
        ->and($byMethod['instapay']['total'])->toBe('65.0000')
        ->and($dashboard['unapplied_credits']['total'])->toBe('25.0000')
        ->and($dashboard['unapplied_credits']['count'])->toBe(1);

    // The same figures straight from the models: the unapplied
    // total is Σ Payment::unappliedAmount() over the unapplied
    // customer receipts.
    $unapplied = Payment::query()
        ->where('business_id', $business->getKey())
        ->where('payment_type', Payment::TYPE_RECEIPT)
        ->where('party_type', 'customer')
        ->where('status', Payment::STATUS_POSTED)
        ->get()
        ->sum(fn (Payment $payment) => (float) $payment->unappliedAmount());

    expect($unapplied)->toBe(25.0);
});

it('reconciles receivables, payables and expenses with their ledgers (E10.1)', function (): void {
    [$business, $owner] = dbdBusiness();
    $dashboard = dbdJson($business, $owner);

    expect($dashboard['receivables'])->toBe('136.0000')
        ->and($dashboard['payables'])->toBe('250.0000')
        ->and($dashboard['expenses'])->toBe('500.0000');

    $receivables = SalesInvoice::query()
        ->where('business_id', $business->getKey())
        ->where('status', SalesInvoice::STATUS_POSTED)
        ->get()
        ->sum(fn (SalesInvoice $invoice) => (float) $invoice->outstandingAmount());

    expect($receivables)->toBe(136.0);
});

it('reconciles gross profit with SalesProfitService and hides it without the permission (E10.1)', function (): void {
    [$business, $owner, $cashier] = dbdBusiness();
    $dashboard = dbdJson($business, $owner);

    expect($dashboard['gross_profit']['net_revenue'])->toBe('290.0000')
        ->and($dashboard['gross_profit']['cost'])->toBe('180.0000')
        ->and($dashboard['gross_profit']['profit'])->toBe('110.0000')
        ->and($dashboard['gross_profit']['margin_percent'])->toBe('38.00');

    // The same figure from the service itself, over the same
    // posted invoices.
    $invoices = SalesInvoice::query()
        ->where('business_id', $business->getKey())
        ->where('status', SalesInvoice::STATUS_POSTED)
        ->whereDate('posted_at', '2026-12-03')
        ->get();
    $profits = app(SalesProfitService::class)->forInvoices($business, $invoices);
    $profit = collect($profits)->sum(fn ($row) => (float) $row['profit']);

    expect($profit)->toBe(110.0);

    // A cashier holds no sales.view_profit: the key is null, never
    // a zero masquerading as a profit.
    expect(dbdJson($business, $cashier)['gross_profit'])->toBeNull();
});

it('reconciles every account balance with balanceFor and never merges currencies (E10.1)', function (): void {
    [$business, $owner, , , , , , , , , , $cashbox, $bank] = dbdBusiness();
    $dashboard = dbdJson($business, $owner);

    /** @var list<array<string, mixed>> $accountRows */
    $accountRows = $dashboard['accounts']['rows'];
    $rows = collect($accountRows)->keyBy('id');

    expect($rows)->toHaveCount(2)
        ->and($rows[(int) $cashbox->getKey()]['balance'])->toBe('350.0000')
        ->and($rows[(int) $bank->getKey()]['balance'])->toBe('465.0000')
        ->and($dashboard['accounts']['combined_total'])->toBe('815.0000')
        ->and($dashboard['accounts']['combined_currency'])->toBe('EGP');

    // The same figures from the ledger rule itself.
    expect(CashAccountMovement::balanceFor($cashbox))->toBe('350.0000')
        ->and(CashAccountMovement::balanceFor($bank))->toBe('465.0000');

    // A USD bank in the same business kills the combined total:
    // distinct currencies are never collapsed into one figure.
    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $cashbox->branch_id,
        'type' => CashAccount::TYPE_BANK,
        'currency' => 'USD',
        'opening_balance' => '100.0000',
    ]);

    $dashboard = dbdJson($business, $owner);

    /** @var list<array<string, mixed>> $accountRows */
    $accountRows = $dashboard['accounts']['rows'];
    $rows = collect($accountRows);

    expect($rows)->toHaveCount(3)
        ->and($dashboard['accounts']['combined_total'])->toBeNull();
});

it('reconciles flows and transfers with the movement ledger (E10.1)', function (): void {
    [$business, $owner] = dbdBusiness();
    $dashboard = dbdJson($business, $owner);

    /** @var list<array<string, mixed>> $flowRows */
    $flowRows = $dashboard['flows_by_account'];
    $flows = collect($flowRows)->keyBy('account_id');

    expect($flows->count())->toBe(2)
        ->and($flows->first()['inflows'])->toBe('400.0000')
        ->and($flows->first()['outflows'])->toBe('50.0000')
        ->and($flows->first()['net'])->toBe('350.0000')
        ->and($flows->last()['inflows'])->toBe('115.0000')
        ->and($flows->last()['outflows'])->toBe('650.0000')
        ->and($flows->last()['net'])->toBe('-535.0000')
        ->and($dashboard['transfers']['in'])->toBe('50.0000')
        ->and($dashboard['transfers']['out'])->toBe('50.0000');

    // Transfers appear ONLY on the transfer lines: the sales tile
    // is untouched by them (net sales is invoices minus returns).
    expect($dashboard['sales']['net_sales'])->toBe('290.0000');
});

it('shows stock alerts, due cheques and day-close variances (E10.1)', function (): void {
    [$business, $owner, , , , , , , , $p2, , , $bank] = dbdBusiness();
    $dashboard = dbdJson($business, $owner);

    expect($dashboard['stock_alerts']['count'])->toBe(1)
        ->and($dashboard['stock_alerts']['rows'][0]['product_id'])->toBe((int) $p2->getKey())
        ->and($dashboard['stock_alerts']['rows'][0]['on_hand'])->toBe('40.000')
        ->and($dashboard['stock_alerts']['rows'][0]['minimum_stock'])->toBe('60.000')
        ->and($dashboard['due_cheques']['count'])->toBe(1)
        ->and($dashboard['due_cheques']['total'])->toBe('114.0000')
        ->and($dashboard['due_cheques']['overdue_count'])->toBe(0)
        ->and($dashboard['variances'])->toBe([]);

    // A locked day-close with a −50.00 variance on the bank shows
    // up as a variance row with a link to the close.
    $close = app(DayCloseService::class)->createOrRefresh($business, '2026-12-03', $owner);
    app(DayCloseService::class)->recordActuals($close, [(int) $bank->getKey() => '415.0000'], $owner);
    app(DayCloseService::class)->lock($close, null, $owner);

    $dashboard = dbdJson($business, $owner);

    expect($dashboard['variances'])->toHaveCount(1)
        ->and($dashboard['variances'][0]['kind'])->toBe('day_close')
        ->and($dashboard['variances'][0]['variance'])->toBe('-50.0000')
        ->and($dashboard['variances'][0]['url'])->toContain("/day-closes/{$close->getKey()}");
});

it('reconciles top products, category mix and branch comparison (E10.1)', function (): void {
    [$business, $owner, , , , , , , $p1, $p2] = dbdBusiness();
    $dashboard = dbdJson($business, $owner);

    expect($dashboard['top_products'][0]['product_id'])->toBe((int) $p2->getKey())
        ->and($dashboard['top_products'][0]['revenue'])->toBe('209.0000')
        ->and($dashboard['top_products'][0]['quantity'])->toBe('11.000')
        ->and($dashboard['top_products'][1]['product_id'])->toBe((int) $p1->getKey())
        ->and($dashboard['top_products'][1]['revenue'])->toBe('100.0000')
        ->and($dashboard['top_products'][1]['quantity'])->toBe('10.000');

    // The category mix sums to the period's net revenue (invoice
    // totals minus tax — everything here is tax exempt).
    /** @var list<array<string, mixed>> $mixRows */
    $mixRows = $dashboard['category_mix'];
    $mixTotal = collect($mixRows)->sum(fn ($row) => (float) $row['revenue']);

    expect($mixTotal)->toBe(309.0)
        ->and($dashboard['category_mix'])->toHaveCount(2);

    // The branch comparison splits the branch with activity from
    // a second, empty branch (which carries explicit zeros).
    $branch2 = createBranch(['business_id' => $business->getKey()]);
    $dashboard = dbdJson($business, $owner);
    /** @var list<array<string, mixed>> $branchRows */
    $branchRows = $dashboard['branch_comparison'];
    $comparison = collect($branchRows)->keyBy('branch_id');

    expect($comparison)->toHaveCount(2)
        ->and($comparison->first()['net_sales'])->toBe('290.0000')
        ->and($comparison->first()['collections'])->toBe('165.0000')
        ->and($comparison->first()['expenses'])->toBe('500.0000')
        ->and($comparison[(int) $branch2->getKey()]['net_sales'])->toBe('0.0000')
        ->and($comparison[(int) $branch2->getKey()]['collections'])->toBe('0.0000')
        ->and($comparison[(int) $branch2->getKey()]['expenses'])->toBe('0.0000');
});

it('scopes accounts to the viewer and guards the page (E10.1)', function (): void {
    [$business, $owner, $cashier, , , , , , , , , $cashbox, $bank] = dbdBusiness();

    // A cashier scoped to the first branch sees only that
    // branch's accounts, with their balances.
    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_CASHIER, branchId: (int) $cashbox->branch_id);

    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => createBranch(['business_id' => $business->getKey()])->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'currency' => 'USD',
        'opening_balance' => '100.0000',
    ]);

    $dashboard = dbdJson($business, $scoped);
    /** @var list<array<string, mixed>> $accountRows */
    $accountRows = $dashboard['accounts']['rows'];
    $rows = collect($accountRows)->keyBy('id');

    expect($rows)->toHaveCount(2)
        ->and($rows[(int) $cashbox->getKey()]['balance'])->toBe('350.0000')
        ->and($rows[(int) $bank->getKey()]['balance'])->toBe('465.0000')
        ->and($dashboard['accounts']['combined_total'])->toBe('815.0000');

    // The owner sees all three accounts and no combined total
    // (EGP + USD never merge).
    expect(dbdJson($business, $owner)['accounts']['combined_total'])->toBeNull();

    // A member with no role holds no dashboard.view: 403.
    $roleless = createUser();
    BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $roleless->getKey(),
        'status' => BusinessMember::STATUS_ACTIVE,
        'invited_at' => now(),
        'joined_at' => now(),
    ]);
    actingAs($roleless);
    getJson("/businesses/{$business->getKey()}/dashboard")->assertForbidden();

    // A non-member gets 404, not 403.
    actingAs(createUser());
    getJson("/businesses/{$business->getKey()}/dashboard")->assertNotFound();
});

it('drills down from the tiles to the exact rows that sum to the tile (E10.4)', function (): void {
    [$business, $owner, , , , , , , , , , , , $inv1, $inv2, , $inv4] = dbdBusiness();
    $dashboard = dbdJson($business, $owner);

    // The sales tile drills to the sales invoices index filtered
    // to today: exactly the three invoices posted today, and
    // their totals minus the refunds tile equal the net sales
    // tile (the backdated invoice is NOT in today's rows).
    actingAs($owner);
    get($dashboard['drill_down_urls']['sales'])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesInvoices')
            ->where('invoices', function ($invoices) use ($inv1, $inv2, $inv4): bool {
                /** @var list<array<string, mixed>> $rows */
                $rows = $invoices['data'];
                $ids = collect($rows)->pluck('id')->sort()->values()->all();
                $total = collect($rows)->sum(fn ($row) => (float) $row['total_amount']);

                return $ids === [(int) $inv1->getKey(), (int) $inv2->getKey(), (int) $inv4->getKey()]
                    && $total === 309.0;
            }));

    expect(309.0 - (float) $dashboard['sales']['refunds'])->toBe((float) $dashboard['sales']['net_sales']);

    // The collections tile drills to the movement search filtered
    // to both receipt types: exactly the three receipts, and
    // their signed amounts sum to the tile total.
    get($dashboard['drill_down_urls']['collections'])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/CashAccounts/Search')
            ->where('movements', function ($movements): bool {
                /** @var list<array<string, mixed>> $rows */
                $rows = $movements['data'];

                return count($rows) === 3
                    && collect($rows)->sum(fn ($row) => (float) $row['signed_amount']) === 165.0
                    && collect($rows)->pluck('movement_type')->sort()->values()->all() === ['customer_advance', 'customer_collection', 'customer_collection'];
            }));
});

it('renders the dashboard page and refuses a future period', function (): void {
    [$business, $owner] = dbdBusiness();

    actingAs($owner);
    get("/businesses/{$business->getKey()}/dashboard")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Dashboard/Show')
            ->where('dashboard', fn ($dashboard) => $dashboard['sales']['net_sales'] === '290.0000'));

    getJson("/businesses/{$business->getKey()}/dashboard?from=2026-12-04&to=2026-12-04")
        ->assertStatus(422);
});
