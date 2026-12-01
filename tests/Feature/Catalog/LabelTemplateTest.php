<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\LabelTemplate;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function labelTemplateBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    return [$business, $owner];
}

it('seeds the two default templates on first visit', function () {
    [$business] = labelTemplateBusiness();

    get("/businesses/{$business->getKey()}/catalog/labels")->assertOk();

    $templates = LabelTemplate::query()->where('business_id', $business->getKey())->get();
    expect($templates)->toHaveCount(2)
        ->and($templates->where('is_default', true))->toHaveCount(1)
        ->and($templates->pluck('name')->all())->toContain('50 × 30 مم', 'A4 — 21 ملصق');
});

it('creates, updates and deletes templates', function () {
    [$business] = labelTemplateBusiness();
    get("/businesses/{$business->getKey()}/catalog/labels")->assertOk();

    post("/businesses/{$business->getKey()}/catalog/labels", [
        'name' => 'ملصق رف',
        'width_mm' => '80.0',
        'height_mm' => '40.0',
        'columns' => 1,
        'show_name' => true,
        'show_price' => true,
        'show_sku' => false,
    ])->assertRedirect();

    $template = LabelTemplate::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'ملصق رف')
        ->firstOrFail();

    patch("/businesses/{$business->getKey()}/catalog/labels/{$template->getKey()}", [
        'name' => 'ملصق رف كبير',
        'width_mm' => '80.0',
        'height_mm' => '50.0',
        'columns' => 1,
    ])->assertRedirect();
    expect($template->fresh()->name)->toBe('ملصق رف كبير');

    delete("/businesses/{$business->getKey()}/catalog/labels/{$template->getKey()}")->assertRedirect();
    expect(LabelTemplate::query()->find($template->getKey()))->toBeNull();
});

it('refuses to delete the default template and the last template', function () {
    [$business] = labelTemplateBusiness();
    get("/businesses/{$business->getKey()}/catalog/labels")->assertOk();

    $default = LabelTemplate::query()
        ->where('business_id', $business->getKey())
        ->where('is_default', true)
        ->firstOrFail();
    $other = LabelTemplate::query()
        ->where('business_id', $business->getKey())
        ->where('is_default', false)
        ->firstOrFail();

    delete("/businesses/{$business->getKey()}/catalog/labels/{$default->getKey()}")
        ->assertSessionHasErrors('template');

    delete("/businesses/{$business->getKey()}/catalog/labels/{$other->getKey()}")->assertRedirect();
    expect(LabelTemplate::query()->where('business_id', $business->getKey())->count())->toBe(1);

    // One template left (the default): deleting it is
    // refused by the default rule, not by the count rule.
    delete("/businesses/{$business->getKey()}/catalog/labels/{$default->getKey()}")
        ->assertSessionHasErrors('template');
});

it('moves the default when a new template is created as default', function () {
    [$business] = labelTemplateBusiness();
    get("/businesses/{$business->getKey()}/catalog/labels")->assertOk();

    post("/businesses/{$business->getKey()}/catalog/labels", [
        'name' => 'الجديد الافتراضي',
        'width_mm' => '60.0',
        'height_mm' => '40.0',
        'columns' => 2,
        'is_default' => true,
    ])->assertRedirect();

    $defaults = LabelTemplate::query()
        ->where('business_id', $business->getKey())
        ->where('is_default', true)
        ->get();
    expect($defaults)->toHaveCount(1)
        ->and($defaults->first()->name)->toBe('الجديد الافتراضي');
});

it('forbids template management for a cashier', function () {
    [$business] = labelTemplateBusiness();
    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/catalog/labels")->assertForbidden();
});
