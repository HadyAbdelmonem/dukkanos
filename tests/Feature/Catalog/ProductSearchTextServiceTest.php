<?php

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAlias;
use App\Modules\Catalog\Models\ProductAttribute;
use App\Modules\Catalog\Support\ProductSearchTextService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('builds normalised search text from names, sku, barcode, brand, category ancestry, attributes and aliases', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $parent = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'تأسيس كهرباء']);
    $child = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'كابلات', 'parent_id' => $parent->getKey()]);
    $brand = createBrand(['business_id' => $business->getKey(), 'name' => 'Schneider']);

    $product = Product::factory()->create([
        'business_id' => $business->getKey(),
        'category_id' => $child->getKey(),
        'brand_id' => $brand->getKey(),
        'name_ar' => 'كابل كهرباء ١٦ مم',
        'name_en' => 'Electric Cable',
        'sku' => 'CAB-16',
        'barcode' => '6221001234567',
    ]);
    ProductAttribute::factory()->create([
        'product_id' => $product->getKey(),
        'attribute_name' => 'اللون',
        'attribute_type' => 'text',
        'attribute_value' => 'أحمر',
    ]);
    ProductAlias::factory()->create(['product_id' => $product->getKey(), 'alias' => 'سلك']);

    $text = ProductSearchTextService::build($product);

    // Arabic-Indic digits normalised to Western; alef forms unified.
    expect($text)->toContain('كابل')
        ->and($text)->toContain('كهرباء')
        ->and($text)->toContain('16')
        ->and($text)->toContain('مم')
        ->and($text)->toContain('electric')
        ->and($text)->toContain('cable')
        ->and($text)->toContain('cab')
        ->and($text)->toContain('6221001234567')
        ->and($text)->toContain('schneider')
        ->and($text)->toContain('تاسيس')
        ->and($text)->toContain('احمر')
        ->and($text)->toContain('سلك');
});

it('rebuild persists the search text', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = Product::factory()->create([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'مفتاح إضاءة',
        'sku' => 'SW-1',
    ]);

    app(ProductSearchTextService::class)->rebuild($product);

    expect($product->fresh()->search_text)->toContain('مفتاح')
        ->and($product->fresh()->search_text)->toContain('اضاءه');
});
