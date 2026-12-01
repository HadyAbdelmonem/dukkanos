<?php

declare(strict_types=1);

use App\Modules\Catalog\Support\UnitConversionService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('freezes the factor and display name at creation (E3.15 mechanism)', function () {
    [$product, $piece, $carton] = conversionProduct();
    $service = new UnitConversionService;

    $snapshot = $service->snapshot($product, $carton->getKey(), '2');

    expect($snapshot->unitId)->toBe($carton->getKey())
        ->and($snapshot->unitQuantity->toStorageString())->toBe('2.000')
        ->and($snapshot->conversionFactor)->toBe('24.00000000')
        ->and($snapshot->baseQuantity->toStorageString())->toBe('48.000')
        ->and($snapshot->unitDisplayName)->toBe('كرتونة')
        ->and($snapshot->toArray())->toBe([
            'unit_id' => $carton->getKey(),
            'unit_quantity' => '2.000',
            'conversion_factor_snapshot' => '24.00000000',
            'base_quantity' => '48.000',
            'unit_display_name' => 'كرتونة',
        ]);
});

it('is untouched by a later factor change or unit rename (E3.15 mechanism)', function () {
    [$product, $piece, $carton] = conversionProduct();
    $service = new UnitConversionService;

    $snapshot = $service->snapshot($product, $carton->getKey(), '2');

    // Change the live factor and rename the unit afterwards.
    $product->productUnits()->where('unit_id', $carton->getKey())
        ->update(['conversion_factor' => '12']);
    $carton->update(['name_ar' => 'كرتونة كبيرة']);

    expect($snapshot->conversionFactor)->toBe('24.00000000')
        ->and($snapshot->baseQuantity->toStorageString())->toBe('48.000')
        ->and($snapshot->unitDisplayName)->toBe('كرتونة')
        // …while a fresh snapshot sees the new factor.
        ->and($service->snapshot($product, $carton->getKey(), '2')->conversionFactor)
        ->toBe('12.00000000');
});
