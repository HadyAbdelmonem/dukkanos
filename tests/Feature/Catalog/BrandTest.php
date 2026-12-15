<?php

use App\Modules\Catalog\Models\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('creates a brand and audits it', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    post("/businesses/{$business->getKey()}/brands", ['name' => 'Schneider'])->assertRedirect();

    /** @var Brand $brand */
    $brand = Brand::firstOrFail();

    expect($brand->business_id)->toBe($business->getKey())
        ->and($brand->is_active)->toBeTrue();

    assertDatabaseHas('audit_logs', [
        'action' => 'brands.created',
        'auditable_type' => Brand::class,
        'auditable_id' => $brand->getKey(),
        'business_id' => $business->getKey(),
    ]);
});

it('rejects a duplicate brand name in the same business but allows it in another', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $other = createBusinessFor($user);
    createBrand(['business_id' => $business->getKey(), 'name' => 'Schneider']);

    post("/businesses/{$business->getKey()}/brands", ['name' => 'Schneider'])
        ->assertSessionHasErrors('name');

    post("/businesses/{$other->getKey()}/brands", ['name' => 'Schneider'])->assertRedirect();

    assertDatabaseMissing('brands', ['business_id' => $business->getKey(), 'name' => 'Schneider', 'id' => 999]);
    expect(Brand::where('business_id', $other->getKey())->where('name', 'Schneider')->exists())->toBeTrue();
});

it('archives a brand and it can no longer be used for new products', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $brand = createBrand(['business_id' => $business->getKey()]);
    $category = createCategory(['business_id' => $business->getKey()]);

    post("/businesses/{$business->getKey()}/brands/{$brand->getKey()}/archive")->assertRedirect();
    expect($brand->fresh()->is_active)->toBeFalse();

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'منتج',
        'category_id' => $category->getKey(),
        'brand_id' => $brand->getKey(),
        'sku' => 'SKU-1',
    ])->assertSessionHasErrors('brand_id');
});

it('renames a brand', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $brand = createBrand(['business_id' => $business->getKey(), 'name' => 'قديم']);

    patch("/businesses/{$business->getKey()}/brands/{$brand->getKey()}", ['name' => 'جديد'])
        ->assertRedirect();

    expect($brand->fresh()->name)->toBe('جديد');
});
