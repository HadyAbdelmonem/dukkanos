<?php

declare(strict_types=1);

use App\Modules\Catalog\Models\PriceList;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

it('seeds a default Retail list for a new business', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    $lists = PriceList::query()
        ->where('business_id', $business->getKey())->get();

    expect($lists)->toHaveCount(1)
        ->and($lists->first()->name)->toBe('Retail');
});

it('creates and lists price lists of one business only', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $other = createBusinessFor($owner);
    createPriceList(['business_id' => $other->getKey(), 'name' => 'Wholesale']);

    post("/businesses/{$business->getKey()}/price-lists", [
        'name' => 'Wholesale',
    ])->assertRedirect("/businesses/{$business->getKey()}/price-lists");

    get("/businesses/{$business->getKey()}/price-lists")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/PriceLists/Index')
            ->has('priceLists.data', 2));
});

it('rejects a duplicate list name in the same business', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    post("/businesses/{$business->getKey()}/price-lists", [
        'name' => 'Retail',
    ])->assertSessionHasErrors('name');
});

it('archives a price list', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $list = createPriceList(['business_id' => $business->getKey(), 'name' => 'Wholesale']);

    post("/businesses/{$business->getKey()}/price-lists/{$list->getKey()}/archive")
        ->assertRedirect("/businesses/{$business->getKey()}/price-lists");

    expect($list->fresh()->status)->toBe('archived');
});

it('404s a foreign price list id', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $other = createBusinessFor($owner);
    $foreign = createPriceList(['business_id' => $other->getKey()]);

    get("/businesses/{$business->getKey()}/price-lists/{$foreign->getKey()}/edit")->assertNotFound();
});

it('refuses to archive the default price list when no other active list has prices', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    // The seeded Retail list is the resolver's default (first active).
    $default = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();
    // Another active list exists but has NO price rows — archiving
    // the default would leave sales with an empty replacement.
    createPriceList(['business_id' => $business->getKey(), 'name' => 'Wholesale']);

    post("/businesses/{$business->getKey()}/price-lists/{$default->getKey()}/archive")
        ->assertSessionHasErrors('price_list');

    expect($default->fresh()->status)->toBe('active');
});

it('refuses to archive the default price list through the update status field', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $default = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    put("/businesses/{$business->getKey()}/price-lists/{$default->getKey()}", [
        'status' => 'archived',
    ])->assertSessionHasErrors('price_list');

    expect($default->fresh()->status)->toBe('active');
});

it('archives the default price list when another active list has prices', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $default = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();
    $replacement = createPriceList(['business_id' => $business->getKey(), 'name' => 'Wholesale']);

    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
    ]);
    $unit = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة']);
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'price_list_id' => $replacement->getKey(),
        'price' => '10.0000',
    ]);

    post("/businesses/{$business->getKey()}/price-lists/{$default->getKey()}/archive")
        ->assertRedirect("/businesses/{$business->getKey()}/price-lists");

    expect($default->fresh()->status)->toBe('archived')
        ->and($replacement->fresh()->status)->toBe('active');
});
