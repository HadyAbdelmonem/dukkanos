<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierPrice;
use App\Modules\Purchasing\Services\PurchasePriceIntelligenceService;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

/** @return array{0: Business, 1: User, 2: Warehouse} */
function priceIntelBusiness(): array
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

/** @return array{0: Supplier, 1: PurchaseInvoice} */
function priceIntelInvoice(Business $business, Warehouse $warehouse, User $owner, Supplier $supplier, int $productId, string $quantity = '10', string $cost = '25', ?string $currency = null): array
{
    $data = [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $productId,
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => $quantity,
            'unit_cost' => $cost,
        ]],
    ];

    if ($currency !== null) {
        $data['currency'] = $currency;
    }

    $invoice = app(CreatePurchaseInvoiceAction::class)($business, $data, $owner);
    $invoice = app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'price-intel-'.$invoice->getKey(), $owner);

    return [$supplier, $invoice];
}

it('shows the last price from this supplier, the last from any supplier, the lowest in 12 months and the average cost', function () {
    [$business, $owner, $warehouse] = priceIntelBusiness();
    $supplierA = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $supplierB = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    [, $first] = priceIntelInvoice($business, $warehouse, $owner, $supplierA, (int) $product->getKey(), '10', '20');
    [, $second] = priceIntelInvoice($business, $warehouse, $owner, $supplierB, (int) $product->getKey(), '10', '30');
    [, $third] = priceIntelInvoice($business, $warehouse, $owner, $supplierA, (int) $product->getKey(), '10', '25');

    $summary = app(PurchasePriceIntelligenceService::class)->summary(
        $business, (int) $product->getKey(), null, (int) $supplierA->getKey(),
    );

    expect($summary['last_from_supplier']['cost'])->toBe('25.0000')
        ->and($summary['last_from_supplier']['date'])->toBe(CarbonImmutable::now()->toDateString())
        ->and($summary['last_from_any']['cost'])->toBe('25.0000')
        ->and($summary['lowest_12m'])->toBe('20.0000')
        // The average cost: 10×20 + 10×30 + 10×25 over 30 units.
        ->and($summary['average_cost'])->toBe('25.0000');
});

it('flags a price change at the threshold and not below it', function () {
    [$business, $owner, $warehouse] = priceIntelBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    priceIntelInvoice($business, $warehouse, $owner, $supplier, (int) $product->getKey(), '10', '20');

    $service = app(PurchasePriceIntelligenceService::class);

    // 20 → 21 is +5.00%: at the default
    // threshold, flagged.
    $change = $service->changePercent('21.0000', '20.0000');

    expect($change)->toBe('5.00')
        ->and($service->isFlagged($business, $change))->toBeTrue();

    // 20 → 20.50 is +2.50%: below the
    // threshold, not flagged.
    $small = $service->changePercent('20.5000', '20.0000');

    expect($small)->toBe('2.50')
        ->and($service->isFlagged($business, $small))->toBeFalse();
});

it('excludes a price older than 12 months from the lowest and never feeds a draft invoice into the history', function () {
    [$business, $owner, $warehouse] = priceIntelBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    [, $old] = priceIntelInvoice($business, $warehouse, $owner, $supplier, (int) $product->getKey(), '10', '5');
    $old->update(['posted_at' => CarbonImmutable::now()->subMonths(13)]);

    [, $recent] = priceIntelInvoice($business, $warehouse, $owner, $supplier, (int) $product->getKey(), '10', '25');

    // A draft invoice: same product, never
    // posted, so it must not appear.
    app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '10',
            'unit_cost' => '1',
        ]],
    ], $owner);

    $service = app(PurchasePriceIntelligenceService::class);
    $summary = $service->summary($business, (int) $product->getKey(), null, (int) $supplier->getKey());
    $history = $service->history($business, (int) $product->getKey(), null, null);

    expect($summary['lowest_12m'])->toBe('25.0000')
        ->and($history)->toHaveCount(2)
        ->and($summary['last_from_any']['cost'])->toBe('25.0000');
});

it('lists a price in another currency but never compares it', function () {
    [$business, $owner, $warehouse] = priceIntelBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    priceIntelInvoice($business, $warehouse, $owner, $supplier, (int) $product->getKey(), '10', '25');

    // The invoice currency comes from the
    // business settings at creation, so a
    // foreign-currency invoice is made by
    // changing it on the draft before
    // posting.
    $foreign = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '10',
            'unit_cost' => '1',
        ]],
    ], $owner);
    $foreign->update(['currency' => 'USD']);
    app(PostPurchaseInvoiceAction::class)($business, $foreign->fresh(), 'price-intel-usd-'.$foreign->getKey(), $owner);

    $service = app(PurchasePriceIntelligenceService::class);
    $history = $service->history($business, (int) $product->getKey(), null, null);
    $summary = $service->summary($business, (int) $product->getKey(), null, (int) $supplier->getKey());

    expect($history)->toHaveCount(2)
        ->and($history[0]['currency'])->toBe('USD')
        ->and($summary['last_from_any']['cost'])->toBe('25.0000')
        ->and($summary['lowest_12m'])->toBe('25.0000');
});

it('shows the per-supplier history, the verified quotes and the lowest verified quote on the report', function () {
    [$business, $owner, $warehouse] = priceIntelBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    priceIntelInvoice($business, $warehouse, $owner, $supplier, (int) $product->getKey(), '10', '25');

    SupplierPrice::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'product_id' => $product->getKey(),
        'price' => '22.0000',
        'currency' => 'EGP',
        'verified' => true,
    ]);
    SupplierPrice::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'product_id' => $product->getKey(),
        'price' => '18.0000',
        'currency' => 'EGP',
        'verified' => false,
    ]);

    actingAs($owner);

    get("/businesses/{$business->getKey()}/products/{$product->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Catalog/Products/Show')
            ->where('supplier_prices.history', fn ($history) => count($history) === 1)
            ->where('supplier_prices.quotes', fn ($quotes) => count($quotes) === 2));

    get("/businesses/{$business->getKey()}/purchasing/price-comparison")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/PriceComparison')
            ->where('rows.0.lowest_verified_quote', '22.0000')
            ->where('rows.0.lowest_12m', '25.0000'));

    $export = get("/businesses/{$business->getKey()}/purchasing/price-comparison/export")
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    // Displayed dates are dd/mm/yyyy, never ISO.
    $csv = $export->streamedContent();
    expect(preg_match('/\b\d{2}\/\d{2}\/\d{4}\b/', $csv))->toBe(1)
        ->and(preg_match('/\b\d{4}-\d{2}-\d{2}\b/', $csv))->toBe(0);
});

it('suggests the target-margin selling price after a cost change and records the update in the price history', function () {
    [$business, $owner, $warehouse] = priceIntelBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $list = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();
    $unit = createUnit(['business_id' => $business->getKey()]);
    assignUnit($product, $unit, 'base');

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'price_list_id' => $list->getKey(),
        'price' => '25.0000',
        'target_margin_percent' => '20.0000',
    ]);

    priceIntelInvoice($business, $warehouse, $owner, $supplier, (int) $product->getKey(), '10', '20');
    [, $second] = priceIntelInvoice($business, $warehouse, $owner, $supplier, (int) $product->getKey(), '10', '25');

    $changes = app(PurchasePriceIntelligenceService::class)->costChangesForInvoice($second->fresh());

    // 20 → 25 is +25%: flagged. The
    // suggested price keeps a 20% margin:
    // 25 / (1 − 0.20) = 31.25.
    expect($changes)->toHaveCount(1)
        ->and($changes[0]['flagged'])->toBeTrue()
        ->and($changes[0]['change_percent'])->toBe('25.00')
        ->and($changes[0]['suggested_price'])->toBe('31.25');

    actingAs($owner);

    post("/businesses/{$business->getKey()}/purchasing/invoices/{$second->getKey()}/update-selling-price", [
        'product_id' => $product->getKey(),
        'price' => '31.25',
    ])->assertRedirect();

    $row = ProductPrice::query()
        ->where('business_id', $business->getKey())
        ->where('product_id', $product->getKey())
        ->where('price_list_id', $list->getKey())
        ->firstOrFail();

    expect($row->price)->toBe('31.2500');

    $history = PriceHistory::query()
        ->where('product_id', $product->getKey())
        ->where('change_type', PriceHistory::TYPE_PRICE)
        ->latest('id')
        ->firstOrFail();

    expect($history->new_value)->toBe('31.2500');
});

it('refuses a stale selling-price suggestion and hides a foreign business prices', function () {
    [$business, $owner, $warehouse] = priceIntelBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $list = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();
    $unit = createUnit(['business_id' => $business->getKey()]);
    assignUnit($product, $unit, 'base');

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'price_list_id' => $list->getKey(),
        'price' => '25.0000',
        'target_margin_percent' => '20.0000',
    ]);

    priceIntelInvoice($business, $warehouse, $owner, $supplier, (int) $product->getKey(), '10', '20');
    [, $second] = priceIntelInvoice($business, $warehouse, $owner, $supplier, (int) $product->getKey(), '10', '25');

    actingAs($owner);

    // The suggestion is 31.25; sending
    // 30.00 is stale and refuses.
    post("/businesses/{$business->getKey()}/purchasing/invoices/{$second->getKey()}/update-selling-price", [
        'product_id' => $product->getKey(),
        'price' => '30.00',
    ])->assertStatus(422);

    // A foreign business sees nothing.
    $otherOwner = actingAsOwner();
    $otherBusiness = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get("/businesses/{$otherBusiness->getKey()}/purchasing/price-intelligence?product_id={$product->getKey()}")
        ->assertNotFound();
});

it('batch D: price comparison filters by supplier and search and carries last-from-supplier with its date', function () {
    [$business, $owner, $warehouse] = priceIntelBusiness();
    $supplierA = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $supplierB = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $other = createProduct(['business_id' => $business->getKey()]);

    priceIntelInvoice($business, $warehouse, $owner, $supplierA, (int) $product->getKey(), '10', '20');
    priceIntelInvoice($business, $warehouse, $owner, $supplierB, (int) $product->getKey(), '10', '30');

    SupplierPrice::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplierA->getKey(),
        'product_id' => $product->getKey(),
        'price' => '22.0000',
        'currency' => 'EGP',
        'verified' => true,
    ]);
    SupplierPrice::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplierB->getKey(),
        'product_id' => $product->getKey(),
        'price' => '18.0000',
        'currency' => 'EGP',
        'verified' => true,
    ]);

    actingAs($owner);

    // Supplier filter: last_from_supplier is supplier A's 20, the
    // verified quote is scoped to A (22, not B's cheaper 18).
    get("/businesses/{$business->getKey()}/purchasing/price-comparison?supplier_id={$supplierA->getKey()}&search={$product->sku}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/PriceComparison')
            ->has('rows', 1)
            ->where('rows.0.product_id', (int) $product->getKey())
            ->where('rows.0.last_from_supplier.cost', '20.0000')
            ->where('rows.0.last_from_supplier.date', CarbonImmutable::now()->toDateString())
            ->where('rows.0.last_from_any.cost', '30.0000')
            ->where('rows.0.lowest_verified_quote', '22.0000')
            ->where('filters.supplier_id', (string) $supplierA->getKey())
            ->has('suppliers', 2));

    // Search by the other product's SKU narrows to that product.
    get("/businesses/{$business->getKey()}/purchasing/price-comparison?search={$other->sku}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/PriceComparison')
            ->has('rows', 1)
            ->where('rows.0.product_id', (int) $other->getKey())
            ->where('rows.0.last_from_supplier', null));
});
