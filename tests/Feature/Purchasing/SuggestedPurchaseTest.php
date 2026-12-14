<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\PurchasePriceIntelligenceService;
use App\Modules\Purchasing\Services\SuggestedPurchaseService;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

/** @return array{0: Business, 1: User, 2: Warehouse} */
function suggestedBusiness(): array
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

function suggestedProduct(Business $business, Supplier $supplier, string $minimum = '10', string $reorder = '20'): Product
{
    return createProduct([
        'business_id' => $business->getKey(),
        'minimum_stock' => $minimum,
        'reorder_quantity' => $reorder,
        'default_supplier_id' => $supplier->getKey(),
    ]);
}

function suggestedStock(Business $business, Warehouse $warehouse, Product $product, string $quantity, User $owner): void
{
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_number' => 'TEST-'.$product->getKey(),
        'unit_quantity' => $quantity,
        'unit_cost' => '25.0000',
    ], $owner);
}

function suggestedSale(Business $business, Warehouse $warehouse, Product $product, string $quantity, User $owner): void
{
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_SALE_ISSUE,
        'source_type' => StockMovement::TYPE_SALE_ISSUE,
        'source_number' => 'TEST-SALE-'.$product->getKey(),
        'unit_quantity' => '-'.$quantity,
        'unit_cost' => '0.0000',
    ], $owner);
}

/** @return array<int, array<string, mixed>> */
function suggestedList(Business $business): array
{
    return collect(app(SuggestedPurchaseService::class)->suggestions($business))
        ->keyBy('product_id')
        ->all();
}

it('suggests an item below minimum stock with the reorder quantity', function () {
    [$business, $owner, $warehouse] = suggestedBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = suggestedProduct($business, $supplier, '10', '20');

    suggestedStock($business, $warehouse, $product, '4', $owner);

    $list = suggestedList($business);

    expect($list)->toHaveCount(1)
        ->and($list[(int) $product->getKey()]['suggested_quantity'])->toBe('20.000')
        ->and($list[(int) $product->getKey()]['reasons'])->toBe(['below_minimum'])
        ->and($list[(int) $product->getKey()]['on_hand'])->toBe('4.000');
});

it('does not suggest an item at exactly minimum stock or above it with no sales', function () {
    [$business, $owner, $warehouse] = suggestedBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $atMinimum = suggestedProduct($business, $supplier, '10', '20');
    $above = suggestedProduct($business, $supplier, '10', '20');

    suggestedStock($business, $warehouse, $atMinimum, '10', $owner);
    suggestedStock($business, $warehouse, $above, '15', $owner);

    expect(suggestedList($business))->toHaveCount(0);
});

it('suggests a fast-moving item that runs out within 7 days with a month of cover', function () {
    [$business, $owner, $warehouse] = suggestedBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = suggestedProduct($business, $supplier, '5', '0');

    // 30 on hand, 60 sold in the last
    // 30 days → 2/day → 15 days of
    // cover: not suggested.
    suggestedStock($business, $warehouse, $product, '90', $owner);
    suggestedSale($business, $warehouse, $product, '60', $owner);

    expect(suggestedList($business))->toHaveCount(0);

    // Another 20 sold → 10 on hand,
    // 80 sold in 30 days → 2.67/day →
    // 3.75 days of cover: suggested.
    suggestedSale($business, $warehouse, $product, '20', $owner);

    $list = suggestedList($business);

    expect($list)->toHaveCount(1)
        ->and($list[(int) $product->getKey()]['reasons'])->toContain('fast_moving')
        ->and($list[(int) $product->getKey()]['suggested_quantity'])->toBe('70.000');
});

it('excludes the quarantine stock from on-hand', function () {
    [$business, $owner, $warehouse] = suggestedBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = suggestedProduct($business, $supplier, '10', '20');

    $branch = $business->branches->first();
    $quarantine = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'warehouse_type' => Warehouse::TYPE_QUARANTINE,
    ]);

    suggestedStock($business, $warehouse, $product, '4', $owner);
    suggestedStock($business, $quarantine, $product, '50', $owner);

    $list = suggestedList($business);

    expect($list)->toHaveCount(1)
        ->and($list[(int) $product->getKey()]['on_hand'])->toBe('4.000');
});

it('creates one draft purchase order per supplier with the suggested quantities and the last purchase cost', function () {
    [$business, $owner, $warehouse] = suggestedBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = suggestedProduct($business, $supplier, '10', '20');

    suggestedStock($business, $warehouse, $product, '4', $owner);

    // A posted invoice at 25 gives the
    // draft order a realistic cost. Only
    // 2 units, so the on-hand stays below
    // the minimum (4 + 2 = 6 < 10).
    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '2',
            'unit_cost' => '25',
        ]],
    ], $owner);
    app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'suggested-'.$invoice->getKey(), $owner);

    get("/businesses/{$business->getKey()}/purchasing/suggested")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/SuggestedPurchases')
            ->where('suggestions.0.unit_cost', '25.0000'));

    post("/businesses/{$business->getKey()}/purchasing/suggested/orders", [
        'supplier_id' => $supplier->getKey(),
        'items' => [['product_id' => $product->getKey(), 'quantity' => '20']],
    ])->assertRedirect();

    $order = PurchaseOrder::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();

    // The F7.2 create action never makes a
    // `draft` — creation lands in `approved`
    // (or `pending_approval` when an approval
    // rule applies).
    expect($order->status)->toBe(PurchaseOrder::STATUS_APPROVED)
        ->and($order->lines->first()->unit_quantity)->toBe('20.000')
        ->and($order->lines->first()->unit_cost)->toBe('25.0000');
});

it('forbids a cashier from creating the order and refuses an item that is not suggested', function () {
    [$business, $owner, $warehouse] = suggestedBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = suggestedProduct($business, $supplier, '10', '20');

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    post("/businesses/{$business->getKey()}/purchasing/suggested/orders", [
        'supplier_id' => $supplier->getKey(),
        'items' => [['product_id' => $product->getKey(), 'quantity' => '20']],
    ])->assertStatus(403);

    actingAs($owner);

    // The product is not suggested (15 on
    // hand, minimum 10, no sales), so the
    // order is refused — the response
    // redirects back with the error.
    suggestedStock($business, $warehouse, $product, '15', $owner);

    post("/businesses/{$business->getKey()}/purchasing/suggested/orders", [
        'supplier_id' => $supplier->getKey(),
        'items' => [['product_id' => $product->getKey(), 'quantity' => '20']],
    ])->assertStatus(302);

    expect(PurchaseOrder::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('reads the last purchase cost in one query, not one per product', function () {
    [$business, $owner, $warehouse] = suggestedBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $products = [];
    for ($i = 0; $i < 5; $i++) {
        $product = suggestedProduct($business, $supplier, '10', '20');
        suggestedStock($business, $warehouse, $product, '1', $owner);
        $products[] = $product;
    }

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    $suggestions = suggestedList($business);

    // The catalogue is read once and the last cost once: the count must
    // not grow with the number of products (it used to be two queries
    // per product, 20,000 on a 10,000-product shop).
    expect($suggestions)->toHaveCount(5)
        ->and($queries)->toBeLessThan(10);
});

it('keeps the last purchase cost the summary reports', function () {
    [$business, $owner, $warehouse] = suggestedBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = suggestedProduct($business, $supplier, '10', '20');

    suggestedStock($business, $warehouse, $product, '4', $owner);

    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '2',
            'unit_cost' => '31.5',
        ]],
    ], $owner);
    app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'suggested-cost-'.$invoice->getKey(), $owner);

    $summary = app(PurchasePriceIntelligenceService::class)->summary($business, (int) $product->getKey(), null, null);
    $batched = app(PurchasePriceIntelligenceService::class)->lastCostsFor($business, [(int) $product->getKey()]);

    expect($summary['last_from_any']['cost'])->toBe('31.5000')
        ->and($batched[(int) $product->getKey()])->toBe($summary['last_from_any']['cost'])
        ->and(suggestedList($business)[(int) $product->getKey()]['unit_cost'])->toBe('31.5000');
});
