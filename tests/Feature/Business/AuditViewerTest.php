<?php

use App\Models\AuditLog;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\Permission;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

/** @return array{User, Business} */
function auditBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    return [$owner, $business];
}

/** @param array<string, mixed> $attributes */
function makeLog(int $businessId, array $attributes = []): AuditLog
{
    // `created_at` is not fillable (mass assignment drops it), so
    // it is set explicitly after creation when the test needs a
    // specific timestamp (e.g. the date-filter test).
    $createdAt = $attributes['created_at'] ?? null;
    unset($attributes['created_at']);

    $log = AuditLog::create(array_merge([
        'business_id' => $businessId,
        'user_id' => null,
        'auditable_type' => null,
        'auditable_id' => null,
        'action' => 'business.updated',
        'changes' => ['name' => ['old' => 'Old', 'new' => 'New']],
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Test Agent',
    ], $attributes));

    if ($createdAt !== null) {
        $log->created_at = $createdAt;
        $log->save();
    }

    return $log;
}

it('lists the business audit log, newest first', function () {
    [, $business] = auditBusiness();
    makeLog($business->getKey(), ['action' => 'business.created', 'created_at' => now()->subHour()]);
    makeLog($business->getKey(), ['action' => 'business.updated', 'created_at' => now()]);

    get("/businesses/{$business->getKey()}/audit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Audit/Index')
            ->where('logs.total', 2)
            ->where('logs.data.0.action', 'business.updated')
            ->where('logs.data.1.action', 'business.created'));
});

it('paginates at 15 rows per page', function () {
    [, $business] = auditBusiness();

    for ($i = 0; $i < 16; $i++) {
        makeLog($business->getKey(), ['action' => "test.event.{$i}"]);
    }

    get("/businesses/{$business->getKey()}/audit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('logs.total', 16)
            ->has('logs.data', 15)
            ->where('logs.current_page', 1)
            ->where('logs.last_page', 2));

    get("/businesses/{$business->getKey()}/audit?page=2")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('logs.data', 1)
            ->where('logs.current_page', 2));
});

it('filters by actor, action, entity type, and date', function () {
    [$owner, $business] = auditBusiness();
    $other = createUser();

    makeLog($business->getKey(), [
        'user_id' => $owner->getKey(),
        'action' => 'business.updated',
        'auditable_type' => 'App\\Modules\\Business\\Models\\Business',
        'created_at' => Carbon::parse('2026-12-01 12:00', 'UTC'),
    ]);
    makeLog($business->getKey(), [
        'user_id' => $other->getKey(),
        'action' => 'branch.created',
        'auditable_type' => 'App\\Modules\\Business\\Models\\Branch',
        'created_at' => Carbon::parse('2026-11-30 12:00', 'UTC'),
    ]);

    $base = "/businesses/{$business->getKey()}/audit";

    get("{$base}?user_id={$owner->getKey()}")
        ->assertInertia(fn ($page) => $page->where('logs.total', 1)->where('logs.data.0.action', 'business.updated'));

    get("{$base}?action=branch.created")
        ->assertInertia(fn ($page) => $page->where('logs.total', 1)->where('logs.data.0.action', 'branch.created'));

    get("{$base}?auditable_type=".urlencode('App\\Modules\\Business\\Models\\Branch'))
        ->assertInertia(fn ($page) => $page->where('logs.total', 1));

    // Cairo is UTC+2: both rows sit well inside their Cairo dates.
    get("{$base}?date_from=2026-12-01&date_to=2026-12-01")
        ->assertInertia(fn ($page) => $page->where('logs.total', 1)->where('logs.data.0.action', 'business.updated'));

    get("{$base}?date_from=2026-12-02")
        ->assertInertia(fn ($page) => $page->where('logs.total', 0));
});

it('rejects an inverted date range', function () {
    [, $business] = auditBusiness();

    get("/businesses/{$business->getKey()}/audit?date_from=2026-12-02&date_to=2026-12-01")
        ->assertSessionHasErrors('date_to');
});

it('never shows another business log rows', function () {
    [, $a] = auditBusiness();
    $b = createBusiness();
    makeLog($a->getKey(), ['action' => 'business.updated']);
    $foreign = makeLog($b->getKey(), ['action' => 'business.updated']);

    get("/businesses/{$a->getKey()}/audit")
        ->assertInertia(fn ($page) => $page->where('logs.total', 1));

    get("/businesses/{$a->getKey()}/audit/{$foreign->getKey()}")->assertNotFound();
});

it('shows the detail page with the before/after diff', function () {
    [, $business] = auditBusiness();
    $log = makeLog($business->getKey(), [
        'action' => 'business.settings_updated',
        'changes' => [
            'currency' => ['old' => 'EGP', 'new' => 'USD'],
            'timezone' => ['old' => 'Africa/Cairo', 'new' => 'Africa/Cairo'],
        ],
    ]);

    get("/businesses/{$business->getKey()}/audit/{$log->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Audit/Show')
            ->where('log.action', 'business.settings_updated')
            ->where('log.diff.0.field', 'currency')
            ->where('log.diff.0.old', 'EGP')
            ->where('log.diff.0.new', 'USD')
            ->where('log.diff.0.changed', true)
            ->where('log.diff.1.changed', false));
});

it('denies the viewer to a role without audit.view', function () {
    $owner = createUser();
    $business = createBusinessFor($owner);
    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/audit")->assertForbidden();
});

it('allows the viewer to manager and accountant roles', function () {
    $owner = createUser();
    $business = createBusinessFor($owner);

    foreach ([RoleTemplates::TEMPLATE_MANAGER, RoleTemplates::TEMPLATE_ACCOUNTANT] as $template) {
        $member = createUser();
        addMemberWithRole($member, $business, $template);
        actingAs($member);

        get("/businesses/{$business->getKey()}/audit")->assertOk();
    }
});

it('grants audit.view to the three templates in existing businesses', function () {
    // The migration seeds the permission + grants; the seeder
    // covers new businesses. Here the business was created by
    // the factory (which runs SeedBusinessRoles with the updated
    // templates), so all three templates must hold the permission.
    $owner = createUser();
    $business = createBusinessFor($owner);

    foreach ([RoleTemplates::TEMPLATE_OWNER, RoleTemplates::TEMPLATE_MANAGER, RoleTemplates::TEMPLATE_ACCOUNTANT] as $template) {
        $role = $business->roles()->where('template', $template)->firstOrFail();
        expect($role->permissions()->where('name', 'audit.view')->exists())->toBeTrue($template);
    }

    foreach ([RoleTemplates::TEMPLATE_CASHIER, RoleTemplates::TEMPLATE_WAREHOUSE] as $template) {
        $role = $business->roles()->where('template', $template)->firstOrFail();
        expect($role->permissions()->where('name', 'audit.view')->exists())->toBeFalse($template);
    }
});

it('backfills audit.view into existing template roles via migration 000016', function () {
    // The factory path (SeedBusinessRoles) already grants the
    // permission to new businesses; this proves the MIGRATION
    // backfill — the upgrade path for businesses that existed
    // before F2.6 — by removing the grant and re-running up().
    $owner = createUser();
    $business = createBusinessFor($owner);
    $managerRole = $business->roles()->where('template', RoleTemplates::TEMPLATE_MANAGER)->firstOrFail();
    $permission = Permission::query()->where('name', 'audit.view')->firstOrFail();
    $managerRole->permissions()->detach($permission);

    expect($managerRole->permissions()->where('name', 'audit.view')->exists())->toBeFalse();

    $migration = require database_path('migrations/2026_12_01_000016_add_audit_view_permission.php');
    $migration->up();

    expect($managerRole->fresh()->permissions()->where('name', 'audit.view')->exists())->toBeTrue();
});

it('has no write routes: audit rows cannot be edited or deleted over HTTP', function () {
    [, $business] = auditBusiness();
    $log = makeLog($business->getKey());
    $url = "/businesses/{$business->getKey()}/audit/{$log->getKey()}";

    // The URI exists only for GET (the detail page): any write
    // method is rejected with 405 — no write route is registered.
    put($url, ['action' => 'forged'])->assertMethodNotAllowed();
    patch($url, ['action' => 'forged'])->assertMethodNotAllowed();
    delete($url)->assertMethodNotAllowed();

    expect($log->fresh()->action)->toBe('business.updated');
    expect(AuditLog::UPDATED_AT)->toBeNull();
});

it('keeps a reversal as a new row and leaves the original intact', function () {
    [$owner, $business] = auditBusiness();
    $cashier = createUser();
    $member = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    post("/businesses/{$business->getKey()}/members/{$member->getKey()}/suspend")->assertRedirect();

    $suspended = AuditLog::query()->where('action', 'members.suspended')->firstOrFail();
    $suspendedSnapshot = $suspended->getAttributes();

    post("/businesses/{$business->getKey()}/members/{$member->getKey()}/reactivate")->assertRedirect();

    expect(AuditLog::query()->where('action', 'members.suspended')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'members.reactivated')->count())->toBe(1)
        ->and($suspended->fresh()->getAttributes())->toBe($suspendedSnapshot);
});

it('escapes markup in change values in the served page', function () {
    [, $business] = auditBusiness();
    $log = makeLog($business->getKey(), [
        'action' => 'business.updated',
        'changes' => ['name' => ['old' => 'Shop', 'new' => '<script>alert("xss")</script>']],
    ]);

    // A plain GET returns the full HTML document. Inertia embeds
    // the page JSON with JSON_HEX_TAG (verified in the adapter's
    // App component), so `<` arrives as `\u003C` — never as a
    // live script tag.
    $response = get("/businesses/{$business->getKey()}/audit/{$log->getKey()}");

    $response->assertOk();
    $response->assertSee('\u003Cscript\u003E', false);
    $response->assertDontSee('<script>alert', false);
});

it('shows Arabic entity labels, never the raw class name', function () {
    [, $business] = auditBusiness();
    app()->setLocale('ar');
    makeLog($business->getKey(), [
        'action' => 'business.settings_updated',
        'auditable_type' => BusinessSettings::class,
        'auditable_id' => 1,
    ]);

    get("/businesses/{$business->getKey()}/audit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('logs.data.0.entity_label', 'إعدادات الشركة')
            ->where('entityTypes.0.label', 'إعدادات الشركة')
            ->where('entityTypes.0.value', BusinessSettings::class));
});
