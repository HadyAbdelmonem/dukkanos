<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Business\Actions\CreateBusinessAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\ResetPasswordNotification;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\Platform\Models\BusinessSlugRedirect;
use App\Modules\Platform\Support\ShopAddress;
use App\Modules\Platform\Support\Subdomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\withHeaders;
use function Pest\Laravel\withSession;

uses(RefreshDatabase::class);

/**
 * Phase 18 (F18.1–F18.7, E18.1–E18.5): the shop address
 * /s/<slug> — tenant resolution, one tenant source, sign-in at
 * the address, post-login landing, reserved/immutable slugs and
 * rename redirects. E18.6 (real HTTPS transport) is adapted:
 * no wildcard TLS, so the path address is the transport
 * (P18-ADR-01); its rendered evidence on the deployed host is
 * still owed and recorded in PROJECT_STATUS.md.
 */
/** @param array<string, mixed> $attributes */
function shopWithSlug(User $owner, string $slug, array $attributes = []): Business
{
    return createBusinessFor($owner, array_merge([
        'name' => 'محل '.$slug,
        'subdomain' => $slug,
    ], $attributes));
}

/**
 * A shop where $user is a manager member (not the owner, so
 * sign-in is not detoured into two-factor enrollment).
 */
/** @param array<string, mixed> $attributes */
function memberShop(User $user, string $slug, array $attributes = []): Business
{
    $shop = shopWithSlug(createUser(), $slug, $attributes);

    $member = BusinessMember::create([
        'business_id' => $shop->getKey(),
        'user_id' => $user->getKey(),
        'status' => BusinessMember::STATUS_ACTIVE,
        'invited_at' => now(),
        'joined_at' => now(),
    ]);

    $managerRole = Role::query()
        ->where('business_id', $shop->getKey())
        ->where('template', 'manager')
        ->first();

    if ($managerRole !== null) {
        MemberRole::create([
            'business_member_id' => $member->getKey(),
            'role_id' => $managerRole->getKey(),
        ]);
    }

    return $shop;
}

/** @param array<string, mixed> $attributes */
function shopLoginUser(array $attributes = []): User
{
    return createUser(array_merge([
        'password' => Hash::make('secret123'),
    ], $attributes));
}

// E18.1 — slug matrix.
it('404s unknown, reserved and malformed slugs for guests and members alike', function () {
    $owner = actingAsOwner();
    shopWithSlug($owner, 'al-nour');

    foreach (['no-such-shop', 'www', 'platform', 'admin', 'login', 'businesses', 'ab', '-bad', 'bad-', 'bad_slug', 'bad.slug'] as $slug) {
        get("/s/{$slug}")->assertNotFound();
        getJson("/s/{$slug}")->assertNotFound();
        get("/s/{$slug}/login")->assertNotFound();
    }

    get('/s')->assertNotFound();
});

it('redirects a mixed-case slug to the canonical lowercase address', function () {
    $owner = actingAsOwner();
    $shop = shopWithSlug($owner, 'al-nour');

    get('/s/AL-NOUR')->assertRedirect('/s/al-nour');
    get("/s/Al-Nour/businesses/{$shop->getKey()}/dashboard")
        ->assertRedirect("/s/al-nour/businesses/{$shop->getKey()}/dashboard");
});

it('sends a guest at the shop address to that shop sign-in, and a member to its dashboard', function () {
    $owner = createUser();
    $shop = shopWithSlug($owner, 'al-nour');

    get('/s/al-nour')->assertRedirect('/s/al-nour/login');
    get('/s/al-nour/login')->assertOk();

    actingAs($owner);
    get('/s/al-nour')
        ->assertRedirect("/s/al-nour/businesses/{$shop->getKey()}/dashboard");
});

it('serves business routes under the shop address and keeps legacy id routes working', function () {
    $owner = actingAsOwner();
    $shop = shopWithSlug($owner, 'al-nour');

    get("/s/al-nour/businesses/{$shop->getKey()}/dashboard")->assertOk();
    get("/s/al-nour/businesses/{$shop->getKey()}")->assertOk();
    get("/businesses/{$shop->getKey()}/dashboard")->assertOk();
});

it('bounces a guest from a prefixed deep link to the shop sign-in, not the generic one', function () {
    $owner = createUser();
    $shop = shopWithSlug($owner, 'al-nour');

    get("/s/al-nour/businesses/{$shop->getKey()}/dashboard")
        ->assertRedirect('/s/al-nour/login');
});

it('keeps non-business surfaces out of the shop address', function () {
    $owner = actingAsOwner();
    shopWithSlug($owner, 'al-nour');

    get('/s/al-nour/businesses')->assertNotFound();
    get('/s/al-nour/businesses/create')->assertNotFound();
    get('/s/al-nour/platform')->assertNotFound();
    get('/s/al-nour/setup')->assertNotFound();
    get('/s/al-nour/invites')->assertNotFound();
    post('/s/al-nour/einvoice/webhooks/1')->assertNotFound();
});

// E18.3 — one tenant source, adversarial cross-tenant.
it('404s a member of shop A at shop B address and any foreign business under own address', function () {
    $ownerA = actingAsOwner();
    $shopA = shopWithSlug($ownerA, 'shop-a');
    $ownerB = createUser();
    $shopB = shopWithSlug($ownerB, 'shop-b');

    get('/s/shop-b')->assertNotFound();
    get("/s/shop-b/businesses/{$shopB->getKey()}/dashboard")->assertNotFound();
    get("/s/shop-a/businesses/{$shopB->getKey()}/dashboard")->assertNotFound();
    getJson("/s/shop-a/businesses/{$shopB->getKey()}")->assertNotFound();
    patch("/s/shop-a/businesses/{$shopB->getKey()}", ['name' => 'اختراق'])->assertNotFound();

    expect($shopB->fresh()->name)->not->toBe('اختراق');
});

it('404s a mismatched business even for a member of both shops', function () {
    $owner = actingAsOwner();
    $shopA = shopWithSlug($owner, 'shop-a');
    $shopB = shopWithSlug($owner, 'shop-b');

    get("/s/shop-a/businesses/{$shopB->getKey()}/dashboard")->assertNotFound();
    get("/s/shop-b/businesses/{$shopA->getKey()}/dashboard")->assertNotFound();
    get("/s/shop-a/businesses/{$shopA->getKey()}/dashboard")->assertOk();
});

it('ignores a business_id payload that disagrees with the address', function () {
    $owner = actingAsOwner();
    $shopA = shopWithSlug($owner, 'shop-a');
    $ownerB = createUser();
    $shopB = shopWithSlug($ownerB, 'shop-b');

    get("/s/shop-a/businesses/{$shopA->getKey()}?business_id={$shopB->getKey()}")
        ->assertOk()
        ->assertDontSee('محل shop-b');
});

// E18.2 — header spoofing cannot switch tenants.
it('ignores forged Host and X-Forwarded-Host headers', function () {
    $ownerA = actingAsOwner();
    $shopA = shopWithSlug($ownerA, 'shop-a');
    $ownerB = createUser();
    $shopB = shopWithSlug($ownerB, 'shop-b');

    withHeaders([
        'Host' => 'shop-b.example.com',
        'X-Forwarded-Host' => 'shop-b.example.com',
    ])->get("/s/shop-a/businesses/{$shopA->getKey()}/dashboard")->assertOk();

    withHeaders([
        'Host' => 'shop-a.example.com',
        'X-Forwarded-Host' => 'shop-a.example.com',
    ])->get("/businesses/{$shopB->getKey()}/dashboard")->assertNotFound();
});

// F18.4 — sign-in at the shop address.
it('signs a member in at the shop address and lands on that dashboard', function () {
    $owner = shopLoginUser();
    $shop = memberShop($owner, 'al-nour');

    post('/s/al-nour/login', [
        'email' => $owner->email,
        'password' => 'secret123',
    ])->assertRedirect("/s/al-nour/businesses/{$shop->getKey()}/dashboard");

    assertAuthenticatedAs($owner);
});

it('refuses a non-member at the shop address with a clear message and stays guest', function () {
    withSession(['locale' => 'ar']);
    $owner = createUser();
    shopWithSlug($owner, 'al-nour');
    $outsider = shopLoginUser();

    post('/s/al-nour/login', [
        'email' => $outsider->email,
        'password' => 'secret123',
    ])->assertSessionHasErrors('email');

    assertGuest();
    expect(AuditLog::query()->where('action', 'auth.login_refused_shop')->exists())->toBeTrue();
});

it('refuses a suspended shop member at its address even with another active shop', function () {
    $owner = shopLoginUser();
    memberShop($owner, 'active-shop');
    memberShop($owner, 'frozen-shop', ['status' => Business::STATUS_SUSPENDED]);

    post('/s/frozen-shop/login', [
        'email' => $owner->email,
        'password' => 'secret123',
    ])->assertSessionHasErrors('email');

    assertGuest();
});

it('lets the platform owner sign in at a shop address and lands on the console', function () {
    $owner = createUser();
    shopWithSlug($owner, 'al-nour');
    $platform = shopLoginUser();
    $platform->forceFill(['is_platform_owner' => true])->save();
    $twoFactor = app(TwoFactorService::class);
    $twoFactor->beginEnrollment($platform);
    $twoFactor->confirmEnrollment($platform->fresh(), $twoFactor->currentCode($platform->fresh()));
    session()->forget(TwoFactorService::CHALLENGE_SESSION_KEY);

    // Two-factor detour first; the stored intended target is the
    // console, so the challenge returns there (F18.5).
    post('/s/al-nour/login', [
        'email' => $platform->email,
        'password' => 'secret123',
    ])->assertRedirect('/two-factor/challenge');

    post('/two-factor/challenge', ['code' => $twoFactor->currentCode($platform->fresh(), time() + 30)])
        ->assertRedirect('/platform');

    assertAuthenticatedAs($platform);
});

it('carries the shop through the password reset link and back to its sign-in', function () {
    Notification::fake();
    $owner = shopLoginUser();
    shopWithSlug($owner, 'al-nour');

    post('/s/al-nour/forgot-password', ['email' => $owner->email])
        ->assertSessionHas('success');

    $token = null;
    $url = null;
    Notification::assertSentTo($owner, ResetPasswordNotification::class, function ($notification) use ($owner, &$token, &$url) {
        $token = $notification->token;
        $url = $notification->toMail($owner)->actionUrl;

        return true;
    });

    expect($url)->toContain('/s/al-nour/reset-password/');

    post('/s/al-nour/reset-password', [
        'token' => $token,
        'email' => $owner->email,
        'password' => 'newpass456',
        'password_confirmation' => 'newpass456',
    ])->assertRedirect('/s/al-nour/login');
});

// E18.4 — post-login landing.
it('lands a single-business user straight on the dashboard, root and login alike', function () {
    $owner = shopLoginUser();
    $shop = memberShop($owner, 'al-nour');

    post('/login', ['email' => $owner->email, 'password' => 'secret123'])
        ->assertRedirect("/s/al-nour/businesses/{$shop->getKey()}/dashboard");

    get('/')->assertRedirect("/s/al-nour/businesses/{$shop->getKey()}/dashboard");
});

it('keeps the chooser for a multi-business user and lists shop addresses there', function () {
    $owner = shopLoginUser();
    memberShop($owner, 'shop-a');
    memberShop($owner, 'shop-b');

    post('/login', ['email' => $owner->email, 'password' => 'secret123'])
        ->assertRedirect('/businesses');

    get('/businesses')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Index')
            ->where('businesses.0.shop_address', '/s/shop-a')
            ->where('businesses.1.shop_address', '/s/shop-b'));
});

it('lands the platform owner on the console with or without a membership', function () {
    $platform = actingAsPlatformOwner();
    get('/')->assertRedirect('/platform');

    shopWithSlug($platform, 'own-shop');
    get('/')->assertRedirect('/platform');
});

it('respects a deep intended URL over the landing rule', function () {
    $owner = shopLoginUser();
    $shop = memberShop($owner, 'al-nour');
    $deep = "/s/al-nour/businesses/{$shop->getKey()}";

    get($deep)->assertRedirect('/s/al-nour/login');

    post('/s/al-nour/login', ['email' => $owner->email, 'password' => 'secret123'])
        ->assertRedirect($deep);
});

// F18.1/F18.7 — reserved, immutable, rename.
it('answers slug availability from the server', function () {
    $owner = createUser();
    shopWithSlug($owner, 'al-nour');
    actingAsPlatformOwner();

    getJson('/platform/shops/subdomain-available?subdomain=al-nour')
        ->assertOk()->assertJson(['available' => false]);
    getJson('/platform/shops/subdomain-available?subdomain=platform')
        ->assertOk()->assertJson(['available' => false]);
    getJson('/platform/shops/subdomain-available?subdomain=free-shop')
        ->assertOk()->assertJson(['available' => true]);
});

it('refuses availability and rename to a shop user', function () {
    $owner = actingAsOwner();
    $shop = shopWithSlug($owner, 'al-nour');

    getJson('/platform/shops/subdomain-available?subdomain=free-shop')->assertForbidden();
    post("/platform/shops/{$shop->getKey()}/subdomain", ['subdomain' => 'new-name'])
        ->assertForbidden();

    expect($shop->fresh()->subdomain)->toBe('al-nour');
});

it('keeps the slug immutable from the shop side', function () {
    $owner = actingAsOwner();
    $shop = shopWithSlug($owner, 'al-nour');

    patch("/businesses/{$shop->getKey()}", [
        'name' => 'اسم جديد',
        'subdomain' => 'hijacked',
    ])->assertRedirect();

    expect($shop->fresh()->subdomain)->toBe('al-nour')
        ->and($shop->fresh()->name)->toBe('اسم جديد');
});

it('renames only from the console, audits it, and redirects the old address for 30 days', function () {
    $owner = createUser();
    $shop = shopWithSlug($owner, 'old-name');
    actingAsPlatformOwner();

    post("/platform/shops/{$shop->getKey()}/subdomain", ['subdomain' => 'new-name'])
        ->assertRedirect("/platform/shops/{$shop->getKey()}");

    expect($shop->fresh()->subdomain)->toBe('new-name');
    expect(AuditLog::query()
        ->where('action', 'platform.shop_subdomain_renamed')
        ->whereNull('business_id')
        ->exists())->toBeTrue();

    get('/s/old-name')->assertRedirect('/s/new-name');
    get("/s/old-name/businesses/{$shop->getKey()}/dashboard")
        ->assertRedirect("/s/new-name/businesses/{$shop->getKey()}/dashboard");

    // The retired slug cannot be taken by another shop meanwhile.
    expect(Subdomain::unavailableReason('old-name'))->toBe('platform.subdomain_taken');

    // After expiry the old address is a plain unknown slug.
    BusinessSlugRedirect::query()->update(['expires_at' => now()->subDay()]);
    get('/s/old-name')->assertNotFound();
});

it('rejects reserved and taken slugs on rename as validation errors, never 500', function () {
    $owner = createUser();
    $shop = shopWithSlug($owner, 'al-nour');
    shopWithSlug(createUser(), 'taken-shop');
    actingAsPlatformOwner();

    post("/platform/shops/{$shop->getKey()}/subdomain", ['subdomain' => 'platform'])
        ->assertSessionHasErrors('subdomain');
    post("/platform/shops/{$shop->getKey()}/subdomain", ['subdomain' => 'taken-shop'])
        ->assertSessionHasErrors('subdomain');

    expect($shop->fresh()->subdomain)->toBe('al-nour');
});

it('gives every newly created shop an address automatically', function () {
    $owner = actingAsOwner();
    $shop = createBusinessFor($owner, ['name' => 'محل بلا عنوان']);

    // The factory path bypasses CreateBusinessAction, so assert
    // the action itself stamps a slug.
    $created = app(CreateBusinessAction::class)(
        $owner,
        ['name' => 'Al Safa Supplies', 'activity_preset' => 'electrical'],
    );

    expect($created->subdomain)->toBe('al-safa-supplies')
        ->and($shop->exists)->toBeTrue();
});

it('turns a concurrent duplicate slug create into a validation error, not a 500', function () {
    $owner = createUser();
    shopWithSlug($owner, 'al-nour');
    actingAsPlatformOwner();

    post('/platform/shops', [
        'shop_name' => 'محل ثانٍ',
        'activity_preset' => 'general',
        'subdomain' => 'al-nour',
        'owner_name' => 'صاحب ثانٍ',
        'owner_email' => 'second@example.test',
        'temporary_password' => 'TempPass123',
        'idempotency_key' => 'p18-duplicate-slug-1',
    ])->assertSessionHasErrors('subdomain');

    expect(Business::query()->where('subdomain', 'al-nour')->count())->toBe(1);
});

// F18.4 — the shop's own subdomain as the sign-in address.
it('lands a member on the shop dashboard when signing in on its subdomain', function () {
    $owner = shopLoginUser();
    $shop = memberShop($owner, 'al-nour');

    post('http://al-nour.dukkan.dpdns.org/login', [
        'email' => $owner->email,
        'password' => 'secret123',
    ])->assertRedirect("/businesses/{$shop->getKey()}/dashboard");

    assertAuthenticatedAs($owner);
});

it('lands the platform owner on the shop dashboard from the shop subdomain, not the console', function () {
    $owner = shopLoginUser();
    $shop = memberShop($owner, 'al-nour');
    $platform = shopLoginUser();
    $platform->forceFill(['is_platform_owner' => true])->save();
    BusinessMember::create([
        'business_id' => $shop->getKey(),
        'user_id' => $platform->getKey(),
        'status' => BusinessMember::STATUS_ACTIVE,
        'invited_at' => now(),
        'joined_at' => now(),
    ]);
    $twoFactor = app(TwoFactorService::class);
    $twoFactor->beginEnrollment($platform);
    $twoFactor->confirmEnrollment($platform->fresh(), $twoFactor->currentCode($platform->fresh()));
    session()->forget(TwoFactorService::CHALLENGE_SESSION_KEY);

    post('http://al-nour.dukkan.dpdns.org/login', [
        'email' => $platform->email,
        'password' => 'secret123',
    ])->assertRedirect('/two-factor/challenge');

    post('/two-factor/challenge', ['code' => $twoFactor->currentCode($platform->fresh(), time() + 30)])
        ->assertRedirect("/businesses/{$shop->getKey()}/dashboard");

    assertAuthenticatedAs($platform);
});

it('keeps the console for the platform owner signing in on the main domain', function () {
    $platform = shopLoginUser();
    $platform->forceFill(['is_platform_owner' => true])->save();
    $twoFactor = app(TwoFactorService::class);
    $twoFactor->beginEnrollment($platform);
    $twoFactor->confirmEnrollment($platform->fresh(), $twoFactor->currentCode($platform->fresh()));
    session()->forget(TwoFactorService::CHALLENGE_SESSION_KEY);

    post('/login', [
        'email' => $platform->email,
        'password' => 'secret123',
    ])->assertRedirect('/two-factor/challenge');

    post('/two-factor/challenge', ['code' => $twoFactor->currentCode($platform->fresh(), time() + 30)])
        ->assertRedirect('/platform');

    assertAuthenticatedAs($platform);
});

it('ignores a shop subdomain the user does not belong to, and lookalike hosts', function () {
    $owner = shopLoginUser();
    memberShop($owner, 'al-nour');
    $outsider = shopLoginUser();

    // Not a member of al-nour: the ordinary landing rule decides.
    post('http://al-nour.dukkan.dpdns.org/login', [
        'email' => $outsider->email,
        'password' => 'secret123',
    ])->assertRedirect('/businesses');

    assertAuthenticatedAs($outsider);

    // A host that only looks like the shop domain is not the shop.
    expect(ShopAddress::shopForHost('al-nour.dukkan.dpdns.org.evil.test', $owner))->toBeNull()
        ->and(ShopAddress::shopForHost('evil.al-nour.dukkan.dpdns.org', $owner))->toBeNull()
        ->and(ShopAddress::shopForHost('dukkan.dpdns.org', $owner))->toBeNull()
        ->and(ShopAddress::shopForHost('al-nour.dukkan.dpdns.org', $owner))->not->toBeNull();
});

it('prefers the forwarded host the edge worker injects', function () {
    // The worker forwards the address the browser typed; the hosting
    // proxy rewrites Host, so the header is the reliable source.
    $owner = shopLoginUser();
    $shop = memberShop($owner, 'al-nour');

    $this->withHeader('X-Forwarded-Host', 'al-nour.dukkan.dpdns.org')
        ->post('/login', [
            'email' => $owner->email,
            'password' => 'secret123',
        ])->assertRedirect("/businesses/{$shop->getKey()}/dashboard");

    assertAuthenticatedAs($owner);
});

it('ignores a forwarded host for a shop the user does not belong to', function () {
    $owner = shopLoginUser();
    memberShop($owner, 'al-nour');
    memberShop($owner, 'second-shop');

    $this->withHeader('X-Forwarded-Host', 'someone-else.dukkan.dpdns.org')
        ->post('/login', [
            'email' => $owner->email,
            'password' => 'secret123',
        ])->assertRedirect('/businesses');

    assertAuthenticatedAs($owner);
});

it('lands on the shop dashboard when only the Referer names the subdomain', function () {
    // The hosting proxy rewrites Host to the site's own name, so the
    // address the browser typed arrives in the same-origin Referer.
    $owner = shopLoginUser();
    $shop = memberShop($owner, 'al-nour');

    $this->withHeader('Referer', 'https://al-nour.dukkan.dpdns.org/login')
        ->post('/login', [
            'email' => $owner->email,
            'password' => 'secret123',
        ])->assertRedirect("/businesses/{$shop->getKey()}/dashboard");

    assertAuthenticatedAs($owner);
});

it('ignores a Referer that names a shop the user does not belong to', function () {
    $owner = shopLoginUser();
    memberShop($owner, 'al-nour');
    memberShop($owner, 'second-shop');

    $this->withHeader('Referer', 'https://other-shop.dukkan.dpdns.org/login')
        ->post('/login', [
            'email' => $owner->email,
            'password' => 'secret123',
        ])->assertRedirect('/businesses');

    assertAuthenticatedAs($owner);
});

it('still honours a deep intended URL when signing in on the subdomain', function () {
    $owner = shopLoginUser();
    $shop = memberShop($owner, 'al-nour');
    $deep = "/businesses/{$shop->getKey()}/sales/invoices";

    $this->withSession(['url.intended' => 'http://localhost'.$deep])
        ->post('http://al-nour.dukkan.dpdns.org/login', [
            'email' => $owner->email,
            'password' => 'secret123',
        ])->assertRedirect('http://localhost'.$deep);

    assertAuthenticatedAs($owner);
});
