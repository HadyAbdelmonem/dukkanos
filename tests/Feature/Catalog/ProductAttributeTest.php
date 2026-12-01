<?php

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAttribute;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\delete;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: Product} */
function attributeProduct(): array
{
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'P-1',
    ]);

    return [$business, $product];
}

it('sets text, number, boolean, select and date attributes', function () {
    [$business, $product] = attributeProduct();
    $url = "/businesses/{$business->getKey()}/products/{$product->getKey()}/attributes";

    post($url, ['attribute_name' => 'اللون', 'attribute_type' => 'text', 'attribute_value' => 'أحمر'])->assertRedirect();
    post($url, ['attribute_name' => 'القدرة', 'attribute_type' => 'number', 'attribute_value' => '16'])->assertRedirect();
    post($url, ['attribute_name' => 'ضد الماء', 'attribute_type' => 'boolean', 'attribute_value' => 'نعم'])->assertRedirect();
    post($url, [
        'attribute_name' => 'المقاس',
        'attribute_type' => 'select',
        'attribute_value' => 'M',
        'options' => ['S', 'M', 'L'],
    ])->assertRedirect();
    post($url, ['attribute_name' => 'تاريخ الإنتاج', 'attribute_type' => 'date', 'attribute_value' => '2026-01-15'])->assertRedirect();

    expect(ProductAttribute::count())->toBe(5);

    /** @var ProductAttribute $boolean */
    $boolean = ProductAttribute::where('attribute_name', 'ضد الماء')->firstOrFail();
    expect($boolean->attribute_value)->toBe('true');

    /** @var ProductAttribute $select */
    $select = ProductAttribute::where('attribute_name', 'المقاس')->firstOrFail();
    expect($select->options)->toBe(['S', 'M', 'L']);

    assertDatabaseHas('audit_logs', [
        'action' => 'attributes.created',
        'auditable_type' => ProductAttribute::class,
        'business_id' => $business->getKey(),
    ]);
});

it('rejects invalid values per type', function () {
    [$business, $product] = attributeProduct();
    $url = "/businesses/{$business->getKey()}/products/{$product->getKey()}/attributes";

    post($url, ['attribute_name' => 'القدرة', 'attribute_type' => 'number', 'attribute_value' => 'abc'])
        ->assertSessionHasErrors('attribute_value');
    post($url, ['attribute_name' => 'ضد الماء', 'attribute_type' => 'boolean', 'attribute_value' => 'maybe'])
        ->assertSessionHasErrors('attribute_value');
    post($url, ['attribute_name' => 'تاريخ', 'attribute_type' => 'date', 'attribute_value' => '2026-13-01'])
        ->assertSessionHasErrors('attribute_value');

    assertDatabaseMissing('product_attributes', ['attribute_name' => 'القدرة']);
});

it('requires options for select and forbids them for other types', function () {
    [$business, $product] = attributeProduct();
    $url = "/businesses/{$business->getKey()}/products/{$product->getKey()}/attributes";

    post($url, ['attribute_name' => 'المقاس', 'attribute_type' => 'select', 'attribute_value' => 'M'])
        ->assertSessionHasErrors('options');
    post($url, [
        'attribute_name' => 'المقاس',
        'attribute_type' => 'select',
        'attribute_value' => 'XL',
        'options' => ['S', 'M', 'L'],
    ])->assertSessionHasErrors('attribute_value');
    post($url, [
        'attribute_name' => 'اللون',
        'attribute_type' => 'text',
        'attribute_value' => 'أحمر',
        'options' => ['أحمر'],
    ])->assertSessionHasErrors('options');

    assertDatabaseMissing('product_attributes', ['attribute_name' => 'المقاس']);
});

it('replaces an attribute with the same name', function () {
    [$business, $product] = attributeProduct();
    $url = "/businesses/{$business->getKey()}/products/{$product->getKey()}/attributes";

    post($url, ['attribute_name' => 'اللون', 'attribute_type' => 'text', 'attribute_value' => 'أحمر'])->assertRedirect();
    post($url, ['attribute_name' => 'اللون', 'attribute_type' => 'text', 'attribute_value' => 'أزرق'])->assertRedirect();

    expect(ProductAttribute::where('attribute_name', 'اللون')->count())->toBe(1)
        ->and(ProductAttribute::where('attribute_name', 'اللون')->firstOrFail()->attribute_value)->toBe('أزرق');
});

it('removes an attribute', function () {
    [$business, $product] = attributeProduct();
    $attribute = ProductAttribute::factory()->create(['product_id' => $product->getKey()]);

    delete("/businesses/{$business->getKey()}/products/{$product->getKey()}/attributes/{$attribute->getKey()}")
        ->assertRedirect();

    assertDatabaseMissing('product_attributes', ['id' => $attribute->getKey()]);
});
