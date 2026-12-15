<?php

declare(strict_types=1);

use App\Modules\Catalog\Support\UnitConversionService;
use App\Shared\Quantity\Quantity;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('converts carton to pieces and back (E3.2)', function () {
    [$product, $piece, $carton] = conversionProduct();
    $service = new UnitConversionService;

    expect($service->toBase($product, $carton->getKey(), '2')->toStorageString())
        ->toBe('48.000')
        ->and($service->fromBase($product, $carton->getKey(), '48')->toStorageString())
        ->toBe('2.000');
});

it('converts roll to metres and handles fractional quantities (E3.2)', function () {
    [$product, $piece, $carton, $roll] = conversionProduct();
    $service = new UnitConversionService;

    // 1.5 rolls = 150 metres; 100 metres = 1 roll.
    expect($service->toBase($product, $roll->getKey(), '1.5')->toStorageString())
        ->toBe('150.000')
        ->and($service->fromBase($product, $roll->getKey(), '100')->toStorageString())
        ->toBe('1.000');
});

it('keeps round-trips within the documented bound (E3.2)', function () {
    [$product, $piece, $carton] = conversionProduct();
    $service = new UnitConversionService;

    // Exact case: 48 pieces -> 2 cartons -> 48 pieces.
    $exact = $service->toBase($product, $carton->getKey(),
        $service->fromBase($product, $carton->getKey(), '48')->toStorageString());
    expect($exact->toStorageString())->toBe('48.000');

    // Indivisible case: 100 pieces -> 4.167 cartons -> 100.008 pieces.
    // Error 0.008 must stay within factor x 0.5 x 10^-3 = 0.012.
    $roundTrip = $service->toBase($product, $carton->getKey(),
        $service->fromBase($product, $carton->getKey(), '100')->toStorageString());
    expect($roundTrip->toStorageString())->toBe('100.008')
        ->and($roundTrip->subtract(Quantity::fromString('100'))->abs()->isLessThan(Quantity::fromString('0.012')))
        ->toBeTrue();
});

it('rejects zero, negative and invalid conversion factors (E3.2)', function () {
    expect(fn () => UnitConversionService::normaliseFactor('0'))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => UnitConversionService::normaliseFactor('-5'))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => UnitConversionService::normaliseFactor('abc'))
        ->toThrow(InvalidArgumentException::class)
        ->and(UnitConversionService::normaliseFactor('24'))->toBe('24.00000000');
});

it('rejects a quantity with more decimals than the unit allows', function () {
    [$product, $piece] = conversionProduct();
    $service = new UnitConversionService;

    // Pieces have precision 0 — 1.5 pieces is not enterable.
    expect(fn () => $service->toBase($product, $piece->getKey(), '1.5'))
        ->toThrow(InvalidArgumentException::class);
});

it('rejects a unit that is not assigned to the product', function () {
    [$product] = conversionProduct();
    $other = createUnit(['business_id' => $product->business_id]);
    $service = new UnitConversionService;

    expect(fn () => $service->toBase($product, $other->getKey(), '1'))
        ->toThrow(InvalidArgumentException::class);
});
