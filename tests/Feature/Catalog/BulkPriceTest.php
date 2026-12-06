<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Support\BulkPriceUpdateService;
use App\Modules\Catalog\Support\PriceHistoryService;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('preview equals applied and a cancelled preview changes nothing (E3.5)', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    $service = new BulkPriceUpdateService(new PriceHistoryService);
    $business = Business::findOrFail($businessId);

    $preview = $service->preview($business, [], 'percentage', '10', '0.5');

    // Preview only: nothing may change.
    expect(ProductPrice::query()->where('unit_id', $piece->getKey())->firstOrFail()->price)
        ->toBe('10.0000')
        ->and($preview)->toHaveCount(2)
        ->and($preview[0]['new_price'])->toBe('11.0000')
        ->and($preview[1]['new_price'])->toBe('220.0000');

    // Apply the same input — the applied values must equal the preview.
    post("/businesses/{$businessId}/bulk-prices/apply", [
        'mode' => 'percentage',
        'amount' => '10',
        'rounding_step' => '0.5',
        'reason' => 'seasonal increase',
    ])->assertRedirect("/businesses/{$businessId}/bulk-prices");

    expect(ProductPrice::query()->where('unit_id', $piece->getKey())->firstOrFail()->price)
        ->toBe('11.0000')
        ->and(ProductPrice::query()->where('unit_id', $carton->getKey())->firstOrFail()->price)
        ->toBe('220.0000');
});

it('rounds to the configured step and clamps to the floor', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    // Carton floor 230: +7% would give 214, clamped up to 230.
    // Piece: 10 x 1.07 = 10.70 -> nearest 0.5 = 10.50.
    ProductPrice::query()->where('unit_id', $carton->getKey())
        ->update(['minimum_price' => '230.0000']);

    post("/businesses/{$businessId}/bulk-prices/apply", [
        'mode' => 'percentage',
        'amount' => '7',
        'rounding_step' => '0.5',
    ])->assertRedirect("/businesses/{$businessId}/bulk-prices");

    expect(ProductPrice::query()->where('unit_id', $piece->getKey())->firstOrFail()->price)
        ->toBe('10.5000')
        ->and(ProductPrice::query()->where('unit_id', $carton->getKey())->firstOrFail()->price)
        ->toBe('230.0000');
});

it('filters by category', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    $category = Category::factory()->create([
        'business_id' => $businessId,
        'name_ar' => 'تشطيب',
    ]);
    $same = createProduct([
        'business_id' => $businessId,
        'category_id' => $category->getKey(),
        'sku' => 'OTHER-1',
    ]);
    assignUnit($same, $piece, 'selling', '1');
    createProductPrice([
        'business_id' => $businessId,
        'product_id' => $same->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '20.0000',
    ]);

    post("/businesses/{$businessId}/bulk-prices/apply", [
        'category_id' => $category->getKey(),
        'mode' => 'fixed',
        'amount' => '5',
        'rounding_step' => '0.01',
    ])->assertRedirect("/businesses/{$businessId}/bulk-prices");

    expect(ProductPrice::query()->where('unit_id', $piece->getKey())->where('product_id', $product->getKey())->firstOrFail()->price)
        ->toBe('10.0000')
        ->and(ProductPrice::query()->where('product_id', $same->getKey())->firstOrFail()->price)
        ->toBe('25.0000');
});

it('rolls back everything when a failure happens mid-application (E3.6)', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    $business = Business::findOrFail($businessId);
    $service = new BulkPriceUpdateService(new PriceHistoryService);
    $actor = createUser();

    // A temporary model listener that throws on the SECOND price
    // update inside the transaction — no production test-hooks.
    $count = 0;
    ProductPrice::updated(function () use (&$count): void {
        $count++;
        if ($count === 2) {
            throw new RuntimeException('forced mid-application failure');
        }
    });

    try {
        $service->apply($business, [], 'percentage', '10', '0.5', $actor);
        expect(false)->toBeTrue('Expected a RuntimeException from the forced failure.');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('forced mid-application failure');
    } finally {
        ProductPrice::flushEventListeners();
    }

    expect(ProductPrice::query()->where('unit_id', $piece->getKey())->firstOrFail()->price)
        ->toBe('10.0000')
        ->and(ProductPrice::query()->where('unit_id', $carton->getKey())->firstOrFail()->price)
        ->toBe('200.0000')
        ->and(PriceHistory::query()->where('business_id', $businessId)->exists())->toBeFalse();
});

it('undo restores old values as a new audited reversal (E3.6)', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    post("/businesses/{$businessId}/bulk-prices/apply", [
        'mode' => 'percentage',
        'amount' => '10',
        'rounding_step' => '0.5',
    ])->assertRedirect("/businesses/{$businessId}/bulk-prices");

    $batchId = PriceHistory::query()
        ->where('business_id', $businessId)
        ->whereNotNull('batch_id')
        ->value('batch_id');

    post("/businesses/{$businessId}/bulk-prices/{$batchId}/undo")
        ->assertRedirect("/businesses/{$businessId}/bulk-prices");

    expect(ProductPrice::query()->where('unit_id', $piece->getKey())->firstOrFail()->price)
        ->toBe('10.0000')
        ->and(ProductPrice::query()->where('unit_id', $carton->getKey())->firstOrFail()->price)
        ->toBe('200.0000');

    // The original history is intact; the reversal is a new batch.
    $batches = PriceHistory::query()
        ->where('business_id', $businessId)
        ->distinct()
        ->pluck('batch_id');

    expect($batches)->toHaveCount(2)
        ->and(PriceHistory::query()->where('batch_id', $batchId)->count())->toBe(2)
        ->and(PriceHistory::query()->where('batch_id', $batchId)->firstOrFail()->new_value)->toBe('11.0000');
});

it('refuses a bulk update that would produce a negative price', function () {
    [$product, $piece, $carton, $retail] = pricedProduct();
    $businessId = $product->business_id;

    post("/businesses/{$businessId}/bulk-prices/apply", [
        'mode' => 'percentage',
        'amount' => '-150',
        'rounding_step' => '0.01',
    ])->assertSessionHasErrors('amount');

    expect(ProductPrice::query()->where('unit_id', $piece->getKey())->firstOrFail()->price)
        ->toBe('10.0000');
});

it('passes active suppliers to the bulk prices page for the supplier filter', function () {
    [$product] = pricedProduct();
    $businessId = $product->business_id;

    Supplier::factory()->create(['business_id' => $businessId, 'name' => 'Active Supplier']);
    Supplier::factory()->create([
        'business_id' => $businessId,
        'name' => 'Blocked Supplier',
        'status' => Supplier::STATUS_BLOCKED,
    ]);

    get("/businesses/{$businessId}/bulk-prices")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/BulkPrices/Index')
            ->has('suppliers', 1)
            ->where('suppliers.0.name', 'Active Supplier'));
});
