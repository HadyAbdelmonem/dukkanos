<?php

declare(strict_types=1);

use App\Modules\Catalog\Models\PriceList;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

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
