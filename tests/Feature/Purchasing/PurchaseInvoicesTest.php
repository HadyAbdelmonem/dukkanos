<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\put;

/** @return array{0: Business, 1: User, 2: Warehouse} */
function purchaseBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner, $warehouse];
}

/** @param array<string, mixed> $overrides */
function purchaseSupplier(Business $business, array $overrides = []): Supplier
{
    return Supplier::factory()->create(array_merge([
        'business_id' => $business->getKey(),
    ], $overrides));
}

/** @param array<string, mixed> $overrides */
function purchaseProduct(Business $business, array $overrides = []): Product
{
    return createProduct(array_merge([
        'business_id' => $business->getKey(),
    ], $overrides));
}

/** @return array{0: Unit, 1: Unit, 2: ProductUnit} */
function purchaseUnits(Business $business, Product $product, string $factor = '12'): array
{
    $base = Unit::factory()->create(['business_id' => $business->getKey(), 'name_ar' => 'قطعة']);
    $carton = Unit::factory()->create(['business_id' => $business->getKey(), 'name_ar' => 'كرتونة']);

    ProductUnit::factory()->create([
        'product_id' => $product->getKey(),
        'unit_id' => $base->getKey(),
        'unit_role' => ProductUnit::ROLE_BASE,
        'conversion_factor' => '1',
    ]);
    $cartonRow = ProductUnit::factory()->create([
        'product_id' => $product->getKey(),
        'unit_id' => $carton->getKey(),
        'unit_role' => ProductUnit::ROLE_PURCHASING,
        'conversion_factor' => $factor,
    ]);

    return [$base, $carton, $cartonRow];
}

/** @param list<array<string, mixed>> $lines
 * @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function invoicePayload(int $supplierId, ?int $warehouseId, array $lines, array $overrides = []): array
{
    return array_merge([
        'supplier_id' => $supplierId,
        'warehouse_id' => $warehouseId,
        'branch_id' => null,
        'freight_amount' => '0',
        'freight_allocation' => 'by_value',
        'discount_amount' => '0',
        'is_tax_inclusive' => false,
        'notes' => null,
        'lines' => $lines,
    ], $overrides);
}

/** @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function invoiceLine(int $productId, array $overrides = []): array
{
    return array_merge([
        'product_id' => $productId,
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '10',
        'unit_cost' => '25',
        'discount_amount' => '0',
    ], $overrides);
}

/** @param array<string, mixed> $payload */
function createDraft(Business $business, array $payload): PurchaseInvoice
{
    post("/businesses/{$business->getKey()}/purchasing/invoices", $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    return PurchaseInvoice::query()->latest('id')->firstOrFail();
}

/** @return TestResponse<RedirectResponse> */
function postInvoice(Business $business, int $invoiceId, string $key = 'test-key-1'): TestResponse
{
    return post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoiceId}/post", [
        'idempotency_key' => $key,
    ]);
}

it('creates a draft with server-computed totals', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $productA = purchaseProduct($business);
    $productB = purchaseProduct($business);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($productA->getKey(), ['unit_quantity' => '10', 'unit_cost' => '25']),
        invoiceLine($productB->getKey(), ['unit_quantity' => '4', 'unit_cost' => '100']),
    ], ['freight_amount' => '50']));

    expect($invoice->document_number)->toBe('PI-0001')
        ->and($invoice->status)->toBe('draft')
        ->and($invoice->total_amount)->toBe('700.0000')
        ->and($invoice->lines)->toHaveCount(2)
        // Line A carries 250 of the 650 net, so its freight share is
        // 19.2308 and its landed cost is (250 + 19.2308) / 10.
        ->and($invoice->lines->firstWhere('product_id', $productA->getKey())->cost_snapshot)->toBe('26.9231');
});

it('edits a draft and recomputes the total', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '25']),
    ]));

    put("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}", invoicePayload(
        $supplier->getKey(), $warehouse->getKey(),
        [invoiceLine($product->getKey(), ['unit_quantity' => '20', 'unit_cost' => '25'])],
        ['freight_amount' => '30'],
    ))->assertRedirect();

    $invoice->refresh();

    expect($invoice->total_amount)->toBe('530.0000')
        ->and($invoice->lines[0]->unit_quantity)->toBe('20.000');
});

it('posts the receipt, the stock and the balanced journal', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '25']),
    ], ['freight_amount' => '50']));

    postInvoice($business, $invoice->getKey())->assertRedirect()->assertSessionHasNoErrors();

    $invoice->refresh();

    expect($invoice->status)->toBe('posted')
        ->and($invoice->posted_at)->not->toBeNull()
        ->and($invoice->total_amount)->toBe('300.0000');

    $balance = StockBalance::balanceFor($business->getKey(), $warehouse->getKey(), $product->getKey(), null);
    expect($balance->on_hand)->toBe('10.000')
        ->and($balance->average_cost)->toBe('30.0000');

    $movement = StockMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'purchase_invoice')
        ->firstOrFail();
    expect($movement->movement_type)->toBe(StockMovement::TYPE_PURCHASE_RECEIPT)
        ->and($movement->base_quantity)->toBe('10.000')
        ->and($movement->unit_cost)->toBe('30.0000');

    expect(PurchaseReceipt::query()->where('purchase_invoice_id', $invoice->getKey())->count())->toBe(1);

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'purchase_invoice')
        ->firstOrFail();
    $lines = $journal->lines()->with('account')->get();
    $inventory = $lines->firstWhere('account.code', '1310');
    $payables = $lines->firstWhere('account.code', '2110');
    expect($inventory->debit)->toBe('300.0000')
        ->and($payables->credit)->toBe('300.0000')
        ->and($lines->sum(fn ($line) => (float) $line->debit))->toBe(300.0)
        ->and($lines->sum(fn ($line) => (float) $line->credit))->toBe(300.0);
    expect($invoice->allocatedAmount())->toBe('0.0000');
});

it('allocates freight by value exactly, with no cent lost', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $productA = purchaseProduct($business);
    $productB = purchaseProduct($business);
    $productC = purchaseProduct($business);

    // Three equal lines (100 each) and freight 10: a plain
    // 4dp split gives 3.3333 each (sum 9.9999) — the
    // largest-line remainder (0.0001) must land on one
    // line so the shares sum to 10 exactly.
    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($productA->getKey(), ['unit_quantity' => '10', 'unit_cost' => '10']),
        invoiceLine($productB->getKey(), ['unit_quantity' => '10', 'unit_cost' => '10']),
        invoiceLine($productC->getKey(), ['unit_quantity' => '10', 'unit_cost' => '10']),
    ], ['freight_amount' => '10']));

    $freightSum = $invoice->lines->sum(fn ($line) => (float) $line->allocated_freight_amount);
    expect($freightSum)->toBe(10.0);

    $lineA = $invoice->lines->firstWhere('product_id', $productA->getKey());
    expect($lineA->allocated_freight_amount)->toBe('3.3334')
        ->and($lineA->cost_snapshot)->toBe('10.3333');
});

it('allocates freight by quantity exactly', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $productA = purchaseProduct($business);
    $productB = purchaseProduct($business);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($productA->getKey(), ['unit_quantity' => '10', 'unit_cost' => '10']),
        invoiceLine($productB->getKey(), ['unit_quantity' => '30', 'unit_cost' => '10']),
    ], ['freight_amount' => '80', 'freight_allocation' => 'by_quantity']));

    expect($invoice->lines->firstWhere('product_id', $productA->getKey())->allocated_freight_amount)->toBe('20.0000')
        ->and($invoice->lines->firstWhere('product_id', $productB->getKey())->allocated_freight_amount)->toBe('60.0000');
});

it('reconciles line and invoice discounts with the journal', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $productA = purchaseProduct($business);
    $productB = purchaseProduct($business);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($productA->getKey(), ['unit_quantity' => '10', 'unit_cost' => '20', 'discount_amount' => '10']),
        invoiceLine($productB->getKey(), ['unit_quantity' => '5', 'unit_cost' => '40']),
    ], ['discount_amount' => '50']));

    // Nets: A 190, B 200 — the 50 invoice discount splits 24.3590 / 25.6410.
    $discountSum = $invoice->lines->sum(fn ($line) => (float) $line->allocated_discount_amount);
    expect($discountSum)->toBe(50.0)
        ->and($invoice->total_amount)->toBe('340.0000');

    postInvoice($business, $invoice->getKey())->assertRedirect()->assertSessionHasNoErrors();

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'purchase_invoice')
        ->firstOrFail();
    $lines = $journal->lines()->with('account')->get();
    expect($lines->firstWhere('account.code', '1310')->debit)->toBe('340.0000')
        ->and($lines->firstWhere('account.code', '2110')->credit)->toBe('340.0000');
});

it('extracts VAT from inclusive prices', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business, ['tax_class' => 'standard']);

    TaxRate::create([
        'business_id' => $business->getKey(),
        'name' => 'ضريبة 14%',
        'rate' => '14',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
    ]);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '114']),
    ], ['is_tax_inclusive' => true]));

    // 10 × 114 = 1140 gross → net 1000, VAT 140.
    expect($invoice->total_amount)->toBe('1140.0000')
        ->and($invoice->lines[0]->tax_amount)->toBe('140.0000');

    postInvoice($business, $invoice->getKey())->assertRedirect()->assertSessionHasNoErrors();

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'purchase_invoice')
        ->firstOrFail();
    $lines = $journal->lines()->with('account')->get();
    expect($lines->firstWhere('account.code', '1310')->debit)->toBe('1000.0000')
        ->and($lines->firstWhere('account.code', '1510')->debit)->toBe('140.0000')
        ->and($lines->firstWhere('account.code', '2110')->credit)->toBe('1140.0000');

    $balance = StockBalance::balanceFor($business->getKey(), $warehouse->getKey(), $product->getKey(), null);
    expect($balance->average_cost)->toBe('100.0000');
});

it('adds VAT on top of exclusive prices', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business, ['tax_class' => 'standard']);

    TaxRate::create([
        'business_id' => $business->getKey(),
        'name' => 'ضريبة 14%',
        'rate' => '14',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
    ]);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '100']),
    ]));

    expect($invoice->total_amount)->toBe('1140.0000')
        ->and($invoice->lines[0]->tax_amount)->toBe('140.0000');
});

it('never trusts a client-supplied total', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    $payload = invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '25']),
    ]);
    $payload['total_amount'] = '1.00';

    $invoice = createDraft($business, $payload);

    expect($invoice->total_amount)->toBe('250.0000');
});

it('re-posting with the same key returns the original, a different key conflicts', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '25']),
    ]));

    postInvoice($business, $invoice->getKey(), 'key-1')->assertRedirect()->assertSessionHasNoErrors();

    $movementsAfterFirst = StockMovement::query()->where('business_id', $business->getKey())->count();
    $journalsAfterFirst = JournalEntry::query()->where('business_id', $business->getKey())->count();

    // The same key replays the original — nothing is posted twice.
    postInvoice($business, $invoice->getKey(), 'key-1')->assertRedirect()->assertSessionHasNoErrors();
    expect(StockMovement::query()->where('business_id', $business->getKey())->count())->toBe($movementsAfterFirst)
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe($journalsAfterFirst);

    // A different key on an already-posted invoice is a conflict.
    postInvoice($business, $invoice->getKey(), 'key-2')->assertSessionHasErrors('idempotency_key');
});

it('rolls everything back when the journal cannot post', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '25']),
    ]));

    // Unmap the inventory role: the posting must refuse AFTER the
    // stock work would have happened — nothing may persist.
    $mapping = AccountMapping::query()
        ->where('business_id', $business->getKey())
        ->where('system_role', 'inventory')
        ->firstOrFail();
    $mapping->delete();

    postInvoice($business, $invoice->getKey())->assertSessionHasErrors('invoice');

    $invoice->refresh();

    expect($invoice->status)->toBe('draft')
        ->and(StockMovement::query()->where('business_id', $business->getKey())->count())->toBe(0)
        ->and(PurchaseReceipt::query()->where('business_id', $business->getKey())->count())->toBe(0)
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);

    // Restoring the mapping lets the same invoice post cleanly.
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    postInvoice($business, $invoice->getKey())->assertRedirect()->assertSessionHasNoErrors();
    expect($invoice->fresh()->status)->toBe('posted');
});

it('refuses foreign suppliers, duplicate lines and posting without a warehouse', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    $foreignOwner = createUser();
    $foreign = createBusinessFor($foreignOwner);
    $foreignSupplier = purchaseSupplier($foreign);

    post("/businesses/{$business->getKey()}/purchasing/invoices", invoicePayload(
        $foreignSupplier->getKey(), $warehouse->getKey(),
        [invoiceLine($product->getKey())],
    ))->assertSessionHasErrors('supplier_id');

    post("/businesses/{$business->getKey()}/purchasing/invoices", invoicePayload(
        $supplier->getKey(), $warehouse->getKey(),
        [invoiceLine($product->getKey()), invoiceLine($product->getKey())],
    ))->assertSessionHasErrors('lines');

    $noWarehouse = createDraft($business, invoicePayload($supplier->getKey(), null, [
        invoiceLine($product->getKey()),
    ]));
    postInvoice($business, $noWarehouse->getKey())->assertSessionHasErrors('warehouse_id');
});

it('posts the movement cost per base unit for a carton line', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);
    [$base, $carton, $cartonRow] = purchaseUnits($business, $product, '12');

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), [
            'unit_id' => $carton->getKey(),
            'unit_quantity' => '2',
            'unit_cost' => '120',
        ]),
    ]));

    // 2 cartons × 12 = 24 base units; the landed cost is 10 per piece.
    expect($invoice->lines[0]->base_quantity)->toBe('24.000')
        ->and($invoice->lines[0]->cost_snapshot)->toBe('10.0000');

    postInvoice($business, $invoice->getKey())->assertRedirect()->assertSessionHasNoErrors();

    $balance = StockBalance::balanceFor($business->getKey(), $warehouse->getKey(), $product->getKey(), null);
    expect($balance->on_hand)->toBe('24.000')
        ->and($balance->average_cost)->toBe('10.0000');

    $movement = StockMovement::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();
    expect($movement->unit_quantity)->toBe('2.000')
        ->and($movement->conversion_factor_snapshot)->toBe('12.00000000')
        ->and($movement->unit_cost)->toBe('10.0000');
});

it('forbids posting without purchase.manage', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey()),
    ]));

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    postInvoice($business, $invoice->getKey())->assertForbidden();
});

it('filters the purchase invoice list by created date', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    $old = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey()),
    ]));
    // created_at is not fillable: backdate via the query builder.
    PurchaseInvoice::query()->whereKey($old->getKey())->update(['created_at' => now()->subDays(10)]);

    $recent = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey()),
    ]));
    PurchaseInvoice::query()->whereKey($recent->getKey())->update(['created_at' => now()->subDays(1)]);

    // No filter: both invoices.
    get("/businesses/{$business->getKey()}/purchasing/invoices")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices.data', 2));

    // From 5 days ago: only the recent one.
    get("/businesses/{$business->getKey()}/purchasing/invoices?date_from=".now()->subDays(5)->toDateString())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $recent->getKey())
            ->where('filters.date_from', now()->subDays(5)->toDateString()));

    // Up to 5 days ago: only the old one.
    get("/businesses/{$business->getKey()}/purchasing/invoices?date_to=".now()->subDays(5)->toDateString())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $old->getKey())
            ->where('filters.date_to', now()->subDays(5)->toDateString()));

    // A range covering both.
    get("/businesses/{$business->getKey()}/purchasing/invoices?date_from=".now()->subDays(11)->toDateString().'&date_to='.now()->toDateString())
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices.data', 2));
});

it('looks products up by name with last cost and available stock', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business, ['name_ar' => 'قاطع شنايدر 16 أمبير', 'sku' => 'S201C16']);
    purchaseUnits($business, $product);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '136']),
    ]));
    postInvoice($business, $invoice->getKey())->assertRedirect()->assertSessionHasNoErrors();

    get("/businesses/{$business->getKey()}/purchasing/invoices/product-lookup?q=".urlencode('قاطع')
        ."&warehouse_id={$warehouse->getKey()}&supplier_id={$supplier->getKey()}")
        ->assertOk()
        ->assertJsonPath('products.0.id', $product->getKey())
        ->assertJsonPath('products.0.sku', 'S201C16')
        ->assertJsonPath('products.0.last_cost', '136.0000')
        ->assertJsonPath('products.0.available_qty', '10.000');
});

it('saves percent line and invoice discounts and posts them', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    // Gross 10 × 100 = 1000; line discount 10% = 100;
    // invoice discount 10% of the 900 net = 90; total 810.
    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), [
            'unit_quantity' => '10', 'unit_cost' => '100',
            'discount_type' => 'percent', 'discount_percent' => '10', 'discount_amount' => '0',
        ]),
    ], ['discount_amount' => null, 'discount_type' => 'percent', 'discount_value' => '10']));

    expect($invoice->total_amount)->toBe('810.0000')
        ->and($invoice->discount_type)->toBe('percent')
        ->and($invoice->discount_value)->toBe('10.0000')
        ->and($invoice->discount_amount)->toBe('90.0000')
        ->and($invoice->lines[0]->discount_type)->toBe('percent')
        ->and($invoice->lines[0]->discount_percent)->toBe('10.00')
        ->and($invoice->lines[0]->discount_amount)->toBe('100.0000');

    postInvoice($business, $invoice->getKey())->assertRedirect()->assertSessionHasNoErrors();
    expect($invoice->fresh()->total_amount)->toBe('810.0000');
});

it('previews server totals and supplier outstanding', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    $payload = invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), [
            'unit_quantity' => '10', 'unit_cost' => '100',
            'discount_type' => 'percent', 'discount_percent' => '10', 'discount_amount' => '0',
        ]),
    ], ['discount_amount' => null, 'discount_type' => 'percent', 'discount_value' => '10', 'freight_amount' => '50']);

    post("/businesses/{$business->getKey()}/purchasing/invoices/pricing-preview", $payload)
        ->assertOk()
        ->assertJsonPath('gross', '1000.0000')
        ->assertJsonPath('line_discounts', '100.0000')
        ->assertJsonPath('invoice_discount', '90.0000')
        ->assertJsonPath('total', '860.0000')
        ->assertJsonPath('supplier_outstanding', '0.0000');
});

it('quick-adds a supplier as JSON for the invoice form', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();

    post("/businesses/{$business->getKey()}/parties/suppliers", [
        'name' => 'شركة النور للتوريدات',
        'phone' => '01000000000',
        'payment_terms_days' => 15,
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('supplier.name', 'شركة النور للتوريدات')
        ->assertJsonPath('supplier.payment_terms_days', 15);
});

it('stores the supplier bill reference, defaults due date from terms, and refuses duplicates', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business, ['payment_terms_days' => 15]);
    $product = purchaseProduct($business);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey()),
    ], [
        'supplier_invoice_number' => 'INV-7781',
        'supplier_invoice_date' => '2026-12-01',
    ]));

    expect($invoice->supplier_invoice_number)->toBe('INV-7781')
        ->and($invoice->supplier_invoice_date?->toDateString())->toBe('2026-12-01')
        ->and($invoice->due_date?->toDateString())->toBe(now()->addDays(15)->toDateString());

    post("/businesses/{$business->getKey()}/purchasing/invoices", invoicePayload(
        $supplier->getKey(), $warehouse->getKey(),
        [invoiceLine($product->getKey())],
        ['supplier_invoice_number' => 'INV-7781'],
    ))->assertSessionHasErrors('supplier_invoice_number');

    // The same number from another supplier is fine.
    $other = purchaseSupplier($business);
    createDraft($business, invoicePayload($other->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey()),
    ], ['supplier_invoice_number' => 'INV-7781', 'due_date' => '2027-01-15']));
});

it('adds a line addition percent on top of the net before tax', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business, ['tax_class' => 'standard']);

    TaxRate::create([
        'business_id' => $business->getKey(),
        'name' => 'ضريبة 14%',
        'rate' => '14',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
    ]);

    // Gross 10 × 100 = 1000; +10% addition = 1100 net before
    // tax; VAT 14% of 1100 = 154; total 1254.
    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), [
            'unit_quantity' => '10', 'unit_cost' => '100',
            'discount_type' => 'percent', 'discount_percent' => '10', 'discount_amount' => '0',
            'adjustment_direction' => 'addition',
        ]),
    ]));

    expect($invoice->total_amount)->toBe('1254.0000')
        ->and($invoice->lines[0]->discount_amount)->toBe('-100.0000')
        ->and($invoice->lines[0]->adjustment_direction)->toBe('addition')
        ->and($invoice->lines[0]->tax_amount)->toBe('154.0000');

    postInvoice($business, $invoice->getKey())->assertRedirect()->assertSessionHasNoErrors();
    expect($invoice->fresh()->total_amount)->toBe('1254.0000');
});

it('adds an invoice addition amount and allocates it signed', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    // Gross 1000 + 50 invoice addition = 1050.
    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '100']),
    ], [
        'discount_amount' => null, 'discount_type' => 'amount', 'discount_value' => '50',
        'invoice_adjustment_direction' => 'addition',
    ]));

    expect($invoice->total_amount)->toBe('1050.0000')
        ->and($invoice->discount_amount)->toBe('-50.0000')
        ->and($invoice->invoice_adjustment_direction)->toBe('addition')
        ->and($invoice->lines[0]->allocated_discount_amount)->toBe('-50.0000');

    postInvoice($business, $invoice->getKey())->assertRedirect()->assertSessionHasNoErrors();
    expect($invoice->fresh()->total_amount)->toBe('1050.0000');
});

it('keeps additions through an edit round trip and a header-only edit', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    // Gross 1000 + 30 line addition = 1030; +10% invoice
    // addition of 1030 = 103; total 1133.
    $payload = invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), [
            'unit_quantity' => '10', 'unit_cost' => '100',
            'discount_type' => 'amount', 'discount_amount' => '30',
            'adjustment_direction' => 'addition',
        ]),
    ], [
        'discount_amount' => null, 'discount_type' => 'percent', 'discount_value' => '10',
        'invoice_adjustment_direction' => 'addition',
    ]);

    $invoice = createDraft($business, $payload);
    expect($invoice->total_amount)->toBe('1133.0000');

    put("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}", $payload)
        ->assertRedirect()->assertSessionHasNoErrors();

    $invoice->refresh()->load('lines');
    expect($invoice->total_amount)->toBe('1133.0000')
        ->and($invoice->invoice_adjustment_direction)->toBe('addition')
        ->and($invoice->discount_amount)->toBe('-103.0000')
        ->and($invoice->lines[0]->adjustment_direction)->toBe('addition')
        ->and($invoice->lines[0]->discount_amount)->toBe('-30.0000');

    // Header-only edit: stored signed amounts are reused.
    put("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}", [
        'freight_amount' => '0',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($invoice->fresh()->total_amount)->toBe('1133.0000');
});

it('refuses adjustment percents over their caps but allows an addition over 100', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    $line = fn (array $overrides): array => invoicePayload(
        $supplier->getKey(), $warehouse->getKey(),
        [invoiceLine($product->getKey(), array_merge(
            ['unit_quantity' => '10', 'unit_cost' => '100'], $overrides,
        ))],
    );

    // Line discount percent over 100.
    postJson("/businesses/{$business->getKey()}/purchasing/invoices", $line([
        'discount_type' => 'percent', 'discount_percent' => '101', 'discount_amount' => '0',
    ]))->assertStatus(422);

    // Line addition percent over 1000.
    postJson("/businesses/{$business->getKey()}/purchasing/invoices", $line([
        'discount_type' => 'percent', 'discount_percent' => '1001', 'discount_amount' => '0',
        'adjustment_direction' => 'addition',
    ]))->assertStatus(422);

    // Line discount amount over the gross.
    postJson("/businesses/{$business->getKey()}/purchasing/invoices", $line([
        'discount_type' => 'amount', 'discount_amount' => '1001',
    ]))->assertStatus(422);

    // Invoice discount percent over 100.
    postJson("/businesses/{$business->getKey()}/purchasing/invoices", invoicePayload(
        $supplier->getKey(), $warehouse->getKey(),
        [invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '100'])],
        ['discount_amount' => null, 'discount_type' => 'percent', 'discount_value' => '101'],
    ))->assertStatus(422);

    // Invoice addition percent over 1000.
    postJson("/businesses/{$business->getKey()}/purchasing/invoices", invoicePayload(
        $supplier->getKey(), $warehouse->getKey(),
        [invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '100'])],
        [
            'discount_amount' => null, 'discount_type' => 'percent', 'discount_value' => '1001',
            'invoice_adjustment_direction' => 'addition',
        ],
    ))->assertStatus(422);

    // An addition percent over 100 is allowed: 1000 + 150% = 2500.
    $invoice = createDraft($business, $line([
        'discount_type' => 'percent', 'discount_percent' => '150', 'discount_amount' => '0',
        'adjustment_direction' => 'addition',
    ]));
    expect($invoice->total_amount)->toBe('2500.0000');
});

it('previews additions consistently with the saved invoice', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    // Gross 1000 + 10% line addition (100) + 50 invoice
    // addition = 1150, signed in the preview.
    $payload = invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), [
            'unit_quantity' => '10', 'unit_cost' => '100',
            'discount_type' => 'percent', 'discount_percent' => '10', 'discount_amount' => '0',
            'adjustment_direction' => 'addition',
        ]),
    ], [
        'discount_amount' => null, 'discount_type' => 'amount', 'discount_value' => '50',
        'invoice_adjustment_direction' => 'addition',
    ]);

    post("/businesses/{$business->getKey()}/purchasing/invoices/pricing-preview", $payload)
        ->assertOk()
        ->assertJsonPath('gross', '1000.0000')
        ->assertJsonPath('line_discounts', '-100.0000')
        ->assertJsonPath('invoice_discount', '-50.0000')
        ->assertJsonPath('total', '1150.0000')
        ->assertJsonPath('lines.0.discount_amount', '-100.0000')
        ->assertJsonPath('lines.0.adjustment_direction', 'addition');

    $invoice = createDraft($business, $payload);
    expect($invoice->total_amount)->toBe('1150.0000');
});

it('settles the supplier with split payments entered on the purchase invoice', function () {
    [$business, $owner, $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);
    purchaseUnits($business, $product);

    app(SeedDefaultPaymentMethodsAction::class)($business);
    $cashMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $vodafoneMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'vodafone_cash')->firstOrFail();
    $cashbox = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX, 'overdraft_allowed' => true]);
    $vodafone = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_VODAFONE_CASH, 'overdraft_allowed' => true]);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), ['unit_quantity' => '2', 'unit_cost' => '100']),
    ], [
        'splits' => [
            ['payment_method_id' => $cashMethod->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '100'],
            ['payment_method_id' => $vodafoneMethod->getKey(), 'cash_account_id' => $vodafone->getKey(), 'amount' => '100', 'external_reference' => 'VF-9'],
        ],
    ]));

    expect($invoice->payment_splits)->toHaveCount(2);

    postInvoice($business, $invoice->getKey(), 'split-purchase-1')
        ->assertRedirect()->assertSessionHasNoErrors();

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($payment->splits)->toHaveCount(2)
        ->and($payment->total_amount)->toBe('200.0000')
        ->and($invoice->fresh()->allocatedAmount())->toBe('200.0000');
});

it('posts the purchase journal in the actual posting month, not the supplier bill month', function (int $day) {
    $at = sprintf('2026-12-%02d 12:30:00', $day);
    CarbonImmutable::setTestNow($at);
    try {
        [$business, $owner, $warehouse] = purchaseBusiness();
        $supplier = purchaseSupplier($business);
        $product = purchaseProduct($business);
        $draft = createDraft($business, invoicePayload($supplier->id, $warehouse->id,
            [invoiceLine($product->id)], ['supplier_invoice_date' => '2026-11-29']));
        $invoice = app(PostPurchaseInvoiceAction::class)($business, $draft, 'qa-post-date-'.$day, $owner);
        $journal = JournalEntry::query()->where('business_id', $business->id)->where('source_type', 'purchase_invoice')->where('source_id', $invoice->id)->firstOrFail();

        expect($invoice->supplier_invoice_date?->toDateString())->toBe('2026-11-29')
            ->and($invoice->posted_at?->toDateTimeString())->toBe($at)
            ->and($journal->created_at->toDateTimeString())->toBe($at)
            ->and($journal->period->period_start->toDateString())->toBe('2026-12-01')
            ->and($journal->period->period_end->toDateString())->toBe('2026-12-31');
    } finally {
        CarbonImmutable::setTestNow();
    }
})->with([1, 3, 9, 12, 30]);

/**
 * A zero total never posts (the action throws on the `total` key), and
 * the reason has to reach the screen: the show page used to swallow it
 * and the post button looked dead.
 */
it('refuses to post a zero total and says why', function () {
    [$business, , $warehouse] = purchaseBusiness();
    $supplier = purchaseSupplier($business);
    $product = purchaseProduct($business);

    $invoice = createDraft($business, invoicePayload($supplier->getKey(), $warehouse->getKey(), [
        invoiceLine($product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '0']),
    ]));

    expect($invoice->total_amount)->toBe('0.0000');

    postInvoice($business, $invoice->getKey())
        ->assertRedirect()
        ->assertSessionHasErrors('total');

    expect($invoice->fresh()->status)->toBe(PurchaseInvoice::STATUS_DRAFT);
});
