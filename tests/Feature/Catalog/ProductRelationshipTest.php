<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\ArchiveProductAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductRelationship;
use App\Modules\Catalog\Support\RelatedProductsService;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Product, 3: Product} */
function twoProducts(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'تأسيس']);
    $first = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'سلك نحاس 2.5 مم',
        'sku' => 'WIRE-2.5',
    ]);
    $second = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'سلك نحاس 4 مم',
        'sku' => 'WIRE-4',
    ]);

    return [$business, $owner, $first, $second];
}

function relationshipsUrl(int $businessId, int $productId): string
{
    return "/businesses/{$businessId}/products/{$productId}/relationships";
}

it('creates all five relationship types', function () {
    [$business, $owner, $first, $second] = twoProducts();
    actingAs($owner);

    foreach (ProductRelationship::TYPES as $type) {
        post(relationshipsUrl($business->getKey(), $first->getKey()), [
            'related_product_id' => $second->getKey(),
            'type' => $type,
        ])->assertRedirect();
    }

    expect(ProductRelationship::query()->where('business_id', $business->getKey())->count())->toBe(5);
});

it('reads a substitute from both directions', function () {
    [$business, $owner, $first, $second] = twoProducts();
    actingAs($owner);

    post(relationshipsUrl($business->getKey(), $first->getKey()), [
        'related_product_id' => $second->getKey(),
        'type' => 'substitute',
    ])->assertRedirect();

    $service = app(RelatedProductsService::class);
    $fromFirst = $service->forProduct($first);
    $fromSecond = $service->forProduct($second);
    $secondRelation = $fromSecond->firstOrFail();

    expect($fromFirst)->toHaveCount(1)
        ->and($fromSecond)->toHaveCount(1)
        ->and($service->otherSide($secondRelation, $second)->getKey())->toBe($first->getKey());
});

it('refuses a self-relation, a foreign product, a duplicate and an archived product', function () {
    [$business, $owner, $first, $second] = twoProducts();
    actingAs($owner);

    // Self-relation.
    post(relationshipsUrl($business->getKey(), $first->getKey()), [
        'related_product_id' => $first->getKey(),
        'type' => 'substitute',
    ])->assertSessionHasErrors('related_product_id');

    // Foreign product.
    $other = createBusinessFor(createUser());
    $category = createCategory(['business_id' => $other->getKey(), 'name_ar' => 'تأسيس']);
    $foreign = createProduct([
        'business_id' => $other->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'سلك أجنبي',
        'sku' => 'WIRE-F',
    ]);
    post(relationshipsUrl($business->getKey(), $first->getKey()), [
        'related_product_id' => $foreign->getKey(),
        'type' => 'substitute',
    ])->assertStatus(404);

    // A valid relation, then the same one again.
    post(relationshipsUrl($business->getKey(), $first->getKey()), [
        'related_product_id' => $second->getKey(),
        'type' => 'substitute',
    ])->assertRedirect();
    post(relationshipsUrl($business->getKey(), $first->getKey()), [
        'related_product_id' => $second->getKey(),
        'type' => 'substitute',
    ])->assertSessionHasErrors('related_product_id');

    // The same pair with a different type is allowed.
    post(relationshipsUrl($business->getKey(), $first->getKey()), [
        'related_product_id' => $second->getKey(),
        'type' => 'upgrade',
    ])->assertRedirect();

    // Archived product.
    app(ArchiveProductAction::class)($second, $owner);
    $third = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $first->category_id,
        'name_ar' => 'سلك نحاس 6 مم',
        'sku' => 'WIRE-6',
    ]);
    post(relationshipsUrl($business->getKey(), $first->getKey()), [
        'related_product_id' => $third->getKey(),
        'type' => 'complement',
    ])->assertRedirect();
    post(relationshipsUrl($business->getKey(), $third->getKey()), [
        'related_product_id' => $second->getKey(),
        'type' => 'complement',
    ])->assertSessionHasErrors('related_product_id');
});

it('removes a relation and audits both directions of the change', function () {
    [$business, $owner, $first, $second] = twoProducts();
    actingAs($owner);

    post(relationshipsUrl($business->getKey(), $first->getKey()), [
        'related_product_id' => $second->getKey(),
        'type' => 'accessory',
    ])->assertRedirect();

    $relation = ProductRelationship::query()->firstOrFail();

    delete(relationshipsUrl($business->getKey(), $first->getKey()).'/'.$relation->getKey())
        ->assertRedirect();

    expect(ProductRelationship::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'products.relationship_added')->count())->toBe(1)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'products.relationship_removed')->count())->toBe(1);
});

it('forbids a cashier from adding a relation', function () {
    [$business, $owner, $first, $second] = twoProducts();
    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    post(relationshipsUrl($business->getKey(), $first->getKey()), [
        'related_product_id' => $second->getKey(),
        'type' => 'substitute',
    ])->assertForbidden();
});

it('shows the relations on the product page', function () {
    [$business, $owner, $first, $second] = twoProducts();
    actingAs($owner);

    post(relationshipsUrl($business->getKey(), $first->getKey()), [
        'related_product_id' => $second->getKey(),
        'type' => 'compatible',
    ])->assertRedirect();

    get("/businesses/{$business->getKey()}/products/{$first->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('relationships', 1)
            ->where('relationships.0.type', 'compatible')
            ->where('relationships.0.related_product_name', 'سلك نحاس 4 مم'));
});
