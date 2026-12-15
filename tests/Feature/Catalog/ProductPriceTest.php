<?php

declare(strict_types=1);

use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\delete;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('sets distinct piece and carton prices (E3.3)', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    // The carton price is its own number (200), not 24 x 10.
    $piecePrice = ProductPrice::query()->where('unit_id', $piece->getKey())->firstOrFail();
    $cartonPrice = ProductPrice::query()->where('unit_id', $carton->getKey())->firstOrFail();

    expect($piecePrice->price)->toBe('10.0000')
        ->and($cartonPrice->price)->toBe('200.0000');

    // Change the piece price — the carton price must not move.
    post("/businesses/{$businessId}/products/{$product->getKey()}/prices", [
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '12.5',
        'reason' => 'supplier raised the price',
    ])->assertRedirect("/businesses/{$businessId}/products/{$product->getKey()}");

    expect($piecePrice->fresh()->price)->toBe('12.5000')
        ->and($cartonPrice->fresh()->price)->toBe('200.0000');
});

it('refuses a price below the floor', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    post("/businesses/{$businessId}/products/{$product->getKey()}/prices", [
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '5',
        'minimum_price' => '8',
    ])->assertSessionHasErrors('price');
});

it('refuses a price for a unit not assigned to the product', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;
    $otherUnit = createUnit(['business_id' => $businessId, 'name_ar' => 'صندوق']);

    post("/businesses/{$businessId}/products/{$product->getKey()}/prices", [
        'unit_id' => $otherUnit->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '5',
    ])->assertSessionHasErrors('unit_id');
});

it('sets a variant price independently of the product price', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    $variant = ProductVariant::factory()->create([
        'product_id' => $product->getKey(),
        'name' => 'أحمر',
        'sku' => 'V-RED',
    ]);

    post("/businesses/{$businessId}/products/{$product->getKey()}/prices", [
        'variant_id' => $variant->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '15',
    ])->assertRedirect("/businesses/{$businessId}/products/{$product->getKey()}");

    $rows = ProductPrice::query()
        ->where('product_id', $product->getKey())
        ->where('unit_id', $piece->getKey())
        ->get();

    expect($rows)->toHaveCount(2)
        ->and($rows->where('variant_id', $variant->getKey())->first()->price)->toBe('15.0000');
});

it('removes a price and records it in history', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    $row = ProductPrice::query()->where('unit_id', $carton->getKey())->firstOrFail();

    delete("/businesses/{$businessId}/products/{$product->getKey()}/prices/{$row->getKey()}")
        ->assertRedirect("/businesses/{$businessId}/products/{$product->getKey()}");

    expect($row->fresh())->toBeNull()
        ->and(PriceHistory::query()
            ->where('product_price_id', $row->getKey())
            ->whereNull('new_value')
            ->exists())->toBeTrue();
});

it('rejects more than 4 decimals', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    post("/businesses/{$businessId}/products/{$product->getKey()}/prices", [
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.12345',
    ])->assertSessionHasErrors('price');
});
