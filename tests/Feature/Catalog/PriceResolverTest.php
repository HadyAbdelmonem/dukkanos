<?php

declare(strict_types=1);

use App\Modules\Catalog\Support\PriceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('resolves the right quantity-break tier (E3.3)', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $resolver = new PriceResolver;

    // A 10+ break tier at 9.00 for pieces.
    createProductPrice([
        'business_id' => $product->business_id,
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '9.0000',
        'min_quantity' => '10.000',
    ]);

    expect($resolver->resolve($product, null, $piece->getKey(), $retail->getKey(), '1')?->price)
        ->toBe('10.0000')
        ->and($resolver->resolve($product, null, $piece->getKey(), $retail->getKey(), '9.999')?->price)
        ->toBe('10.0000')
        ->and($resolver->resolve($product, null, $piece->getKey(), $retail->getKey(), '10')?->price)
        ->toBe('9.0000')
        ->and($resolver->resolve($product, null, $piece->getKey(), $retail->getKey(), '50')?->price)
        ->toBe('9.0000');
});

it('returns null when no price exists for the unit and list', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $resolver = new PriceResolver;

    $wholesale = createPriceList(['business_id' => $product->business_id, 'name' => 'Wholesale']);

    expect($resolver->resolve($product, null, $piece->getKey(), $wholesale->getKey(), '1'))
        ->toBeNull();
});

it('suggests the factor-derived price but never overwrites the stored one (E3.3)', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $resolver = new PriceResolver;

    // Piece 10 x factor 24 = 240 suggested; the stored carton
    // price stays 200 (its own number).
    expect($resolver->suggestedPrice($product, $carton->getKey(), $retail->getKey()))
        ->toBe('240.0000')
        ->and($resolver->suggestedPrice($product, $piece->getKey(), $retail->getKey()))
        ->toBeNull();
});
