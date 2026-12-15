<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

it('serves the business page and scopes its branches to that business', function () {
    $owner = actingAsOwner();
    $a = createBusinessFor($owner);
    $b = createBusiness();

    createBranch(['business_id' => $a->getKey(), 'name_ar' => 'فرع أ']);
    createBranch(['business_id' => $b->getKey(), 'name_ar' => 'فرع ب']);

    // The show page loads $business->branches (filtered by the
    // relation's foreign key). What this proves about the
    // middleware: it resolved business A and let the request
    // through with A's data — the scope itself is proven at the
    // service level in TenantScopeTest, since no current endpoint
    // reads a tenant model except through its parent relation.
    get("/businesses/{$a->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Show')
            ->where('branches', fn ($branches) => count($branches) === 1
                && $branches[0]['name_ar'] === 'فرع أ'));
});

it('returns 404 for a business the user is not a member of', function () {
    $owner = actingAsOwner();
    createBusinessFor($owner);
    $b = createBusiness();

    get("/businesses/{$b->getKey()}")->assertNotFound();
});

it('returns 404 for a nonexistent business id, identically', function () {
    $owner = actingAsOwner();
    createBusinessFor($owner);

    get('/businesses/999999')->assertNotFound();
});

it('redirects guests to login before any tenant resolution', function () {
    $business = createBusiness();

    get("/businesses/{$business->getKey()}")->assertRedirect('/login');
});

it('leaves routes without a business parameter working with no context', function () {
    // /invites has no {business} param: the middleware must not
    // 404 or scope anything there.
    $user = actingAsUser();

    get('/invites')->assertOk();
});
