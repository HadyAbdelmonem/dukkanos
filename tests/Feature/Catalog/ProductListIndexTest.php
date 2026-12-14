<?php

declare(strict_types=1);

use App\Modules\Catalog\Models\SupplierProductCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/**
 * The product list orders by id inside one shop. Without an index
 * that carries id, SQLite sorts the whole catalogue on every page —
 * 1.9 s for the last page of a 300,000-product shop. (business_id, id)
 * turns that into an index scan (20 ms, measured).
 */
it('carries the business and id index on products', function (): void {
    $names = collect(Schema::getIndexes('products'))
        ->pluck('name')
        ->all();

    expect($names)->toContain('products_business_id_id_index');
});

it('answers the list ordering from the index', function (): void {

    $plan = collect(DB::select('EXPLAIN QUERY PLAN select * from products where business_id = 1 order by id limit 15 offset 100'))
        ->pluck('detail')
        ->implode(' | ');

    expect($plan)->toContain('products_business_id_id_index')
        ->and($plan)->not->toContain('TEMP B-TREE');
})->skip(
    fn (): bool => DB::connection()->getDriverName() !== 'sqlite',
    'EXPLAIN QUERY PLAN is SQLite syntax; the index itself is asserted above.'
);

/**
 * The buyer types the number in front of them: the barcode on the box,
 * the SKU, or the code the supplier prints on the invoice. All three
 * have to find the product, and an exact barcode has to come first
 * instead of wherever the Arabic name happens to sort.
 */
it('finds a product by barcode, SKU and supplier code, exact match first', function (): void {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    // A product whose name sorts first, so only the exact-match rule
    // can put the right row on top.
    createProduct([
        'business_id' => $business->getKey(),
        'name_ar' => 'أأأ صنف مشابه',
        'name_en' => 'Similar',
        'sku' => 'AAA-1',
        'barcode' => '1111111111111',
    ]);

    $target = createProduct([
        'business_id' => $business->getKey(),
        'name_ar' => 'صنف ييي',
        'name_en' => 'Target',
        'sku' => 'TGT-SKU-9',
        'barcode' => '6291041500777',
    ]);

    SupplierProductCode::factory()->create([
        'business_id' => $business->getKey(),
        'product_id' => $target->getKey(),
        'supplier_code' => 'SUP-CODE-9',
    ]);

    // By barcode: one row, and it is the target even though its name sorts last.
    get("/businesses/{$business->getKey()}/products?search=6291041500777")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.id', $target->getKey()));

    // By SKU and by the supplier's code for the item.
    foreach (['TGT-SKU-9', 'SUP-CODE-9'] as $term) {
        get("/businesses/{$business->getKey()}/products?search=".urlencode($term))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('products.data.0.id', $target->getKey()));
    }

    // Another shop's supplier code never matches.
    $other = createProduct(['name_ar' => 'صنف محل تاني', 'sku' => 'OTH-1']);
    SupplierProductCode::factory()->create([
        'business_id' => $other->business_id,
        'product_id' => $other->getKey(),
        'supplier_code' => 'SUP-CODE-OTHER',
    ]);

    get("/businesses/{$business->getKey()}/products?search=SUP-CODE-OTHER")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('products.data', 0));
});
