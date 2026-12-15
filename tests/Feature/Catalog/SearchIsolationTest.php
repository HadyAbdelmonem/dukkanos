<?php

declare(strict_types=1);

use App\Modules\Catalog\Support\CatalogSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

it('never reveals another tenant catalogue through search (E3.8, E2.6)', function () {
    $ownerA = actingAsOwner();
    $businessA = createBusinessFor($ownerA);
    // Explicit names everywhere: the factory defaults are
    // faker words, and a random word containing the letter
    // 'b' would make the 'LED-B' query below match A's own
    // product through the substring token match (E3.7) —
    // the test failed in the full suite when the faker
    // sequence shifted (F3.7).
    $categoryA = createCategory([
        'business_id' => $businessA->getKey(),
        'name_ar' => 'تصنيف أ',
        'name_en' => 'Category A',
    ]);
    $productA = createProduct([
        'business_id' => $businessA->getKey(),
        'category_id' => $categoryA->getKey(),
        'name_ar' => 'لمبة LED موفرة',
        'name_en' => 'Lamp A',
        'sku' => 'LED-A',
        'barcode' => '6221007777777',
    ]);

    $ownerB = createUser();
    $businessB = createBusinessFor($ownerB);
    $categoryB = createCategory([
        'business_id' => $businessB->getKey(),
        'name_ar' => 'تصنيف ب',
        'name_en' => 'Category B',
    ]);
    $productB = createProduct([
        'business_id' => $businessB->getKey(),
        'category_id' => $categoryB->getKey(),
        'name_ar' => 'لمبة سرية خاصة',
        'name_en' => 'Lamp B',
        'sku' => 'LED-B',
        'barcode' => '6221008888888',
    ]);

    $service = new CatalogSearchService;

    // A name query in A must not return B's product.
    $ids = collect($service->search($businessA, 'لمبة', 50)->items())
        ->map(fn ($p) => $p->getKey())
        ->all();
    expect($ids)->toBe([$productA->getKey()]);

    // B's exact barcode searched from A must return nothing.
    expect($service->search($businessA, '6221008888888', 50)->items())->toBe([]);

    // B's exact SKU searched from A must return nothing.
    expect($service->search($businessA, 'LED-B', 50)->items())->toBe([]);

    // The HTTP response for A must not contain B's product name
    // anywhere (E2.6's snippet clause).
    get("/businesses/{$businessA->getKey()}/search?q=لمبة")
        ->assertOk()
        ->assertDontSee('لمبة سرية خاصة');
});

it('keeps pagination stable across pages', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey()]);

    for ($i = 1; $i <= 20; $i++) {
        createProduct([
            'business_id' => $business->getKey(),
            'category_id' => $category->getKey(),
            'name_ar' => 'كابل اختبار '.$i,
            'sku' => 'TST-'.$i,
        ]);
    }

    $service = new CatalogSearchService;

    $page1 = $service->search($business, 'كابل', 15);
    Paginator::currentPageResolver(fn () => 2);
    $page2 = $service->search($business, 'كابل', 15);
    Paginator::currentPageResolver(fn () => 1);

    $ids1 = collect($page1->items())->map(fn ($p) => $p->getKey())->all();
    $ids2 = collect($page2->items())->map(fn ($p) => $p->getKey())->all();

    expect($page1->total())->toBe(20)
        ->and($ids1)->toHaveCount(15)
        ->and($ids2)->toHaveCount(5)
        ->and(collect($ids1)->intersect($ids2))->toBeEmpty();
});
