<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\ReportService;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Consignment\Models\ConsignmentReceipt;
use App\Modules\Consignment\Models\ConsignmentReceiptLine;
use App\Modules\Consignment\Models\ConsignmentReturn;
use App\Modules\Fx\Services\SupplierBalanceService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-05 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** A business with a 10.00 Retail product, a supplier, and a consignment warehouse of that supplier. */
/** @return array{0: Business, 1: User, 2: Product, 3: Unit, 4: Branch, 5: Supplier, 6: Warehouse, 7: Customer} */
function cnsBusiness(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['barcode' => '6221234567890']);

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

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'warehouse_type' => Warehouse::TYPE_CONSIGNMENT,
        'supplier_id' => $supplier->getKey(),
    ]);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_INSTAPAY,
        'opening_balance' => '1000.0000',
    ]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer];
}

/** Creates + receives a consignment receipt of $quantity pieces at $cost each. */
function cnsReceipt(Business $business, Supplier $supplier, Warehouse $warehouse, Product $product, Unit $piece, string $quantity = '10', string $cost = '6.0000'): ConsignmentReceipt
{
    $response = postJson("/businesses/{$business->getKey()}/consignment/receipts", [
        'supplier_id' => (int) $supplier->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'quantity' => $quantity,
            'agreed_unit_cost' => $cost,
        ]],
    ]);
    $response->assertRedirect();
    $receipt = ConsignmentReceipt::query()->where('business_id', $business->getKey())->latest('id')->firstOrFail();
    $receiptId = (int) $receipt->getKey();

    post("/businesses/{$business->getKey()}/consignment/receipts/{$receiptId}/receive", [])
        ->assertRedirect();

    return ConsignmentReceipt::query()->findOrFail($receiptId);
}

/** Posts a sales invoice for 10 pieces (exactly 100.00, no tax) from the consignment warehouse. */
function cnsPostedInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity = '10'): SalesInvoice
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => $quantity,
        ]],
    ]);
    $response->assertCreated();
    $invoiceId = (int) $response->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** Posts a sales return of $quantity pieces against the invoice (restock). */
function cnsReturn(Business $business, SalesInvoice $invoice, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity): SalesReturn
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

    postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/post", [])
        ->assertOk();

    return SalesReturn::query()->findOrFail($returnId);
}

/** @return list<JournalEntryLine> */
function cnsJournalLines(Business $business, string $sourceType, int $sourceId): array
{
    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', $sourceType)
        ->where('source_id', $sourceId)
        ->firstOrFail();

    return JournalEntryLine::query()->where('journal_entry_id', $journal->getKey())->get()->all();
}

test('a consignment receipt creates lots with no journal and no payable', function (): void {
    [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer] = cnsBusiness();

    $receipt = cnsReceipt($business, $supplier, $warehouse, $product, $piece);

    expect($receipt->status)->toBe('received')
        ->and($receipt->document_number)->toBe('CR-0001');

    $lot = $receipt->lines()->firstOrFail();
    expect($lot->quantity_remaining)->toBe('10.000')
        ->and($lot->agreed_unit_cost)->toBe('6.0000');

    // The stock is on hand in the consignment warehouse…
    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);
    expect($balance->on_hand)->toBe('10.000');

    // …but no journal posted and no payable exists.
    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0)
        ->and(PurchaseInvoice::query()->where('business_id', $business->getKey())->count())->toBe(0)
        ->and(app(SupplierBalanceService::class)->balancesFor($business, $supplier))->toBe([]);
});

test('a consignment sale posts no COGS and creates the payable at the agreed cost', function (): void {
    [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer] = cnsBusiness();

    cnsReceipt($business, $supplier, $warehouse, $product, $piece);
    $invoice = cnsPostedInvoice($business, $customer, $warehouse, $product, $piece);

    // The sales journal is revenue only — no COGS, no inventory.
    $salesLines = cnsJournalLines($business, 'sales_invoice', (int) $invoice->getKey());
    expect($salesLines)->toHaveCount(2);

    // The payable is a posted consignment purchase invoice at the agreed cost.
    $payable = PurchaseInvoice::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($payable->is_consignment)->toBeTrue()
        ->and($payable->status)->toBe('posted')
        ->and($payable->total_amount)->toBe('60.0000')
        ->and((int) $invoice->fresh()->consignment_purchase_invoice_id)->toBe((int) $payable->getKey());

    // Its journal is Dr COGS / Cr Payables.
    $payableLines = cnsJournalLines($business, 'purchase_invoice', (int) $payable->getKey());
    expect($payableLines)->toHaveCount(2);
    $cogs = $payableLines[0];
    $payables = $payableLines[1];
    expect((string) $cogs->debit)->toBe('60.0000')
        ->and((string) $payables->credit)->toBe('60.0000');

    // The lot is fully consumed and the supplier balance shows the payable.
    expect($payable->supplier_id)->toBe((int) $supplier->getKey());
    $lot = ConsignmentReceiptLine::query()->firstOrFail();
    expect($lot->quantity_remaining)->toBe('0.000');

    $balances = app(SupplierBalanceService::class)->balancesFor($business, $supplier);
    expect($balances)->toHaveCount(1)
        ->and($balances[0]['outstanding'])->toBe('60.0000');
});

test('a sale consumes the lots FIFO across two receipts', function (): void {
    [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer] = cnsBusiness();

    cnsReceipt($business, $supplier, $warehouse, $product, $piece, '5', '5.0000');
    cnsReceipt($business, $supplier, $warehouse, $product, $piece, '5', '7.0000');

    cnsPostedInvoice($business, $customer, $warehouse, $product, $piece, '7');

    // 5 × 5.00 + 2 × 7.00 = 39.0000.
    $payable = PurchaseInvoice::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($payable->total_amount)->toBe('39.0000');

    $lots = ConsignmentReceiptLine::query()->orderBy('id')->get();
    expect($lots[0]->quantity_remaining)->toBe('0.000')
        ->and($lots[1]->quantity_remaining)->toBe('3.000');
});

test('an unsold return takes stock back with no journal', function (): void {
    [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer] = cnsBusiness();

    $receipt = cnsReceipt($business, $supplier, $warehouse, $product, $piece);
    $lot = $receipt->lines()->firstOrFail();

    $response = postJson("/businesses/{$business->getKey()}/consignment/returns", [
        'supplier_id' => (int) $supplier->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'reason' => 'Unsold',
        'lines' => [[
            'consignment_receipt_line_id' => (int) $lot->getKey(),
            'quantity' => '4',
        ]],
    ]);
    $response->assertRedirect();
    $returnId = (int) ConsignmentReturn::query()->where('business_id', $business->getKey())->latest('id')->firstOrFail()->getKey();

    post("/businesses/{$business->getKey()}/consignment/returns/{$returnId}/post", [])
        ->assertRedirect();

    expect(ConsignmentReturn::query()->findOrFail($returnId)->status)->toBe('posted')
        ->and($lot->fresh()->quantity_remaining)->toBe('6.000');

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);
    expect($balance->on_hand)->toBe('6.000')
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

test('a customer return restores the lots and reverses the payable', function (): void {
    [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer] = cnsBusiness();

    cnsReceipt($business, $supplier, $warehouse, $product, $piece);
    $invoice = cnsPostedInvoice($business, $customer, $warehouse, $product, $piece);

    $salesReturn = cnsReturn($business, $invoice, $customer, $warehouse, $product, $piece, '4');

    // The sales return journal is revenue only — no inventory / COGS lines.
    $returnLines = cnsJournalLines($business, 'sales_return', (int) $salesReturn->getKey());
    expect($returnLines)->toHaveCount(2);

    // The lots are restored and the payable fell by 4 × 6.00 = 24.0000.
    expect(ConsignmentReceiptLine::query()->firstOrFail()->quantity_remaining)->toBe('4.000');

    $payable = PurchaseInvoice::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($payable->returnedAmount())->toBe('24.0000');

    $balances = app(SupplierBalanceService::class)->balancesFor($business, $supplier);
    expect($balances)->toHaveCount(1)
        ->and($balances[0]['outstanding'])->toBe('36.0000');
});

test('a supplier payment settles the consignment payable', function (): void {
    [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer] = cnsBusiness();

    cnsReceipt($business, $supplier, $warehouse, $product, $piece);
    $invoice = cnsPostedInvoice($business, $customer, $warehouse, $product, $piece);

    $payable = PurchaseInvoice::query()->where('business_id', $business->getKey())->firstOrFail();

    $cashbox = CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_INSTAPAY)->firstOrFail();
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'instapay')->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => (int) $supplier->getKey(),
        'total_amount' => '60.0000',
        'currency' => 'EGP',
        'payment_date' => '2026-12-05',
        'notes' => null,
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '60.0000',
        'external_reference' => 'INSTAPAY-001',
    ]], [[
        'allocatable_type' => 'purchase_invoice',
        'allocatable_id' => (int) $payable->getKey(),
        'allocated_amount' => '60.0000',
    ]], (string) Str::uuid(), $owner);

    expect(app(SupplierBalanceService::class)->balancesFor($business, $supplier))->toBe([]);
});

test('the consignment boundary refuses ordinary receipts, transfers and short sales', function (): void {
    [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer] = cnsBusiness();

    // An ordinary purchase receipt into the consignment warehouse is refused.
    expect(fn () => app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => (int) $supplier->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
            'unit_cost' => '5.0000',
        ]],
    ], $owner))->toThrow(ValidationException::class);

    // A direct movement into the consignment warehouse is refused.
    expect(fn () => app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_invoice',
        'unit_quantity' => '1',
        'unit_cost' => '5.0000',
    ], $owner))->toThrow(ValidationException::class);

    // A sale with no consignment stock is refused at posting.
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ]);
    $response->assertCreated();
    $invoiceId = (int) $response->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(422);
});

test('cancelling a consignment sale is refused', function (): void {
    [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer] = cnsBusiness();

    cnsReceipt($business, $supplier, $warehouse, $product, $piece);
    $invoice = cnsPostedInvoice($business, $customer, $warehouse, $product, $piece);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/cancel", [
        'cancel_reason' => 'Changed my mind',
    ])->assertStatus(422);
});

test('the consignment gate allows the manager and refuses the cashier and other tenants', function (): void {
    [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer] = cnsBusiness();

    $manager = createUser();
    addMemberWithRole($manager, $business, 'manager', branchId: (int) $branch->getKey());
    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier', branchId: (int) $branch->getKey());

    actingAs($manager);
    get("/businesses/{$business->getKey()}/consignment")->assertOk();

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/consignment")->assertForbidden();

    $other = createBusinessFor(createUser());
    actingAs($owner);
    get("/businesses/{$other->getKey()}/consignment")->assertNotFound();
});

test('the consignment reports show the stock and the amounts due', function (): void {
    [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer] = cnsBusiness();

    cnsReceipt($business, $supplier, $warehouse, $product, $piece);
    cnsPostedInvoice($business, $customer, $warehouse, $product, $piece);

    $stock = app(ReportService::class)->run(
        $business, 'consignment_stock', '2026-12-01', '2026-12-05', null, $owner,
    );
    expect($stock['rows'])->toHaveCount(0)
        ->and($stock['totals']['value_amount'])->toBe('0.0000');

    $due = app(ReportService::class)->run(
        $business, 'consignment_due', '2026-12-01', '2026-12-05', null, $owner,
    );
    expect($due['rows'])->toHaveCount(1)
        ->and($due['rows'][0]['outstanding'])->toBe('60.0000')
        ->and($due['totals']['outstanding'])->toBe('60.0000');
});

test('batch D: index and show pages carry total value, sku and dates, lookup finds by sku, print renders', function (): void {
    [$business, $owner, $product, $piece, $branch, $supplier, $warehouse, $customer] = cnsBusiness();

    $receipt = cnsReceipt($business, $supplier, $warehouse, $product, $piece);
    $lot = $receipt->lines()->firstOrFail();

    postJson("/businesses/{$business->getKey()}/consignment/returns", [
        'supplier_id' => (int) $supplier->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'reason' => 'Unsold',
        'lines' => [[
            'consignment_receipt_line_id' => (int) $lot->getKey(),
            'quantity' => '4',
        ]],
    ])->assertRedirect();
    $returnId = (int) ConsignmentReturn::query()->where('business_id', $business->getKey())->latest('id')->firstOrFail()->getKey();

    // 10 pieces at 6.0000 = 60.0000; the return is 4 at 6.0000.
    get("/businesses/{$business->getKey()}/consignment")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Consignment/Index')
            ->where('receipts.data.0.total_value', '60.0000')
            ->where('receipts.data.0.created_at', '2026-12-05')
            ->where('returns.data.0.total_value', '24.0000')
            ->where('stock.0.sku', $product->sku));

    get("/businesses/{$business->getKey()}/consignment/receipts/{$receipt->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Consignment/ShowReceipt')
            ->where('receipt.total_value', '60.0000')
            ->where('receipt.created_at', '2026-12-05')
            ->where('receipt.lines.0.sku', $product->sku)
            ->where('receipt.lines.0.line_total', '60.0000'));

    get("/businesses/{$business->getKey()}/consignment/returns/{$returnId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Consignment/ShowReturn')
            ->where('return.total_value', '24.0000')
            ->where('return.lines.0.sku', $product->sku)
            ->where('return.lines.0.agreed_unit_cost', '6.0000')
            ->where('return.lines.0.line_total', '24.0000'));

    get("/businesses/{$business->getKey()}/consignment/product-lookup?q={$product->sku}")
        ->assertOk()
        ->assertJsonPath('products.0.id', (int) $product->getKey())
        ->assertJsonPath('products.0.sku', $product->sku);

    get("/businesses/{$business->getKey()}/consignment/receipts/{$receipt->getKey()}/print")
        ->assertOk()
        ->assertSee($receipt->document_number)
        ->assertSee('60.00')
        ->assertDontSee('60.0000');

    get("/businesses/{$business->getKey()}/consignment/returns/{$returnId}/print")
        ->assertOk()
        ->assertSee('24.00');
});
