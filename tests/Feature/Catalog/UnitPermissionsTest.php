<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function unitBusiness(string $template): array
{
    $owner = createUser();
    $business = createBusinessFor($owner);
    $actor = createUser();
    addMemberWithRole($actor, $business, $template);

    actingAs($actor);

    return [$business, $actor];
}

it('a cashier can view units but cannot manage them', function () {
    [$business] = unitBusiness('cashier');

    get("/businesses/{$business->getKey()}/units")->assertOk();

    post("/businesses/{$business->getKey()}/units", [
        'name_ar' => 'كرتونة',
        'symbol' => 'كرتونة',
        'precision' => 0,
    ])->assertForbidden();
});

it('a manager can create units', function () {
    [$business] = unitBusiness('manager');

    post("/businesses/{$business->getKey()}/units", [
        'name_ar' => 'كرتونة',
        'symbol' => 'كرتونة',
        'precision' => 0,
    ])->assertRedirect("/businesses/{$business->getKey()}/units");
});

it('an accountant cannot manage units', function () {
    [$business] = unitBusiness('accountant');

    get("/businesses/{$business->getKey()}/units")->assertOk();

    post("/businesses/{$business->getKey()}/units", [
        'name_ar' => 'كرتونة',
        'symbol' => 'كرتونة',
        'precision' => 0,
    ])->assertForbidden();
});

it('a warehouse member cannot assign a unit to a product', function () {
    [$product, $piece, $carton] = conversionProduct();
    $businessId = $product->business_id;

    $actor = createUser();
    $business = Business::query()->findOrFail($businessId);
    addMemberWithRole($actor, $business, 'warehouse');
    actingAs($actor);

    post("/businesses/{$businessId}/products/{$product->getKey()}/units", [
        'unit_id' => $carton->getKey(),
        'unit_role' => 'selling',
        'conversion_factor' => '24',
    ])->assertForbidden();
});
