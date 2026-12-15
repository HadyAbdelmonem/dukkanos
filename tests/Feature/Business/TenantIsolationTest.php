<?php

use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Tenant isolation (E2.3)
|--------------------------------------------------------------------------
|
| User B must see NOTHING of user A's business: every route that takes
| A's ids 404s, and the 404 is identical to the one for an id that
| does not exist at all (no existence leak, no 403-with-existence).
|
*/

it('denies user B every route into user A’s business', function () {
    $userA = createUser();
    $userB = actingAsUser();

    $businessA = createBusinessFor($userA);
    $branchA = createBranch(['business_id' => $businessA->getKey()]);

    $b = $businessA->getKey();
    $br = $branchA->getKey();

    // Reads.
    get("/businesses/{$b}")->assertNotFound();
    get("/businesses/{$b}/edit")->assertNotFound();
    get("/businesses/{$b}/settings/edit")->assertNotFound();
    get("/businesses/{$b}/branches/{$br}")->assertNotFound();
    get("/businesses/{$b}/branches/{$br}/edit")->assertNotFound();

    // Writes.
    patch("/businesses/{$b}", ['name' => 'Hijack'])->assertNotFound();
    patch("/businesses/{$b}/settings", ['currency' => 'USD'])->assertNotFound();
    post("/businesses/{$b}/archive")->assertNotFound();
    post("/businesses/{$b}/branches", ['name_ar' => 'x', 'name_en' => 'x'])->assertNotFound();
    patch("/businesses/{$b}/branches/{$br}", ['name_ar' => 'x'])->assertNotFound();
    post("/businesses/{$b}/branches/{$br}/archive")->assertNotFound();
    post("/businesses/{$b}/branches/{$br}/settings", [
        'setting_key' => 'timezone',
        'setting_value' => 'Europe/London',
    ])->assertNotFound();

    // Nothing was written through the blocked routes.
    expect($businessA->fresh()->name)->not->toBe('Hijack')
        ->and($businessA->fresh()->status)->toBe('active')
        ->and($branchA->fresh()->status)->toBe('active');
});

it('returns the same 404 for a foreign id and a nonexistent id', function () {
    $userA = createUser();
    actingAsUser();

    $businessA = createBusinessFor($userA);

    $foreign = get("/businesses/{$businessA->getKey()}");
    $missing = get('/businesses/999999');

    expect($foreign->status())->toBe(404)
        ->and($missing->status())->toBe(404);
});

/*
|--------------------------------------------------------------------------
| F2.4 — a MEMBER without the permission gets 403, not 404. They are
| a member, so the business's existence is not a secret from them;
| the policy is what stops them.
|--------------------------------------------------------------------------
*/

it('gives a member without the permission a 403, not a 404', function () {
    $owner = createUser();
    $business = createBusinessFor($owner);

    $cashier = actingAsUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    // A cashier can view the business (business.view) but cannot
    // update its settings (business.settings.update).
    get("/businesses/{$business->getKey()}")->assertOk();
    patch("/businesses/{$business->getKey()}/settings", [
        'currency' => 'USD',
        'timezone' => 'Africa/Cairo',
        'fiscal_year_start' => '01-01',
        'negative_stock_allowed' => false,
        'return_policy' => 'linked_only',
        'shortage_policy' => 'business_loss',
        'rounding_mode' => 'half_up',
    ])->assertForbidden();
});

it('never lists another user’s business or branches', function () {
    $userA = createUser();
    $userB = actingAsOwner();

    $businessA = createBusinessFor($userA, ['name' => 'A Business']);
    createBranch(['business_id' => $businessA->getKey(), 'name_ar' => 'فرع أ']);
    createBusinessFor($userB, ['name' => 'B Business']);

    get('/businesses')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Index')
            ->has('businesses', 1)
            ->where('businesses.0.name', 'B Business'));
});
