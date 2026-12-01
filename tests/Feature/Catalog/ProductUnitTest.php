<?php

declare(strict_types=1);

use App\Modules\Catalog\Models\ProductUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\delete;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('makes the first assigned unit the base with factor 1', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
    ]);
    $carton = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'كرتونة']);

    // The caller asked for selling/24 — the first assignment is
    // forced to base/1.
    post("/businesses/{$business->getKey()}/products/{$product->getKey()}/units", [
        'unit_id' => $carton->getKey(),
        'unit_role' => 'selling',
        'conversion_factor' => '24',
    ])->assertRedirect("/businesses/{$business->getKey()}/products/{$product->getKey()}");

    $row = $product->fresh()->productUnits()->firstOrFail();
    expect($row->unit_role)->toBe(ProductUnit::ROLE_BASE)
        ->and($row->conversion_factor)->toBe('1.00000000');
});

it('assigns a second unit and refuses a second base', function () {
    [$product, $piece, $carton] = conversionProduct();
    $businessId = $product->business_id;

    post("/businesses/{$businessId}/products/{$product->getKey()}/units", [
        'unit_id' => $carton->getKey(),
        'unit_role' => 'base',
        'conversion_factor' => '1',
    ])->assertSessionHasErrors('unit_role');

    $roles = $product->fresh()->productUnits()->pluck('unit_role')->all();
    expect($roles)->toBe(['base', 'selling', 'selling']);
});

it('refuses a zero or negative factor', function () {
    [$product, $piece, $carton] = conversionProduct();
    $businessId = $product->business_id;
    $extra = createUnit(['business_id' => $businessId, 'name_ar' => 'صندوق']);

    post("/businesses/{$businessId}/products/{$product->getKey()}/units", [
        'unit_id' => $extra->getKey(),
        'unit_role' => 'selling',
        'conversion_factor' => '0',
    ])->assertSessionHasErrors('conversion_factor');
});

it('refuses a unit from another business', function () {
    [$product, $piece] = conversionProduct();
    $businessId = $product->business_id;
    $otherOwner = createUser();
    $other = createBusinessFor($otherOwner);
    $foreign = createUnit(['business_id' => $other->getKey()]);

    post("/businesses/{$businessId}/products/{$product->getKey()}/units", [
        'unit_id' => $foreign->getKey(),
        'unit_role' => 'selling',
        'conversion_factor' => '2',
    ])->assertSessionHasErrors('unit_id');
});

it('recomputes factors when the base unit changes', function () {
    [$product, $piece, $carton, $roll] = conversionProduct();
    $businessId = $product->business_id;

    $cartonRow = $product->productUnits()->where('unit_id', $carton->getKey())->firstOrFail();

    post("/businesses/{$businessId}/products/{$product->getKey()}/units/{$cartonRow->getKey()}/set-base")
        ->assertRedirect("/businesses/{$businessId}/products/{$product->getKey()}");

    $factors = $product->fresh()->productUnits()->with('unit')->get()
        ->mapWithKeys(fn (ProductUnit $row) => [$row->unit->name_ar => [$row->unit_role, $row->conversion_factor]])
        ->all();

    // piece: 1/24 = 0.04166667 (selling); carton: 1 (base); roll: 100/24 = 4.16666667.
    expect($factors['قطعة'])->toBe(['selling', '0.04166667'])
        ->and($factors['كرتونة'])->toBe(['base', '1.00000000'])
        ->and($factors['لفة'])->toBe(['selling', '4.16666667']);
});

it('refuses to remove the base unit but allows removing another', function () {
    [$product, $piece, $carton] = conversionProduct();
    $businessId = $product->business_id;

    $baseRow = $product->productUnits()->where('unit_id', $piece->getKey())->firstOrFail();
    $cartonRow = $product->productUnits()->where('unit_id', $carton->getKey())->firstOrFail();

    delete("/businesses/{$businessId}/products/{$product->getKey()}/units/{$baseRow->getKey()}")
        ->assertSessionHasErrors('unit');

    delete("/businesses/{$businessId}/products/{$product->getKey()}/units/{$cartonRow->getKey()}")
        ->assertRedirect("/businesses/{$businessId}/products/{$product->getKey()}");

    expect($cartonRow->fresh())->toBeNull();
});

it('refuses a barcode already used by another unit of the product', function () {
    [$product, $piece, $carton] = conversionProduct();
    $businessId = $product->business_id;
    $extra = createUnit(['business_id' => $businessId, 'name_ar' => 'صندوق']);

    post("/businesses/{$businessId}/products/{$product->getKey()}/units", [
        'unit_id' => $extra->getKey(),
        'unit_role' => 'selling',
        'conversion_factor' => '2',
        'barcode' => 'U-1',
    ])->assertRedirect();

    $another = createUnit(['business_id' => $businessId, 'name_ar' => 'علبة']);
    post("/businesses/{$businessId}/products/{$product->getKey()}/units", [
        'unit_id' => $another->getKey(),
        'unit_role' => 'selling',
        'conversion_factor' => '3',
        'barcode' => 'U-1',
    ])->assertSessionHasErrors('barcode');
});
