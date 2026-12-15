<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

it('creates and lists units of one business only', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $other = createBusinessFor($owner);
    createUnit(['business_id' => $other->getKey(), 'name_ar' => 'وحدة غريبة']);

    post("/businesses/{$business->getKey()}/units", [
        'name_ar' => 'كرتونة',
        'symbol' => 'كرتونة',
        'precision' => 0,
    ])->assertRedirect("/businesses/{$business->getKey()}/units");

    get("/businesses/{$business->getKey()}/units")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/Units/Index')
            ->has('units.data', 1)
            ->where('units.data.0.name_ar', 'كرتونة'));
});

it('rejects a precision outside 0-3', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    post("/businesses/{$business->getKey()}/units", [
        'name_ar' => 'كيلو',
        'symbol' => 'كجم',
        'precision' => 4,
    ])->assertSessionHasErrors('precision');
});

it('updates a unit and renames without touching history', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $unit = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة']);

    put("/businesses/{$business->getKey()}/units/{$unit->getKey()}", [
        'name_ar' => 'قطعة صغيرة',
        'symbol' => 'قط',
        'precision' => 0,
    ])->assertRedirect("/businesses/{$business->getKey()}/units");

    expect($unit->fresh()->name_ar)->toBe('قطعة صغيرة');
});

it('refuses to delete a unit that a product uses', function () {
    [$product, $piece] = conversionProduct();
    $businessId = $product->business_id;

    delete("/businesses/{$businessId}/units/{$piece->getKey()}")
        ->assertSessionHasErrors('unit');

    expect($piece->fresh())->not->toBeNull();
});

it('deletes an unused unit', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $unit = createUnit(['business_id' => $business->getKey()]);

    delete("/businesses/{$business->getKey()}/units/{$unit->getKey()}")
        ->assertRedirect("/businesses/{$business->getKey()}/units");

    expect($unit->fresh())->toBeNull();
});

it('404s a foreign unit id', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $other = createBusinessFor($owner);
    $foreign = createUnit(['business_id' => $other->getKey()]);

    get("/businesses/{$business->getKey()}/units/{$foreign->getKey()}/edit")->assertNotFound();
});
