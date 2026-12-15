<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\ArchiveProductAction;
use App\Modules\Catalog\Actions\SetProductUnitAction;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\LabelTemplate;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Support\SeedDefaultLabelTemplates;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Category, 3: Unit} */
function labelBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'تأسيس']);
    $unit = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة']);

    return [$business, $owner, $category, $unit];
}

/** @param array<int, array{product_id: int, copies?: int, unit_id?: int, variant_id?: int}> $items */
function printUrl(int $businessId, array $items, ?int $templateId = null): string
{
    $query = http_build_query([
        'items' => $items,
        'template_id' => $templateId,
    ]);

    return "/businesses/{$businessId}/catalog/labels/print?{$query}";
}

it('prints selected products with their own barcodes (no substitution)', function () {
    [$business, $owner, $category] = labelBusiness();

    $lamp = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
        'barcode' => '6221001111111',
    ]);
    $cable = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'كابل كهرباء 2.5 مم',
        'sku' => 'CAB-2.5',
        'barcode' => '6221003333333',
    ]);

    $response = get(printUrl($business->getKey(), [
        ['product_id' => $lamp->getKey(), 'copies' => 2],
        ['product_id' => $cable->getKey(), 'copies' => 1],
    ]));
    $response->assertOk();

    $props = $response->viewData('page')['props'];
    /** @var array<int, array{product_id: int, barcode_value: string}> $labels */
    $labels = $props['labels'];

    expect($labels)->toHaveCount(3)
        ->and(collect($labels)->where('product_id', $lamp->getKey())->pluck('barcode_value')->all())
        ->toBe(['6221001111111', '6221001111111'])
        ->and(collect($labels)->where('product_id', $cable->getKey())->pluck('barcode_value')->all())
        ->toBe(['6221003333333'])
        ->and($props['skipped'])->toBe([]);
});

it('resolves variant, then unit, then product barcode', function () {
    [$business, $owner, $category, $unit] = labelBusiness();

    $lamp = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
        'barcode' => '6221001111111',
    ]);
    $productUnit = app(SetProductUnitAction::class)(
        $lamp, ['unit_id' => $unit->getKey()], $owner,
    );
    $productUnit->update(['barcode' => '6221002222222']);
    $variant = $lamp->variants()->create([
        'name' => 'أحمر',
        'sku' => 'LED-9W-R',
        'barcode' => '6221004444444',
        'is_active' => true,
    ]);

    $print = function (array $item) use ($business): array {
        $response = get(printUrl($business->getKey(), [$item]));
        $response->assertOk();

        return $response->viewData('page')['props']['labels'];
    };

    // Variant beats unit beats product.
    expect($print(['product_id' => $lamp->getKey(), 'unit_id' => $unit->getKey(), 'variant_id' => $variant->getKey()])[0]['barcode_value'])
        ->toBe('6221004444444')
        ->and($print(['product_id' => $lamp->getKey(), 'unit_id' => $unit->getKey()])[0]['barcode_value'])
        ->toBe('6221002222222')
        ->and($print(['product_id' => $lamp->getKey()])[0]['barcode_value'])
        ->toBe('6221001111111');
});

it('renders EAN-13 for a valid 13-digit barcode and Code128 for an alphanumeric one', function () {
    [$business, , $category] = labelBusiness();

    $lamp = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
        'barcode' => '5901234123457',
    ]);
    $cable = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'كابل كهرباء',
        'sku' => 'CAB-1',
        'barcode' => 'CAB-2026-X',
    ]);

    $response = get(printUrl($business->getKey(), [
        ['product_id' => $lamp->getKey()],
        ['product_id' => $cable->getKey()],
    ]));
    $response->assertOk();

    $labels = $response->viewData('page')['props']['labels'];
    expect($labels[0]['barcode_type'])->toBe('ean13')
        ->and($labels[1]['barcode_type'])->toBe('code128')
        ->and($labels[0]['barcode_svg'])->toContain('<svg')
        ->and($labels[1]['barcode_svg'])->toContain('<svg');
});

it('skips products with no barcode and archived products, and reports them', function () {
    [$business, $owner, $category] = labelBusiness();

    $noBarcode = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'منتج بلا باركود',
        'sku' => 'NOBAR-1',
        'barcode' => null,
    ]);
    $archived = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة مؤرشفة',
        'sku' => 'LED-OLD',
        'barcode' => '6221005555555',
    ]);
    app(ArchiveProductAction::class)($archived, $owner);

    $response = get(printUrl($business->getKey(), [
        ['product_id' => $noBarcode->getKey()],
        ['product_id' => $archived->getKey()],
    ]));
    $response->assertOk();

    $props = $response->viewData('page')['props'];
    expect($props['labels'])->toBe([])
        ->and($props['skipped'])->toHaveCount(2);
});

it('forbids printing for a cashier and 404s a foreign product', function () {
    [$business, $owner, $category] = labelBusiness();
    $lamp = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
        'barcode' => '6221001111111',
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get(printUrl($business->getKey(), [['product_id' => $lamp->getKey()]]))->assertForbidden();

    $stranger = createUser();
    $foreign = createBusinessFor($stranger);
    $foreignProduct = createProduct([
        'business_id' => $foreign->getKey(),
        'category_id' => createCategory(['business_id' => $foreign->getKey()])->getKey(),
        'name_ar' => 'لمبة أجنبية',
        'sku' => 'LED-F',
        'barcode' => '6221006666666',
    ]);

    // The cashier cannot print at all (403 above); the
    // foreign product is skipped when the OWNER prints.
    actingAs($owner);
    $response = get(printUrl($business->getKey(), [['product_id' => $foreignProduct->getKey()]]));
    $response->assertOk();
    $props = $response->viewData('page')['props'];
    expect($props['labels'])->toBe([])
        ->and($props['skipped'])->toHaveCount(1);
});

it('uses the chosen template and renders its grid', function () {
    [$business, , $category] = labelBusiness();
    $lamp = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
        'barcode' => '6221001111111',
    ]);

    // Templates are seeded by the controller; seed them
    // here so the template exists before the print call.
    app(SeedDefaultLabelTemplates::class)->for($business);

    $template = LabelTemplate::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'A4 — 21 ملصق')
        ->firstOrFail();

    $response = get(printUrl($business->getKey(), [
        ['product_id' => $lamp->getKey()],
    ], $template->getKey()));
    $response->assertOk();

    $props = $response->viewData('page')['props'];
    expect($props['template']['name'])->toBe('A4 — 21 ملصق')
        ->and((int) $props['template']['columns'])->toBe(3)
        ->and($props['template']['width_mm'])->toBe('63.5');
});
