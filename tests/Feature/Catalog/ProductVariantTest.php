<?php

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @param array<string, mixed> $overrides */
function variantProduct(array $overrides = []): Product
{
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);

    return createProduct(array_merge([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'product_type' => Product::TYPE_VARIANT,
        'sku' => 'P-1',
    ], $overrides));
}

it('creates a variant on a variant-type product', function () {
    $product = variantProduct();
    $businessId = $product->business_id;

    post("/businesses/{$businessId}/products/{$product->getKey()}/variants", [
        'name' => 'أحمر',
        'sku' => 'V-RED',
        'barcode' => '6221000000010',
    ])->assertRedirect();

    /** @var ProductVariant $variant */
    $variant = ProductVariant::firstOrFail();

    expect($variant->product_id)->toBe($product->getKey())
        ->and($variant->is_active)->toBeTrue();

    assertDatabaseHas('audit_logs', [
        'action' => 'variants.created',
        'auditable_type' => ProductVariant::class,
        'auditable_id' => $variant->getKey(),
        'business_id' => $businessId,
    ]);
});

it('refuses a variant on a stock or service product', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $stock = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'product_type' => Product::TYPE_STOCK,
        'sku' => 'P-1',
    ]);

    post("/businesses/{$business->getKey()}/products/{$stock->getKey()}/variants", [
        'name' => 'أحمر',
        'sku' => 'V-1',
    ])->assertSessionHasErrors('product');

    assertDatabaseMissing('product_variants', ['sku' => 'V-1']);
});

it('rejects a variant sku colliding with a product sku in the same business', function () {
    $product = variantProduct();
    $businessId = $product->business_id;
    $category = $product->category;

    createProduct([
        'business_id' => $businessId,
        'category_id' => $category->getKey(),
        'sku' => 'COLLIDE',
    ]);

    post("/businesses/{$businessId}/products/{$product->getKey()}/variants", [
        'name' => 'أحمر',
        'sku' => 'COLLIDE',
    ])->assertSessionHasErrors('sku');
});

it('rejects a variant barcode colliding with a product barcode in the same business', function () {
    $product = variantProduct();
    $businessId = $product->business_id;

    post("/businesses/{$businessId}/products/{$product->getKey()}/variants", [
        'name' => 'أحمر',
        'sku' => 'V-1',
        'barcode' => '6221000000001',
    ])->assertRedirect();

    post("/businesses/{$businessId}/products/{$product->getKey()}/variants", [
        'name' => 'أزرق',
        'sku' => 'V-2',
        'barcode' => '6221000000001',
    ])->assertSessionHasErrors('barcode');
});

it('updates a variant', function () {
    $product = variantProduct();
    $variant = ProductVariant::factory()->create(['product_id' => $product->getKey(), 'sku' => 'V-1', 'name' => 'قديم']);

    patch("/businesses/{$product->business_id}/products/{$product->getKey()}/variants/{$variant->getKey()}", [
        'name' => 'جديد',
    ])->assertRedirect();

    expect($variant->fresh()->name)->toBe('جديد');
});
