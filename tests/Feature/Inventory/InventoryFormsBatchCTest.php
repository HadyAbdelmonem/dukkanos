<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse, 3: Warehouse, 4: Product} */
function inventoryFormsBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey(), 'name_ar' => 'الفرع الرئيسي']);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name' => 'المخزن الرئيسي',
    ]);
    $otherWarehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name' => 'مخزن فرعي',
    ]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'name_ar' => 'قاطع كهربائي',
        'sku' => 'BATCHC-1',
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner, $warehouse, $otherWarehouse, $product];
}

test('catalog lookup carries variants, base unit and stock per warehouse', function (): void {
    [$business, , $warehouse, , $product] = inventoryFormsBusiness();

    $variant = ProductVariant::factory()->create([
        'product_id' => $product->getKey(),
        'name' => 'أحمر',
        'sku' => 'BATCHC-1-R',
        'is_active' => true,
    ]);
    ProductVariant::factory()->create([
        'product_id' => $product->getKey(),
        'name' => 'قديم',
        'sku' => 'BATCHC-1-OLD',
        'is_active' => false,
    ]);
    $unit = Unit::factory()->create(['business_id' => $business->getKey(), 'name_ar' => 'قطعة']);
    ProductUnit::factory()->create([
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'unit_role' => ProductUnit::ROLE_BASE,
    ]);
    StockBalance::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => $variant->getKey(),
        'variant_key' => $variant->getKey(),
        'on_hand' => '10.000',
        'reserved' => '4.000',
        'average_cost' => '25.0000',
    ]);

    get("/businesses/{$business->getKey()}/catalog/product-lookup?q=BATCHC-1")
        ->assertOk()
        ->assertJsonPath('products.0.id', (int) $product->getKey())
        ->assertJsonPath('products.0.unit', 'قطعة')
        ->assertJsonCount(1, 'products.0.variants')
        ->assertJsonPath('products.0.variants.0.id', (int) $variant->getKey())
        ->assertJsonPath('products.0.stock_by_warehouse.0.warehouse_id', (int) $warehouse->getKey())
        ->assertJsonPath('products.0.stock_by_warehouse.0.variant_id', (int) $variant->getKey())
        ->assertJsonPath('products.0.stock_by_warehouse.0.on_hand', '10.000')
        ->assertJsonPath('products.0.stock_by_warehouse.0.available', '6.000')
        ->assertJsonPath('products.0.stock_by_warehouse.0.average_cost', '25.0000');
});

test('transfer create accepts multiple lines with notes and quarantine warehouse', function (): void {
    [$business, $owner, $warehouse, $otherWarehouse, $product] = inventoryFormsBusiness();
    $second = createProduct(['business_id' => $business->getKey(), 'name_ar' => 'سلك', 'sku' => 'BATCHC-2']);
    $quarantine = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
        'warehouse_type' => Warehouse::TYPE_QUARANTINE,
    ]);

    app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $product->getKey(), 'quantity' => '10.000', 'unit_cost' => '25.0000'],
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $second->getKey(), 'quantity' => '8.000', 'unit_cost' => '5.0000'],
    ], $owner);

    post("/businesses/{$business->getKey()}/inventory/transfers", [
        'from_warehouse_id' => $warehouse->getKey(),
        'to_warehouse_id' => $otherWarehouse->getKey(),
        'quarantine_warehouse_id' => $quarantine->getKey(),
        'in_transit' => true,
        'notes' => 'تحويل متعدد الأسطر',
        'lines' => [
            ['product_id' => $product->getKey(), 'variant_id' => null, 'quantity' => '3.000'],
            ['product_id' => $second->getKey(), 'variant_id' => null, 'quantity' => '2.000'],
        ],
    ])->assertRedirect();

    $transfer = StockTransfer::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($transfer->lines()->count())->toBe(2)
        ->and($transfer->notes)->toBe('تحويل متعدد الأسطر')
        ->and((int) $transfer->quarantine_warehouse_id)->toBe((int) $quarantine->getKey());
});

test('count create offers categories and stores the chosen category', function (): void {
    [$business, , $warehouse] = inventoryFormsBusiness();
    $category = Category::factory()->create([
        'business_id' => $business->getKey(),
        'name_ar' => 'كهرباء',
        'status' => Category::STATUS_ACTIVE,
    ]);

    get("/businesses/{$business->getKey()}/inventory/counts/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Inventory/CountCreate')
            ->has('categories', 1)
            ->where('categories.0.id', (int) $category->getKey()));

    post("/businesses/{$business->getKey()}/inventory/counts", [
        'warehouse_id' => $warehouse->getKey(),
        'category_id' => $category->getKey(),
        'notes' => 'جرد تصنيف واحد',
    ])->assertRedirect();

    $count = StockCount::query()->where('business_id', $business->getKey())->firstOrFail();
    expect((int) $count->category_id)->toBe((int) $category->getKey());
});

test('reservation stores its source and the show page explains the remainder', function (): void {
    [$business, $owner, $warehouse, , $product] = inventoryFormsBusiness();

    app(PostOpeningStockAction::class)($business, [[
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'quantity' => '10.000',
        'unit_cost' => '25.0000',
    ]], $owner);

    post("/businesses/{$business->getKey()}/inventory/reservations", [
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => null,
        'quantity' => '4.000',
        'source_type' => 'manual',
        'source_number' => 'ORD-100',
    ])->assertRedirect();

    $reservation = StockReservation::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($reservation->source_number)->toBe('ORD-100');

    get("/businesses/{$business->getKey()}/inventory/reservations/{$reservation->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Inventory/ReservationShow')
            ->where('reservation.product.name_ar', 'قاطع كهربائي')
            ->where('reservation.warehouse.name', 'المخزن الرئيسي')
            ->where('reservation.source_number', 'ORD-100')
            ->where('reservation.remaining_quantity', '4.000'));
});

test('warehouse forms offer consignment with a supplier and show the branch on edit', function (): void {
    [$business, , $warehouse] = inventoryFormsBusiness();
    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'مورّد الأمانة',
    ]);

    get("/businesses/{$business->getKey()}/warehouses/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Warehouses/Create')
            ->has('suppliers', 1)
            ->where('suppliers.0.id', (int) $supplier->getKey()));

    post("/businesses/{$business->getKey()}/warehouses", [
        'name' => 'مخزن أمانة',
        'branch_id' => $warehouse->branch_id,
        'warehouse_type' => Warehouse::TYPE_CONSIGNMENT,
        'supplier_id' => $supplier->getKey(),
    ])->assertRedirect();

    $consignment = Warehouse::query()
        ->where('business_id', $business->getKey())
        ->where('warehouse_type', Warehouse::TYPE_CONSIGNMENT)
        ->firstOrFail();
    expect((int) $consignment->supplier_id)->toBe((int) $supplier->getKey());

    get("/businesses/{$business->getKey()}/warehouses/{$consignment->getKey()}/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Warehouses/Edit')
            ->where('warehouse.branch_name', 'الفرع الرئيسي')
            ->where('warehouse.supplier_id', (int) $supplier->getKey())
            ->has('suppliers', 1));
});
