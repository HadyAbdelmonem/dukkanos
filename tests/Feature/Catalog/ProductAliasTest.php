<?php

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAlias;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\delete;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: Product} */
function aliasProduct(): array
{
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'P-1',
    ]);

    return [$business, $product];
}

it('adds an alias stored normalised', function () {
    [$business, $product] = aliasProduct();

    post("/businesses/{$business->getKey()}/products/{$product->getKey()}/aliases", [
        'alias' => 'كابل ١٢٣',
    ])->assertRedirect();

    /** @var ProductAlias $alias */
    $alias = ProductAlias::firstOrFail();

    expect($alias->alias)->toBe('كابل 123')
        ->and($alias->product_id)->toBe($product->getKey());

    assertDatabaseHas('audit_logs', [
        'action' => 'aliases.created',
        'auditable_type' => ProductAlias::class,
        'auditable_id' => $alias->getKey(),
        'business_id' => $business->getKey(),
    ]);
});

it('rejects an alias that already points to another product in the same business', function () {
    [$business, $product] = aliasProduct();
    $category = $product->category;
    $other = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'P-2',
    ]);

    post("/businesses/{$business->getKey()}/products/{$product->getKey()}/aliases", [
        'alias' => 'سلك',
    ])->assertRedirect();

    post("/businesses/{$business->getKey()}/products/{$other->getKey()}/aliases", [
        'alias' => 'سلك',
    ])->assertSessionHasErrors('alias');

    expect(ProductAlias::count())->toBe(1);
});

it('adding the same alias to the same product is idempotent', function () {
    [$business, $product] = aliasProduct();
    $url = "/businesses/{$business->getKey()}/products/{$product->getKey()}/aliases";

    post($url, ['alias' => 'سلك'])->assertRedirect();
    post($url, ['alias' => 'سلك'])->assertRedirect();

    expect(ProductAlias::count())->toBe(1);
});

it('removes an alias', function () {
    [$business, $product] = aliasProduct();
    $alias = ProductAlias::factory()->create(['product_id' => $product->getKey(), 'alias' => 'سلك']);

    delete("/businesses/{$business->getKey()}/products/{$product->getKey()}/aliases/{$alias->getKey()}")
        ->assertRedirect();

    assertDatabaseMissing('product_aliases', ['id' => $alias->getKey()]);
});
