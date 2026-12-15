<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('lets a cashier view prices and history but not set prices or run bulk updates', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $business = Business::findOrFail($product->business_id);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');

    actingAs($cashier);

    get("/businesses/{$business->getKey()}/price-lists")->assertOk();

    post("/businesses/{$business->getKey()}/products/{$product->getKey()}/prices", [
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '99',
    ])->assertForbidden();

    post("/businesses/{$business->getKey()}/bulk-prices/apply", [
        'mode' => 'percentage',
        'amount' => '10',
        'rounding_step' => '0.5',
    ])->assertForbidden();
});

it('lets a manager set prices and run bulk updates', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $business = Business::findOrFail($product->business_id);

    $manager = createUser();
    addMemberWithRole($manager, $business, 'manager');

    actingAs($manager);

    post("/businesses/{$business->getKey()}/products/{$product->getKey()}/prices", [
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '11',
    ])->assertRedirect("/businesses/{$business->getKey()}/products/{$product->getKey()}");

    post("/businesses/{$business->getKey()}/bulk-prices/apply", [
        'mode' => 'percentage',
        'amount' => '10',
        'rounding_step' => '0.5',
    ])->assertRedirect("/businesses/{$business->getKey()}/bulk-prices");
});
