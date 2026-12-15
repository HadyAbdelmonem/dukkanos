<?php

declare(strict_types=1);

use App\Modules\Catalog\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

function scaleSettingsUrl(int $businessId): string
{
    return "/businesses/{$businessId}/catalog/scale-barcodes";
}

it('saves the scale settings and shows them back', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    actingAs($owner);

    patch(scaleSettingsUrl($business->getKey()), [
        'prefixes' => ['21', '22'],
        'item_code_length' => 5,
        'item_code_position' => 2,
        'value_field' => 'price',
        'value_decimals' => 2,
        'check_digit' => true,
    ])->assertRedirect();

    $config = $business->fresh()->settings->scale_barcode_config;

    expect($config['prefixes'])->toBe(['21', '22'])
        ->and($config['value_field'])->toBe('price')
        ->and($config['value_decimals'])->toBe(2);
});

it('rejects a bad prefix at validation', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    actingAs($owner);

    patch(scaleSettingsUrl($business->getKey()), [
        'prefixes' => ['2X'],
        'item_code_length' => 5,
        'item_code_position' => 2,
        'value_field' => 'weight',
        'value_decimals' => 3,
        'check_digit' => true,
    ])->assertSessionHasErrors('prefixes.0');
});

it('forbids a cashier from the scale settings', function () {
    $owner = createUser();
    $business = createBusinessFor($owner);
    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get(scaleSettingsUrl($business->getKey()))->assertForbidden();
});

it('accepts a scale item code on product create and refuses a duplicate', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'تأسيس']);

    $payload = [
        'category_id' => $category->getKey(),
        'name_ar' => 'سلك نحاس 2.5 مم',
        'sku' => 'WIRE-2.5',
        'scale_item_code' => '00123',
        'tax_class' => 'exempt',
    ];

    actingAs($owner);

    post("/businesses/{$business->getKey()}/products", $payload)
        ->assertRedirect();

    expect(Product::query()->where('business_id', $business->getKey())->where('scale_item_code', '00123')->exists())->toBeTrue();

    post("/businesses/{$business->getKey()}/products", array_merge($payload, [
        'name_ar' => 'سلك نحاس 4 مم',
        'sku' => 'WIRE-4',
    ]))->assertSessionHasErrors('scale_item_code');
});
