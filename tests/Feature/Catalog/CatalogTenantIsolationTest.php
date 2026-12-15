<?php

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('a foreign product id 404s', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $other = createBusinessFor($user);
    $category = createCategory(['business_id' => $other->getKey()]);
    $foreign = createProduct([
        'business_id' => $other->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'SKU-1',
    ]);

    get("/businesses/{$business->getKey()}/products/{$foreign->getKey()}")->assertNotFound();
    get("/businesses/{$business->getKey()}/products/999999")->assertNotFound();
});

it('a foreign category id 404s on edit and archive', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $other = createBusinessFor($user);
    $foreign = createCategory(['business_id' => $other->getKey()]);

    get("/businesses/{$business->getKey()}/categories/{$foreign->getKey()}/edit")->assertNotFound();
    post("/businesses/{$business->getKey()}/categories/{$foreign->getKey()}/archive")->assertNotFound();
});

it('a foreign category cannot be used when creating a product (no leak, 422)', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $other = createBusinessFor($user);
    $foreign = createCategory(['business_id' => $other->getKey()]);

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $foreign->getKey(),
        'sku' => 'SKU-1',
    ])->assertSessionHasErrors('category_id');

    assertDatabaseMissing('products', ['sku' => 'SKU-1']);
});

it('a foreign variant cannot be updated through another business product', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $other = createBusinessFor($user);
    $category = createCategory(['business_id' => $other->getKey()]);
    $foreignProduct = createProduct([
        'business_id' => $other->getKey(),
        'category_id' => $category->getKey(),
        'product_type' => Product::TYPE_VARIANT,
        'sku' => 'P-1',
    ]);
    $variant = ProductVariant::factory()->create([
        'product_id' => $foreignProduct->getKey(),
        'sku' => 'V-1',
    ]);
    $ownCategory = createCategory(['business_id' => $business->getKey()]);
    $ownProduct = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $ownCategory->getKey(),
        'product_type' => Product::TYPE_VARIANT,
        'sku' => 'P-2',
    ]);

    // The variant belongs to the foreign product: resolving it
    // through the own product must 404.
    \Pest\Laravel\patch(
        "/businesses/{$business->getKey()}/products/{$ownProduct->getKey()}/variants/{$variant->getKey()}",
        ['name' => 'مخترق'],
    )->assertNotFound();

    expect($variant->fresh()->name)->not->toBe('مخترق');
});
