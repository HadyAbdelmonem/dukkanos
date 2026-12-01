<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\ArchiveProductAction;
use App\Modules\Catalog\Actions\SetProductPriceAction;
use App\Modules\Catalog\Actions\SetProductUnitAction;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\CatalogSpreadsheetService;
use App\Modules\Catalog\Support\SeedDefaultPriceList;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Category, 3: Product, 4: Product} */
function exportBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'تأسيس']);
    $otherCategory = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'إنارة']);
    $unit = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة']);

    $lamp = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'name_en' => 'LED Lamp 9W',
        'sku' => 'LED-9W',
        'barcode' => '6221001111111',
    ]);
    app(SetProductUnitAction::class)(
        $lamp, ['unit_id' => $unit->getKey()], $owner,
    );
    app(SetProductPriceAction::class)(
        $lamp, [
            'unit_id' => $unit->getKey(),
            'price_list_id' => app(SeedDefaultPriceList::class)->for($business)->getKey(),
            'price' => '45.5000',
        ], $owner,
    );

    $cable = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $otherCategory->getKey(),
        'name_ar' => 'كابل كهرباء 2.5 مم',
        'sku' => 'CAB-2.5',
        'barcode' => '6221003333333',
    ]);

    return [$business, $owner, $category, $lamp, $cable];
}

it('exports the catalog as xlsx with the template columns', function () {
    [$business] = exportBusiness();

    $response = get("/businesses/{$business->getKey()}/catalog/export?format=xlsx");
    $response->assertOk();
    $response->assertHeader('content-disposition', 'attachment; filename=catalog-export.xlsx');

    $path = tempnam(sys_get_temp_dir(), 'export-').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $service = new CatalogSpreadsheetService;
    $rows = $service->readRows($path);

    expect($rows)->toHaveCount(2);

    $lampRow = collect($rows)->first(fn ($row) => $row->sku === 'LED-9W');
    expect($lampRow->nameAr)->toBe('لمبة LED موفرة 9 وات')
        ->and($lampRow->categoryName)->toBe('تأسيس')
        ->and($lampRow->unitName)->toBe('قطعة')
        ->and($lampRow->price)->toBe('45.5');
});

it('exports as csv and respects the category filter', function () {
    [$business, , $category] = exportBusiness();

    $response = get("/businesses/{$business->getKey()}/catalog/export?format=csv&category={$category->getKey()}");
    $response->assertOk();

    $path = tempnam(sys_get_temp_dir(), 'export-').'.csv';
    file_put_contents($path, $response->streamedContent());
    $rows = (new CatalogSpreadsheetService)->readRows($path);

    expect($rows)->toHaveCount(1)
        ->and(collect($rows)->first()->sku)->toBe('LED-9W');
});

it('excludes archived products and forbids export for a cashier', function () {
    [$business, $owner] = exportBusiness();
    $lamp = Product::query()->where('sku', 'LED-9W')->firstOrFail();
    app(ArchiveProductAction::class)($lamp, $owner);

    $response = get("/businesses/{$business->getKey()}/catalog/export?format=xlsx");
    $response->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'export-').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $rows = (new CatalogSpreadsheetService)->readRows($path);

    expect($rows)->toHaveCount(1)
        ->and(collect($rows)->first()->sku)->toBe('CAB-2.5');

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/catalog/export")->assertForbidden();
});

it('exports the template with Arabic headers and an instructions sheet', function () {
    [$business] = exportBusiness();

    $response = get("/businesses/{$business->getKey()}/catalog/imports/template");
    $response->assertOk();
    $response->assertHeader('content-disposition', 'attachment; filename=catalog-import-template.xlsx');

    $path = tempnam(sys_get_temp_dir(), 'template-').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $spreadsheet = IOFactory::load($path);

    expect($spreadsheet->getSheetNames())->toBe(['products', 'تعليمات'])
        ->and((new CatalogSpreadsheetService)->readHeaders($path))
        ->toBe(CatalogSpreadsheetService::HEADERS_AR);
});
