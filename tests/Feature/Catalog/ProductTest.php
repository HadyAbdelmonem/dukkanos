<?php

use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('creates stock, service and variant products with search text', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $brand = createBrand(['business_id' => $business->getKey()]);

    foreach ([
        ['type' => Product::TYPE_STOCK, 'sku' => 'STK-1'],
        ['type' => Product::TYPE_SERVICE, 'sku' => 'SVC-1'],
        ['type' => Product::TYPE_VARIANT, 'sku' => 'VAR-1'],
    ] as $row) {
        post("/businesses/{$business->getKey()}/products", [
            'name_ar' => 'منتج '.$row['sku'],
            'category_id' => $category->getKey(),
            'brand_id' => $brand->getKey(),
            'sku' => $row['sku'],
            'product_type' => $row['type'],
            'minimum_stock' => '5',
            'reorder_quantity' => '10',
        ])->assertRedirect();
    }

    expect(Product::count())->toBe(3);

    /** @var Product $stock */
    $stock = Product::where('sku', 'STK-1')->firstOrFail();

    expect($stock->product_type)->toBe(Product::TYPE_STOCK)
        ->and($stock->status)->toBe(Product::STATUS_ACTIVE)
        ->and((float) $stock->minimum_stock)->toBe(5.0)
        ->and((float) $stock->reorder_quantity)->toBe(10.0)
        ->and($stock->search_text)->toContain('منتج');

    assertDatabaseHas('audit_logs', [
        'action' => 'products.created',
        'auditable_type' => Product::class,
        'auditable_id' => $stock->getKey(),
        'business_id' => $business->getKey(),
    ]);
});

it('requires a name, a category and a sku', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);

    post("/businesses/{$business->getKey()}/products", [
        'category_id' => $category->getKey(),
        'sku' => 'SKU-1',
    ])->assertSessionHasErrors('name_ar');

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'sku' => 'SKU-1',
    ])->assertSessionHasErrors('category_id');

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $category->getKey(),
    ])->assertSessionHasErrors('sku');

    assertDatabaseMissing('products', ['name_ar' => 'منتج']);
});

it('rejects a duplicate sku in the same business but allows it in another business', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $other = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $otherCategory = createCategory(['business_id' => $other->getKey()]);
    createProduct(['business_id' => $business->getKey(), 'category_id' => $category->getKey(), 'sku' => 'SKU-1']);

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $category->getKey(),
        'sku' => 'SKU-1',
    ])->assertSessionHasErrors('sku');

    post("/businesses/{$other->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $otherCategory->getKey(),
        'sku' => 'SKU-1',
    ])->assertRedirect();
});

it('rejects a barcode already used by another product or variant in the same business', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'product_type' => Product::TYPE_VARIANT,
        'sku' => 'P-1',
        'barcode' => '6221000000001',
    ]);
    ProductVariant::factory()->create([
        'product_id' => $product->getKey(),
        'sku' => 'V-1',
        'barcode' => '6221000000002',
    ]);

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $category->getKey(),
        'sku' => 'P-2',
        'barcode' => '6221000000002',
    ])->assertSessionHasErrors('barcode');

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $category->getKey(),
        'sku' => 'P-2',
        'barcode' => '6221000000001',
    ])->assertSessionHasErrors('barcode');
});

it('rejects a foreign category', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $other = createBusinessFor($user);
    $foreign = createCategory(['business_id' => $other->getKey()]);

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $foreign->getKey(),
        'sku' => 'SKU-1',
    ])->assertSessionHasErrors('category_id');
});

it('updates a product and rebuilds its search text', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'قديم',
        'sku' => 'SKU-1',
    ]);

    patch("/businesses/{$business->getKey()}/products/{$product->getKey()}", [
        'name_ar' => 'كابل جديد',
    ])->assertRedirect();

    $fresh = $product->fresh();

    expect($fresh->name_ar)->toBe('كابل جديد')
        ->and($fresh->search_text)->toContain('كابل')
        ->and($fresh->search_text)->toContain('جديد');
});

it('archives a product and its variants together', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'product_type' => Product::TYPE_VARIANT,
        'sku' => 'P-1',
    ]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->getKey(), 'sku' => 'V-1']);

    post("/businesses/{$business->getKey()}/products/{$product->getKey()}/archive")->assertRedirect();

    expect($product->fresh()->status)->toBe(Product::STATUS_ARCHIVED)
        ->and($variant->fresh()->is_active)->toBeFalse();
});

it('refuses to change a variant-type product while it has active variants', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'product_type' => Product::TYPE_VARIANT,
        'sku' => 'P-1',
    ]);
    ProductVariant::factory()->create(['product_id' => $product->getKey(), 'sku' => 'V-1']);

    patch("/businesses/{$business->getKey()}/products/{$product->getKey()}", [
        'product_type' => Product::TYPE_STOCK,
    ])->assertSessionHasErrors('product_type');

    expect($product->fresh()->product_type)->toBe(Product::TYPE_VARIANT);
});

it('shows the product detail with its relations', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'تأسيس']);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'كابل كهرباء',
        'sku' => 'CAB-1',
    ]);

    get("/businesses/{$business->getKey()}/products/{$product->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/Products/Show')
            ->where('product.name_ar', 'كابل كهرباء')
            ->where('product.sku', 'CAB-1'));
});

it('creates a sellable product with base unit, Retail sale price and default supplier (Batch B)', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $unit = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة', 'symbol' => 'pc']);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey(), 'name' => 'النور']);

    // No Retail list yet beyond the seeded one: remove it to
    // prove creation seeds it gracefully instead of failing.
    PriceList::query()->where('business_id', $business->getKey())->delete();

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'مفتاح كهرباء',
        'category_id' => $category->getKey(),
        'sku' => 'SW-1',
        'base_unit_id' => $unit->getKey(),
        'sale_price' => '45.5',
        'default_supplier_id' => $supplier->getKey(),
        'weight_kg' => '0.250',
        'volume_m3' => '0.001500',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $product = Product::query()->where('sku', 'SW-1')->firstOrFail();

    expect($product->default_supplier_id)->toBe((int) $supplier->getKey())
        ->and($product->weight_kg)->toBe('0.250')
        ->and($product->volume_m3)->toBe('0.001500');

    $baseUnit = ProductUnit::query()->where('product_id', $product->getKey())->firstOrFail();
    expect($baseUnit->unit_id)->toBe((int) $unit->getKey())
        ->and($baseUnit->unit_role)->toBe(ProductUnit::ROLE_BASE)
        ->and($baseUnit->conversion_factor)->toBe('1.00000000');

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();
    $price = ProductPrice::query()->where('product_id', $product->getKey())->firstOrFail();
    expect($price->price_list_id)->toBe((int) $retail->getKey())
        ->and($price->unit_id)->toBe((int) $unit->getKey())
        ->and($price->price)->toBe('45.5000');
});

it('refuses a sale price without a base unit and a foreign default supplier (Batch B)', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $other = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $foreignSupplier = Supplier::factory()->create(['business_id' => $other->getKey()]);

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $category->getKey(),
        'sku' => 'SW-2',
        'sale_price' => '10',
    ])->assertSessionHasErrors('base_unit_id');

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $category->getKey(),
        'sku' => 'SW-2',
        'default_supplier_id' => $foreignSupplier->getKey(),
    ])->assertSessionHasErrors('default_supplier_id');

    assertDatabaseMissing('products', ['sku' => 'SW-2']);
});

it('prefills weight and volume on edit and preserves them on save (Batch B)', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey(), 'name' => 'النور']);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'W-1',
        'weight_kg' => '2.500',
        'volume_m3' => '0.020000',
    ]);

    get("/businesses/{$business->getKey()}/products/{$product->getKey()}/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/Products/Edit')
            ->where('product.weight_kg', '2.500')
            ->where('product.volume_m3', '0.020000')
            ->has('suppliers', 1));

    patch("/businesses/{$business->getKey()}/products/{$product->getKey()}", [
        'name_ar' => $product->name_ar,
        'category_id' => $category->getKey(),
        'sku' => 'W-1',
        'weight_kg' => '2.500',
        'volume_m3' => '0.020000',
        'default_supplier_id' => $supplier->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $fresh = $product->fresh();
    expect($fresh->weight_kg)->toBe('2.500')
        ->and($fresh->volume_m3)->toBe('0.020000')
        ->and($fresh->default_supplier_id)->toBe((int) $supplier->getKey());
});

it('shows stock balances per warehouse on the product card (Batch B)', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name' => 'المخزن الرئيسي',
    ]);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'ST-1',
    ]);
    StockBalance::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => null,
        'variant_key' => 0,
        'on_hand' => '12.000',
        'reserved' => '3.000',
    ]);

    get("/businesses/{$business->getKey()}/products/{$product->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/Products/Show')
            ->where('canViewStock', true)
            ->where('stock_balances.0.warehouse_name', 'المخزن الرئيسي')
            ->where('stock_balances.0.on_hand', '12.000')
            ->where('stock_balances.0.reserved', '3.000')
            ->where('stock_balances.0.available', '9.000'));
});

it('searches the products list and shows stock and Retail price columns (Batch B)', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);
    $category = createCategory(['business_id' => $business->getKey()]);
    $unit = createUnit(['business_id' => $business->getKey()]);
    $cable = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'كابل نحاس',
        'sku' => 'CAB-9',
        'barcode' => '6221000000099',
    ]);
    createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة ليد',
        'sku' => 'LED-9',
    ]);
    assignUnit($cable, $unit, ProductUnit::ROLE_BASE);
    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $cable->getKey(),
        'unit_id' => $unit->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '99.0000',
    ]);
    StockBalance::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $cable->getKey(),
        'variant_id' => null,
        'variant_key' => 0,
        'on_hand' => '7.000',
        'reserved' => '0.000',
    ]);

    foreach (['كابل', 'CAB-9', '6221000000099'] as $term) {
        get("/businesses/{$business->getKey()}/products?search=".urlencode($term))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Catalog/Products/Index')
                ->has('products.data', 1)
                ->where('products.data.0.sku', 'CAB-9')
                ->where('products.data.0.stock_on_hand', '7.000')
                ->where('products.data.0.sale_price', '99.0000'));
    }
});

it('looks up related products by live search, excluding the product itself (Batch B)', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'كابل كهرباء',
        'sku' => 'CAB-1',
    ]);
    $other = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'كابل حراري',
        'sku' => 'CAB-2',
    ]);

    get("/businesses/{$business->getKey()}/catalog/product-lookup?q=".urlencode('كابل')."&exclude_id={$product->getKey()}")
        ->assertOk()
        ->assertJsonPath('products.0.id', (int) $other->getKey())
        ->assertJsonCount(1, 'products');
});
