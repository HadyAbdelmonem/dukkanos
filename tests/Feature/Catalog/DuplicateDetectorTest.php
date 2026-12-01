<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\ArchiveProductAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\DuplicateDetector;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** @return array{business: Business, owner: User, lamp: Product, lampAlef: Product, cable: Product} */
function detectorCatalogue(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey()]);

    $make = fn (array $attrs): Product => createProduct(array_merge([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
    ], $attrs));

    return [
        'business' => $business,
        'owner' => $owner,
        'lamp' => $make(['name_ar' => 'لمبة LED موفرة 9 وات', 'sku' => 'LED-9W', 'barcode' => '6221001111111']),
        'lampAlef' => $make(['name_ar' => 'لمبه LED موفره 9 وات', 'sku' => 'LED-9X', 'barcode' => '6221002222222']),
        'cable' => $make(['name_ar' => 'كابل كهرباء 2.5 مم', 'sku' => 'CAB-2.5', 'barcode' => '6221003333333']),
    ];
}

it('detects duplicates by normalised name (alef/teh forms)', function () {
    $c = detectorCatalogue();
    $detector = new DuplicateDetector;

    $ids = $detector->candidatesFor($c['lamp'])->map(fn ($p) => $p->getKey())->all();

    expect($ids)->toContain($c['lampAlef']->getKey())
        ->and($ids)->not->toContain($c['lamp']->getKey())
        ->and($ids)->not->toContain($c['cable']->getKey());
});

it('excludes archived products and other tenants', function () {
    $c = detectorCatalogue();
    $detector = new DuplicateDetector;

    app(ArchiveProductAction::class)($c['lampAlef'], $c['owner']);
    $otherBusiness = createBusinessFor($c['owner']);
    createProduct([
        'business_id' => $otherBusiness->getKey(),
        'category_id' => createCategory(['business_id' => $otherBusiness->getKey()])->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9Z',
    ]);

    expect($detector->candidatesFor($c['lamp'])->map(fn ($p) => $p->getKey())->all())->toBe([]);
});

it('reports why a candidate matches, including barcode and SKU', function () {
    $c = detectorCatalogue();
    $detector = new DuplicateDetector;

    // Barcode and SKU duplicates cannot be CREATED through
    // the app (unique indexes per business, F3.1) — the
    // detector covers them for legacy/import data, so the
    // match reasons are checked on in-memory models.
    $sameBarcode = Product::factory()->make([
        'name_ar' => 'سلك نحاس',
        'sku' => 'WIRE-9',
        'barcode' => '6221003333333',
    ]);
    $sameSku = Product::factory()->make([
        'name_ar' => 'موصل كهربائي',
        'sku' => 'cab-2.5',
        'barcode' => '6221004444444',
    ]);

    expect($detector->matchedOn($c['lamp'], $c['lampAlef']))->toBe(['name'])
        ->and($detector->matchedOn($c['cable'], $sameBarcode))->toBe(['barcode'])
        ->and($detector->matchedOn($c['cable'], $sameSku))->toBe(['sku']);
});
