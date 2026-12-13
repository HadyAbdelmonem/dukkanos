<?php

declare(strict_types=1);

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\patch;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

it('restores archived categories, brands and price lists through their actual forms', function (int $attempt) {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = Category::factory()->create(['business_id' => $business->id, 'status' => 'archived']);
    $brand = Brand::factory()->create(['business_id' => $business->id, 'is_active' => false]);
    $list = PriceList::factory()->create(['business_id' => $business->id, 'status' => 'archived']);
    patch("/businesses/{$business->id}/categories/{$category->id}", ['status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    patch("/businesses/{$business->id}/brands/{$brand->id}", ['is_active' => true])->assertRedirect()->assertSessionHasNoErrors();
    put("/businesses/{$business->id}/price-lists/{$list->id}", ['status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    expect($category->refresh()->status)->toBe('active')
        ->and($brand->refresh()->is_active)->toBeTrue()
        ->and($list->refresh()->status)->toBe('active');
})->with([1, 2, 3, 4, 5]);
