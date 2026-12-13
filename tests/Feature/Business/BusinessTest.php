<?php

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('creates a business with defaults and a settings row', function () {
    // Phase 17 (F17.9): business creation is platform-owner only.
    $user = actingAsPlatformOwner();

    $response = post('/businesses', [
        'name' => 'محل النور للأدوات الكهربائية',
        'activity_preset' => 'electrical',
    ]);

    $response->assertRedirect();

    /** @var Business $business */
    $business = Business::firstOrFail();

    expect($business->name)->toBe('محل النور للأدوات الكهربائية')
        ->and($business->activity_preset)->toBe('electrical')
        ->and($business->base_currency)->toBe('EGP')
        ->and($business->timezone)->toBe('Africa/Cairo')
        ->and($business->status)->toBe(Business::STATUS_ACTIVE)
        ->and($business->members()->where('user_id', $user->getKey())->where('status', 'active')->exists())->toBeTrue()
        ->and(app(PermissionService::class)->isOwnerOf($user, $business))->toBeTrue();

    /** @var BusinessSettings $settings */
    $settings = $business->settings()->firstOrFail();

    expect($settings->currency)->toBe('EGP')
        ->and($settings->timezone)->toBe('Africa/Cairo')
        ->and($settings->fiscal_year_start)->toBe('01-01')
        ->and($settings->negative_stock_allowed)->toBeFalse()
        ->and($settings->return_policy)->toBe('linked_only')
        ->and($settings->shortage_policy)->toBe('business_loss')
        ->and($settings->rounding_mode)->toBe('half_up')
        ->and($settings->approval_threshold_amount)->toBeNull();

    assertDatabaseHas('audit_logs', [
        'action' => 'business.created',
        'auditable_type' => Business::class,
        'auditable_id' => $business->getKey(),
        'user_id' => $user->getKey(),
        'business_id' => $business->getKey(),
    ]);
});

it('rejects invalid business input', function () {
    actingAsPlatformOwner();

    post('/businesses', ['name' => '', 'activity_preset' => 'electrical'])
        ->assertSessionHasErrors('name');

    post('/businesses', ['name' => 'Test', 'activity_preset' => 'spaceship'])
        ->assertSessionHasErrors('activity_preset');

    assertDatabaseMissing('businesses', ['name' => 'Test']);
});

it('lists only the acting user’s businesses', function () {
    $user = actingAsOwner();
    $other = createUser();

    createBusinessFor($user, ['name' => 'Mine']);
    createBusinessFor($other, ['name' => 'Theirs']);

    get('/businesses')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Index')
            ->has('businesses', 1)
            ->where('businesses.0.name', 'Mine'));
});

it('shows a business with its branches', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    createBranch(['business_id' => $business->getKey(), 'name_ar' => 'الفرع الرئيسي']);

    get("/businesses/{$business->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Show')
            ->where('business.name', $business->name)
            ->has('branches', 1)
            ->where('branches.0.name_ar', 'الفرع الرئيسي'));
});

it('updates a business and audits before/after', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user, ['name' => 'Old Name']);

    patch("/businesses/{$business->getKey()}", [
        'name' => 'New Name',
        'activity_preset' => 'grocery',
    ])->assertRedirect();

    $business->refresh();

    expect($business->name)->toBe('New Name')
        ->and($business->activity_preset)->toBe('grocery');

    assertDatabaseHas('audit_logs', [
        'action' => 'business.updated',
        'auditable_type' => Business::class,
        'auditable_id' => $business->getKey(),
        'user_id' => $user->getKey(),
    ]);
});

it('archives a business and its branches', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch = createBranch(['business_id' => $business->getKey()]);

    post("/businesses/{$business->getKey()}/archive")->assertRedirect('/businesses');

    $business->refresh();
    $branch->refresh();

    expect($business->status)->toBe(Business::STATUS_ARCHIVED)
        ->and($branch->status)->toBe(Business::STATUS_ARCHIVED);

    assertDatabaseHas('audit_logs', [
        'action' => 'business.archived',
        'auditable_type' => Business::class,
        'auditable_id' => $business->getKey(),
        'user_id' => $user->getKey(),
    ]);
});

it('unarchives a business and its branches (archive round trip)', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch = createBranch(['business_id' => $business->getKey()]);

    post("/businesses/{$business->getKey()}/archive")->assertRedirect('/businesses');
    expect($business->fresh()->status)->toBe(Business::STATUS_ARCHIVED)
        ->and($branch->fresh()->status)->toBe(Business::STATUS_ARCHIVED);

    // The owner of an ARCHIVED business must still reach the
    // unarchive route (tenant resolution is by membership, not
    // by business status) — otherwise there is no way back in.
    post("/businesses/{$business->getKey()}/unarchive")
        ->assertRedirect("/businesses/{$business->getKey()}");

    expect($business->fresh()->status)->toBe(Business::STATUS_ACTIVE)
        ->and($branch->fresh()->status)->toBe(Business::STATUS_ACTIVE);

    // Usable again: the business page loads for the owner.
    get("/businesses/{$business->getKey()}")->assertOk();

    assertDatabaseHas('audit_logs', [
        'action' => 'business.unarchived',
        'auditable_type' => Business::class,
        'auditable_id' => $business->getKey(),
        'user_id' => $user->getKey(),
    ]);
});

it('requires login for business pages', function () {
    get('/businesses')->assertRedirect('/login');
    get('/businesses/create')->assertRedirect('/login');
});
