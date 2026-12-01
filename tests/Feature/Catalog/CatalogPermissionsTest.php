<?php

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: Category, 2: User} */
function catalogBusiness(string $template): array
{
    $owner = createUser();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey()]);
    $actor = createUser();
    addMemberWithRole($actor, $business, $template);

    actingAs($actor);

    return [$business, $category, $actor];
}

it('a cashier can view the catalog but cannot create products', function () {
    [$business, $category] = catalogBusiness('cashier');

    get("/businesses/{$business->getKey()}/products")->assertOk();

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $category->getKey(),
        'sku' => 'SKU-1',
    ])->assertForbidden();
});

it('a manager can create and archive products', function () {
    [$business, $category] = catalogBusiness('manager');

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $category->getKey(),
        'sku' => 'SKU-1',
    ])->assertRedirect();

    /** @var Product $product */
    $product = Product::firstOrFail();

    post("/businesses/{$business->getKey()}/products/{$product->getKey()}/archive")->assertRedirect();

    expect($product->fresh()->status)->toBe(Product::STATUS_ARCHIVED);
});

it('an accountant can view but cannot manage categories or brands', function () {
    [$business] = catalogBusiness('accountant');

    get("/businesses/{$business->getKey()}/categories")->assertOk();

    post("/businesses/{$business->getKey()}/categories", ['name_ar' => 'تصنيف'])
        ->assertForbidden();
    post("/businesses/{$business->getKey()}/brands", ['name' => 'Brand'])
        ->assertForbidden();
});

it('a warehouse member can view products but cannot archive them', function () {
    [$business, $category] = catalogBusiness('warehouse');
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'SKU-1',
    ]);

    get("/businesses/{$business->getKey()}/products/{$product->getKey()}")->assertOk();

    post("/businesses/{$business->getKey()}/products/{$product->getKey()}/archive")
        ->assertForbidden();
});

it('a guest cannot open the catalog at all', function () {
    $business = createBusiness();

    get("/businesses/{$business->getKey()}/products")->assertRedirect('/login');
});
