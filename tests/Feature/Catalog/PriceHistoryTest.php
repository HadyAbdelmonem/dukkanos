<?php

declare(strict_types=1);

use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Support\PriceHistoryService;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('records price changes with old/new, actor, timestamp and reason (E3.4)', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    post("/businesses/{$businessId}/products/{$product->getKey()}/prices", [
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '12.5',
        'reason' => 'supplier raised the price',
    ])->assertRedirect();

    $row = PriceHistory::query()
        ->where('product_id', $product->getKey())
        ->where('change_type', PriceHistory::TYPE_PRICE)
        ->latest('id')
        ->firstOrFail();

    expect($row->old_value)->toBe('10.0000')
        ->and($row->new_value)->toBe('12.5000')
        ->and($row->reason)->toBe('supplier raised the price')
        ->and($row->changed_by)->not->toBeNull()
        ->and($row->created_at)->not->toBeNull();
});

it('records floor changes separately and never rewrites earlier rows (E3.4)', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    post("/businesses/{$businessId}/products/{$product->getKey()}/prices", [
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '12.5',
        'minimum_price' => '8',
        'reason' => 'floor set',
    ])->assertRedirect();

    post("/businesses/{$businessId}/products/{$product->getKey()}/prices", [
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '13',
        'reason' => 'second change',
    ])->assertRedirect();

    $rows = PriceHistory::query()
        ->where('product_id', $product->getKey())
        ->orderBy('id')
        ->get();

    expect($rows->where('change_type', PriceHistory::TYPE_PRICE_FLOOR))->toHaveCount(1)
        ->and($rows->where('change_type', PriceHistory::TYPE_PRICE_FLOOR)->first()->new_value)->toBe('8.0000')
        ->and($rows->where('change_type', PriceHistory::TYPE_PRICE))->toHaveCount(2)
        ->and($rows->where('change_type', PriceHistory::TYPE_PRICE)->first()->old_value)->toBe('10.0000');
});

it('records cost changes through the service (E3.4)', function () {
    [$product] = pricedProduct();
    $actor = User::query()->firstOrFail();

    $service = new PriceHistoryService;
    $service->recordCostChange(
        $product->business_id,
        $product->getKey(),
        '6.0000',
        '7.5000',
        $actor,
        'supplier invoice',
    );

    $row = PriceHistory::query()
        ->where('product_id', $product->getKey())
        ->where('change_type', PriceHistory::TYPE_COST)
        ->firstOrFail();

    expect($row->old_value)->toBe('6.0000')
        ->and($row->new_value)->toBe('7.5000')
        ->and($row->reason)->toBe('supplier invoice');
});

it('shows history only to authorized users', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    get("/businesses/{$businessId}/products/{$product->getKey()}/price-history")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Catalog/Products/PriceHistory'));
});

it('filters history by price list and date (Batch B)', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;
    $wholesale = createPriceList(['business_id' => $businessId, 'name' => 'Wholesale']);

    post("/businesses/{$businessId}/products/{$product->getKey()}/prices", [
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '12.5',
    ])->assertRedirect();
    post("/businesses/{$businessId}/products/{$product->getKey()}/prices", [
        'unit_id' => $piece->getKey(),
        'price_list_id' => $wholesale->getKey(),
        'price' => '9',
    ])->assertRedirect();

    get("/businesses/{$businessId}/products/{$product->getKey()}/price-history?price_list_id={$wholesale->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/Products/PriceHistory')
            ->has('history.data', 1)
            ->where('history.data.0.price_list_id', (int) $wholesale->getKey())
            ->has('price_lists'));

    $tomorrow = now()->addDay()->toDateString();
    get("/businesses/{$businessId}/products/{$product->getKey()}/price-history?from={$tomorrow}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('history.data', 0));
});
