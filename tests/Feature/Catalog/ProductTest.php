<?php

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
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
