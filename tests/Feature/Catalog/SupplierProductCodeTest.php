<?php

declare(strict_types=1);

use App\Modules\Catalog\Models\SupplierProductCode;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\delete;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('sets a supplier code and makes it searchable', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'CAB-1',
    ]);

    post("/businesses/{$business->getKey()}/products/{$product->getKey()}/supplier-codes", [
        'supplier_id' => $supplier->getKey(),
        'supplier_code' => 'SUP-777',
        'supplier_name' => 'كابل سويدي 16مم',
    ])->assertRedirect("/businesses/{$business->getKey()}/products/{$product->getKey()}");

    $row = SupplierProductCode::query()
        ->where('product_id', $product->getKey())
        ->firstOrFail();

    expect($row->supplier_code)->toBe('SUP-777')
        ->and($row->supplier_id)->toBe($supplier->getKey())
        ->and($row->supplier_name)->toBe('كابل سويدي 16مم')
        ->and($product->fresh()->search_text)->toContain('sup 777')
        ->and($product->fresh()->search_text)->toContain('سويدي');
});

it('refuses the same supplier code for another product', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $category = createCategory(['business_id' => $business->getKey()]);
    $first = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'CAB-1',
    ]);
    $second = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'CAB-2',
    ]);

    post("/businesses/{$business->getKey()}/products/{$first->getKey()}/supplier-codes", [
        'supplier_id' => $supplier->getKey(),
        'supplier_code' => 'SUP-777',
    ])->assertRedirect();

    post("/businesses/{$business->getKey()}/products/{$second->getKey()}/supplier-codes", [
        'supplier_id' => $supplier->getKey(),
        'supplier_code' => 'SUP-777',
    ])->assertSessionHasErrors('supplier_code');
});

it('removes a supplier code and rebuilds search text', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'CAB-1',
    ]);
    $row = createSupplierProductCode([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'supplier_code' => 'SUP-777',
    ]);
    app(ProductSearchTextService::class)->rebuild($product->fresh());

    expect($product->fresh()->search_text)->toContain('sup 777');

    delete("/businesses/{$business->getKey()}/products/{$product->getKey()}/supplier-codes/{$row->getKey()}")
        ->assertRedirect("/businesses/{$business->getKey()}/products/{$product->getKey()}");

    expect($row->fresh())->toBeNull()
        ->and($product->fresh()->search_text)->not->toContain('sup 777');
});

it('allows the same code for a different supplier', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $otherSupplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $category = createCategory(['business_id' => $business->getKey()]);
    $first = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'CAB-1',
    ]);
    $second = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'CAB-2',
    ]);

    post("/businesses/{$business->getKey()}/products/{$first->getKey()}/supplier-codes", [
        'supplier_id' => $supplier->getKey(),
        'supplier_code' => 'SUP-777',
    ])->assertRedirect();

    post("/businesses/{$business->getKey()}/products/{$second->getKey()}/supplier-codes", [
        'supplier_id' => $otherSupplier->getKey(),
        'supplier_code' => 'SUP-777',
    ])->assertRedirect();
});

it('updates the name of an existing code on the same product', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'CAB-1',
    ]);

    post("/businesses/{$business->getKey()}/products/{$product->getKey()}/supplier-codes", [
        'supplier_id' => $supplier->getKey(),
        'supplier_code' => 'SUP-777',
    ])->assertRedirect();

    post("/businesses/{$business->getKey()}/products/{$product->getKey()}/supplier-codes", [
        'supplier_id' => $supplier->getKey(),
        'supplier_code' => 'SUP-777',
        'supplier_name' => 'كابل سويدي 16مم',
    ])->assertRedirect();

    expect(SupplierProductCode::query()->where('product_id', $product->getKey())->count())->toBe(1)
        ->and(SupplierProductCode::query()->where('product_id', $product->getKey())->firstOrFail()->supplier_name)
        ->toBe('كابل سويدي 16مم');
});

it('404s a foreign product code id', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $other = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'CAB-1',
    ]);
    $foreign = createSupplierProductCode(['business_id' => $other->getKey()]);

    delete("/businesses/{$business->getKey()}/products/{$product->getKey()}/supplier-codes/{$foreign->getKey()}")
        ->assertNotFound();
});
