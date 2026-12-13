<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\Inventory\Models\Warehouse;
use Database\Seeders\PlatformOwnerSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function provisionPayload(array $overrides = []): array
{
    return array_merge([
        'shop_name' => 'محل النور',
        'activity_preset' => 'electrical',
        'subdomain' => 'al-nour',
        'owner_name' => 'صاحب المحل',
        'owner_email' => 'owner@al-nour.test',
        'temporary_password' => 'TempPass123',
        'idempotency_key' => 'test-key-0000000001',
    ], $overrides);
}

function insertSessionRow(User $user): void
{
    DB::table('sessions')->insert([
        'id' => 'sess-'.$user->getKey().'-'.uniqid(),
        'user_id' => $user->getKey(),
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => '',
        'last_activity' => time(),
    ]);
}

// E17.1 — console access control.
it('refuses every platform route to a shop owner, page and JSON, and audits each refusal', function () {
    $shopOwner = actingAsOwner();
    $shop = createBusinessFor($shopOwner, ['name' => 'محل سري']);

    $pageRoutes = [
        '/platform',
        '/platform/shops',
        '/platform/shops/create',
        "/platform/shops/{$shop->getKey()}",
        '/platform/users',
        '/platform/activity',
    ];

    foreach ($pageRoutes as $route) {
        get($route)->assertForbidden()->assertDontSee('محل سري');
        getJson($route)->assertForbidden()->assertDontSee('محل سري');
    }

    post('/platform/shops', provisionPayload())->assertForbidden();
    postJson('/platform/shops', provisionPayload())->assertForbidden();
    post("/platform/shops/{$shop->getKey()}/suspend", ['reason' => 'x'])->assertForbidden();
    post("/platform/shops/{$shop->getKey()}/activate")->assertForbidden();

    expect(Business::query()->count())->toBe(1)
        ->and($shop->fresh()->status)->toBe(Business::STATUS_ACTIVE)
        ->and(AuditLog::query()->where('action', 'platform.access_denied')
            ->where('user_id', $shopOwner->getKey())
            ->whereNull('business_id')
            ->count())->toBeGreaterThanOrEqual(16);
});

it('redirects a guest from the console to login', function () {
    get('/platform')->assertRedirect('/login');
    get('/platform/shops')->assertRedirect('/login');
});

it('lets the platform owner reach every console page and audits the views', function () {
    $platform = actingAsPlatformOwner();
    $shop = createBusinessFor(createUser(), ['name' => 'محل أول']);

    get('/platform')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Platform/Index')
        ->where('counts.shops_total', 1));
    get('/platform/shops')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Platform/Shops/Index')
        ->where('shops.data.0.name', 'محل أول'));
    get('/platform/shops/create')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Platform/Shops/Create')
        ->has('idempotencyKey'));
    get("/platform/shops/{$shop->getKey()}")->assertOk()->assertInertia(fn ($page) => $page
        ->component('Platform/Shops/Show')
        ->where('shop.name', 'محل أول')
        ->has('members', 1));
    get('/platform/users')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Platform/Users'));
    get('/platform/activity')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Platform/Activity'));

    expect(AuditLog::query()->where('action', 'platform.console_viewed')
        ->where('user_id', $platform->getKey())
        ->whereNull('business_id')
        ->count())->toBeGreaterThanOrEqual(5)
        ->and(AuditLog::query()->where('action', 'platform.shop_viewed')
            ->whereNull('business_id')->exists())->toBeTrue();
});

// E17.2 — provisioning transaction.
it('creates a shop with owner, branch, warehouse, cashbox and settings in one action', function () {
    $platform = actingAsPlatformOwner();

    post('/platform/shops', provisionPayload())
        ->assertRedirect();

    $business = Business::query()->firstOrFail();
    $owner = User::query()->where('email', 'owner@al-nour.test')->firstOrFail();

    expect($business->name)->toBe('محل النور')
        ->and($business->subdomain)->toBe('al-nour')
        ->and($business->status)->toBe(Business::STATUS_ACTIVE)
        ->and((int) $business->provisioned_owner_id)->toBe((int) $owner->getKey())
        ->and($owner->isPlatformOwner())->toBeFalse()
        ->and(app(PermissionService::class)->isOwnerOf($owner, $business))->toBeTrue()
        ->and(BusinessSettings::query()->where('business_id', $business->getKey())->exists())->toBeTrue()
        ->and(Branch::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(Warehouse::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(CashAccount::query()->where('business_id', $business->getKey())
            ->where('type', CashAccount::TYPE_CASHBOX)->count())->toBe(1)
        ->and(DB::table('platform_provisioning_requests')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'platform.shop_created')
            ->where('user_id', $platform->getKey())
            ->whereNull('business_id')->exists())->toBeTrue();

    // The one-time credentials show on the result screen once,
    // then are gone on reload.
    get("/platform/shops/{$business->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('credentials.owner_email', 'owner@al-nour.test')
            ->where('credentials.temporary_password', 'TempPass123'));
    get("/platform/shops/{$business->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('credentials', null));

    // The new owner can sign in with the temporary password.
    Auth::logout();
    post('/login', ['email' => 'owner@al-nour.test', 'password' => 'TempPass123'])
        ->assertRedirect();
    assertAuthenticatedAs($owner);
});

it('generates the subdomain and password when they are left empty', function () {
    actingAsPlatformOwner();

    post('/platform/shops', provisionPayload([
        'shop_name' => 'Al Safa Electric',
        'subdomain' => '',
        'temporary_password' => '',
        'owner_email' => 'safa@example.test',
    ]))->assertRedirect();

    $business = Business::query()->firstOrFail();

    expect($business->subdomain)->toBe('al-safa-electric');

    $credentials = session('provisioned_credentials');
    expect($credentials['temporary_password'])->toBeString()
        ->and(strlen((string) $credentials['temporary_password']))->toBeGreaterThanOrEqual(12);
});

it('rolls back everything when the membership step fails', function () {
    actingAsPlatformOwner();

    BusinessMember::creating(function (): void {
        throw new RuntimeException('injected membership failure');
    });

    post('/platform/shops', provisionPayload())->assertServerError();

    expect(Business::query()->count())->toBe(0)
        ->and(User::query()->where('email', 'owner@al-nour.test')->exists())->toBeFalse()
        ->and(DB::table('platform_provisioning_requests')->count())->toBe(0)
        ->and(Branch::query()->count())->toBe(0);
});

it('rolls back everything when the settings step fails', function () {
    actingAsPlatformOwner();

    BusinessSettings::creating(function (): void {
        throw new RuntimeException('injected settings failure');
    });

    post('/platform/shops', provisionPayload())->assertServerError();

    expect(Business::query()->count())->toBe(0)
        ->and(User::query()->where('email', 'owner@al-nour.test')->exists())->toBeFalse()
        ->and(DB::table('platform_provisioning_requests')->count())->toBe(0);
});

// E17.3 — idempotency.
it('creates one shop for a double submit and 409s a changed payload on the same key', function () {
    actingAsPlatformOwner();

    post('/platform/shops', provisionPayload())->assertRedirect();
    post('/platform/shops', provisionPayload())
        ->assertRedirect()
        ->assertSessionHas('warning');

    expect(Business::query()->count())->toBe(1)
        ->and(User::query()->where('email', 'owner@al-nour.test')->count())->toBe(1);

    post('/platform/shops', provisionPayload(['shop_name' => 'محل آخر']))
        ->assertStatus(409);

    expect(Business::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'platform.shop_create_failed')->exists())->toBeTrue();
});

it('refuses a second shop for an existing owner email with a clear message', function () {
    actingAsPlatformOwner();

    post('/platform/shops', provisionPayload())->assertRedirect();

    post('/platform/shops', provisionPayload([
        'shop_name' => 'محل ثانٍ',
        'subdomain' => 'second-shop',
        'idempotency_key' => 'test-key-0000000002',
    ]))->assertSessionHasErrors('owner_email');

    expect(Business::query()->count())->toBe(1);
});

it('refuses to hijack an existing account through provisioning', function () {
    $platform = actingAsPlatformOwner();
    $originalHash = $platform->password;

    post('/platform/shops', provisionPayload([
        'owner_email' => $platform->email,
        'temporary_password' => 'AttackerPass123',
    ]))->assertSessionHasErrors('owner_email');

    expect($platform->fresh()->password)->toBe($originalHash)
        ->and(Business::query()->count())->toBe(0);
});

it('enforces one provisioned shop per owner in the database itself', function () {
    $owner = createUser();
    Business::factory()->create(['provisioned_owner_id' => $owner->getKey()]);

    expect(fn () => Business::factory()->create(['provisioned_owner_id' => $owner->getKey()]))
        ->toThrow(QueryException::class);
});

it('never mass-assigns the platform flag and grants it only through the seeder', function () {
    $user = User::create([
        'name' => 'Crafted',
        'email' => 'crafted@example.test',
        'password' => Hash::make('password123'),
        'is_platform_owner' => true,
    ]);

    expect($user->fresh()->isPlatformOwner())->toBeFalse();

    config(['platform.owner_email' => 'crafted@example.test']);

    (new PlatformOwnerSeeder)->run();
    (new PlatformOwnerSeeder)->run();

    expect($user->fresh()->isPlatformOwner())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'platform.owner_granted')->count())->toBe(1);
});

it('ignores a crafted is_platform_owner in the provisioning payload', function () {
    actingAsPlatformOwner();

    post('/platform/shops', provisionPayload(['is_platform_owner' => true]))
        ->assertRedirect();

    expect(User::query()->where('email', 'owner@al-nour.test')->firstOrFail()
        ->isPlatformOwner())->toBeFalse();
});

it('validates the subdomain: reserved, invalid and taken are refused', function () {
    actingAsPlatformOwner();
    createBusinessFor(createUser(), ['subdomain' => 'taken-shop']);

    post('/platform/shops', provisionPayload(['subdomain' => 'platform']))
        ->assertSessionHasErrors('subdomain');
    post('/platform/shops', provisionPayload(['subdomain' => '-bad-']))
        ->assertSessionHasErrors('subdomain');
    post('/platform/shops', provisionPayload(['subdomain' => 'taken-shop']))
        ->assertSessionHasErrors('subdomain');

    expect(Business::query()->count())->toBe(1);
});

// E17.4 — suspension matrix.
it('suspends: login refused, sessions killed, routes 403, audited once; then reactivates', function () {
    $platform = actingAsPlatformOwner();

    post('/platform/shops', provisionPayload())->assertRedirect();
    $business = Business::query()->firstOrFail();
    $owner = User::query()->where('email', 'owner@al-nour.test')->firstOrFail();

    $cashier = createUser(['email' => 'cashier@al-nour.test']);
    addMemberWithRole($cashier, $business, 'cashier');
    // The platform owner is also a member here: his console
    // session must survive the suspension.
    addMemberWithRole($platform, $business, 'manager');

    insertSessionRow($owner);
    insertSessionRow($cashier);
    insertSessionRow($platform);

    post("/platform/shops/{$business->getKey()}/suspend", ['reason' => 'تأخر السداد'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $business->refresh();
    expect($business->status)->toBe(Business::STATUS_SUSPENDED)
        ->and($business->suspended_reason)->toBe('تأخر السداد')
        ->and($business->suspended_at)->not->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $owner->getKey())->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $cashier->getKey())->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $platform->getKey())->count())->toBe(1)
        ->and($cashier->fresh()->remember_token)->toBeNull()
        ->and(AuditLog::query()->where('action', 'platform.shop_suspended')
            ->whereNull('business_id')->count())->toBe(1);

    // Suspending again is a no-op: no duplicate audit row.
    post("/platform/shops/{$business->getKey()}/suspend", ['reason' => 'مرة أخرى'])
        ->assertRedirect()
        ->assertSessionHas('warning');
    expect(AuditLog::query()->where('action', 'platform.shop_suspended')->count())->toBe(1)
        ->and($business->fresh()->suspended_reason)->toBe('تأخر السداد');

    // A live member session is refused on page and JSON routes,
    // and nothing can be mutated (archive included).
    actingAs($cashier);
    get("/businesses/{$business->getKey()}/dashboard")->assertForbidden();
    getJson("/businesses/{$business->getKey()}/dashboard")->assertForbidden();
    post("/businesses/{$business->getKey()}/archive")->assertForbidden();
    post("/businesses/{$business->getKey()}/unarchive")->assertForbidden();
    expect($business->fresh()->status)->toBe(Business::STATUS_SUSPENDED);

    // Sign-in is refused with the suspension message.
    Auth::logout();
    post('/login', ['email' => 'cashier@al-nour.test', 'password' => 'password'])
        ->assertSessionHasErrors('email');
    assertGuest();
    expect(AuditLog::query()->where('action', 'auth.login_refused_suspended')->exists())->toBeTrue();

    // Reactivation restores sign-in; a second activation is a no-op.
    // (Re-satisfy the platform owner's 2FA challenge: the login
    // attempts above rotated the test session.)
    actingAs($platform);
    app(TwoFactorService::class)->markChallengeComplete();
    post("/platform/shops/{$business->getKey()}/activate")
        ->assertRedirect()
        ->assertSessionHas('success');
    post("/platform/shops/{$business->getKey()}/activate")
        ->assertRedirect()
        ->assertSessionHas('warning');

    expect($business->fresh()->status)->toBe(Business::STATUS_ACTIVE)
        ->and($business->fresh()->suspended_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'platform.shop_activated')->count())->toBe(1);

    Auth::logout();
    post('/login', ['email' => 'cashier@al-nour.test', 'password' => 'password'])
        ->assertRedirect();
    assertAuthenticatedAs($cashier);
});

it('lets a member of a suspended and an active shop sign in to the active one only', function () {
    $user = createUser(['email' => 'both@example.test']);
    $suspended = createBusinessFor(createUser(), ['status' => Business::STATUS_SUSPENDED]);
    $active = createBusinessFor(createUser());
    addMemberWithRole($user, $suspended, 'cashier');
    addMemberWithRole($user, $active, 'cashier');

    post('/login', ['email' => 'both@example.test', 'password' => 'password'])
        ->assertRedirect();
    assertAuthenticatedAs($user);

    get("/businesses/{$suspended->getKey()}/dashboard")->assertForbidden();
    get("/businesses/{$active->getKey()}/dashboard")->assertOk();
});

it('refuses to suspend or activate an archived shop from the console', function () {
    actingAsPlatformOwner();
    $archived = createBusinessFor(createUser(), ['status' => Business::STATUS_ARCHIVED]);

    post("/platform/shops/{$archived->getKey()}/suspend", ['reason' => 'x'])
        ->assertSessionHasErrors('reason');
    post("/platform/shops/{$archived->getKey()}/activate")
        ->assertSessionHasErrors('status');

    expect($archived->fresh()->status)->toBe(Business::STATUS_ARCHIVED)
        ->and(AuditLog::query()->where('action', 'platform.shop_suspend_failed')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'platform.shop_activate_failed')->exists())->toBeTrue();
});

// E17.5 — business creation lock.
it('locks business creation and the setup wizard to the platform owner', function () {
    $shopOwner = actingAsOwner();
    createBusinessFor($shopOwner);

    get('/businesses/create')->assertForbidden();
    post('/businesses', ['name' => 'محل جديد', 'activity_preset' => 'general'])
        ->assertForbidden();
    get('/setup')->assertForbidden();
    post('/setup/business', ['name' => 'محل جديد', 'activity_preset' => 'general'])
        ->assertForbidden();

    expect(Business::query()->count())->toBe(1);

    // The chooser offers no creation entry to a shop user.
    get('/businesses')->assertOk()->assertInertia(fn ($page) => $page
        ->where('auth.user.is_platform_owner', false));

    actingAsPlatformOwner();
    get('/businesses')->assertOk()->assertInertia(fn ($page) => $page
        ->where('auth.user.is_platform_owner', true));
    post('/businesses', ['name' => 'محل المنصة', 'activity_preset' => 'general'])
        ->assertRedirect();
    expect(Business::query()->where('name', 'محل المنصة')->exists())->toBeTrue();
});

// E17.6 — console read surface.
it('lists shops, users and activity for a two-shop fixture without leaking secrets', function () {
    actingAsPlatformOwner();

    post('/platform/shops', provisionPayload())->assertRedirect();
    post('/platform/shops', provisionPayload([
        'shop_name' => 'محل الصفا',
        'subdomain' => 'al-safa',
        'owner_name' => 'صاحب الصفا',
        'owner_email' => 'owner@al-safa.test',
        'idempotency_key' => 'test-key-0000000003',
    ]))->assertRedirect();

    $owner = User::query()->where('email', 'owner@al-nour.test')->firstOrFail();

    $shops = get('/platform/shops')->assertOk();
    $shops->assertInertia(fn ($page) => $page
        ->where('shops.total', 2)
        ->where('shops.data.0.member_count', 1));
    expect($shops->getContent())->not->toContain($owner->password);

    get('/platform/shops?q=الصفا')->assertOk()->assertInertia(fn ($page) => $page
        ->where('shops.total', 1)
        ->where('shops.data.0.subdomain', 'al-safa'));

    $users = get('/platform/users?q=al-nour')->assertOk();
    $users->assertInertia(fn ($page) => $page
        ->where('users.total', 1)
        ->where('users.data.0.email', 'owner@al-nour.test')
        ->where('users.data.0.businesses.0.name', 'محل النور'));
    expect($users->getContent())->not->toContain($owner->password);
    expect($users->getContent())->not->toContain('two_factor_secret');
    expect($users->getContent())->not->toContain('remember_token');

    $business = Business::query()->where('subdomain', 'al-nour')->firstOrFail();
    get('/platform/users?business_id='.$business->getKey().'&role=owner')
        ->assertOk()->assertInertia(fn ($page) => $page->where('users.total', 1));

    get('/platform/activity?action=platform.shop_created')
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('activity.total', 2)
        ->where('activity.data.0.action', 'platform.shop_created'));
});

it('paginates the users list', function () {
    actingAsPlatformOwner();
    User::factory()->count(25)->create();

    get('/platform/users')->assertOk()->assertInertia(fn ($page) => $page
        ->where('users.total', 26)
        ->has('users.data', 20)
        ->where('users.last_page', 2));
});

it('404s a nonexistent shop in the console', function () {
    actingAsPlatformOwner();

    get('/platform/shops/999999')->assertNotFound();
    post('/platform/shops/999999/suspend', ['reason' => 'x'])->assertNotFound();
});
