<?php

use App\Modules\Catalog\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('creates a top-level category and a child category', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    post("/businesses/{$business->getKey()}/categories", [
        'name_ar' => 'تأسيس كهرباء',
        'name_en' => 'Electrical Installation',
    ])->assertRedirect();

    /** @var Category $parent */
    $parent = Category::firstOrFail();

    post("/businesses/{$business->getKey()}/categories", [
        'name_ar' => 'كابلات',
        'parent_id' => $parent->getKey(),
    ])->assertRedirect();

    /** @var Category $child */
    $child = Category::where('name_ar', 'كابلات')->firstOrFail();

    expect($child->parent_id)->toBe($parent->getKey())
        ->and($child->business_id)->toBe($business->getKey());

    assertDatabaseHas('audit_logs', [
        'action' => 'categories.created',
        'auditable_type' => Category::class,
        'auditable_id' => $parent->getKey(),
        'user_id' => $user->getKey(),
        'business_id' => $business->getKey(),
    ]);
});

it('rejects a foreign parent category', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $other = createBusinessFor($user);
    $foreign = createCategory(['business_id' => $other->getKey()]);

    post("/businesses/{$business->getKey()}/categories", [
        'name_ar' => 'كابلات',
        'parent_id' => $foreign->getKey(),
    ])->assertSessionHasErrors('parent_id');

    assertDatabaseMissing('categories', ['name_ar' => 'كابلات']);
});

it('refuses to make a category its own parent or a descendant parent', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $parent = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'أب']);
    $child = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'ابن', 'parent_id' => $parent->getKey()]);
    $grandchild = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'حفيد', 'parent_id' => $child->getKey()]);

    patch("/businesses/{$business->getKey()}/categories/{$parent->getKey()}", [
        'parent_id' => $parent->getKey(),
    ])->assertSessionHasErrors('parent_id');

    patch("/businesses/{$business->getKey()}/categories/{$parent->getKey()}", [
        'parent_id' => $grandchild->getKey(),
    ])->assertSessionHasErrors('parent_id');

    expect($parent->fresh()->parent_id)->toBeNull();
});

it('refuses to archive a category with active children or products', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $parent = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'أب']);
    $child = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'ابن', 'parent_id' => $parent->getKey()]);
    $withProduct = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'له منتج']);
    createProduct(['business_id' => $business->getKey(), 'category_id' => $withProduct->getKey()]);

    post("/businesses/{$business->getKey()}/categories/{$parent->getKey()}/archive")
        ->assertSessionHasErrors('category');
    post("/businesses/{$business->getKey()}/categories/{$withProduct->getKey()}/archive")
        ->assertSessionHasErrors('category');

    expect($parent->fresh()->status)->toBe(Category::STATUS_ACTIVE)
        ->and($withProduct->fresh()->status)->toBe(Category::STATUS_ACTIVE);

    // The empty child archives fine.
    post("/businesses/{$business->getKey()}/categories/{$child->getKey()}/archive")->assertRedirect();
    expect($child->fresh()->status)->toBe(Category::STATUS_ARCHIVED);
});

it('lists only the business categories', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $other = createBusinessFor($user);
    createCategory(['business_id' => $business->getKey(), 'name_ar' => 'لي']);
    createCategory(['business_id' => $other->getKey(), 'name_ar' => 'لغيري']);

    get("/businesses/{$business->getKey()}/categories")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/Categories/Index')
            ->has('categories.data', 1)
            ->where('categories.data.0.name_ar', 'لي'));
});

it('rejects renaming to an existing sibling name without rejecting its own name', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $existing = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'اسم موجود']);
    $edited = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'اسم حالي']);
    $url = "/businesses/{$business->getKey()}/categories/{$edited->getKey()}";

    patch($url, ['name_ar' => $edited->name_ar])->assertSessionDoesntHaveErrors();
    patch($url, ['name_ar' => $existing->name_ar])->assertSessionHasErrors('name_ar');
    expect($edited->fresh()->name_ar)->toBe('اسم حالي');
});

it('refuses a move to the top level if the same name already exists there', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $parent = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'أب']);
    createCategory(['business_id' => $business->getKey(), 'name_ar' => 'اسم موجود']);
    $child = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'اسم موجود', 'parent_id' => $parent->getKey()]);

    patch("/businesses/{$business->getKey()}/categories/{$child->getKey()}", [
        'parent_id' => null,
    ])->assertSessionHasErrors('name_ar');
    expect($child->fresh()->parent_id)->toBe($parent->getKey());
});
