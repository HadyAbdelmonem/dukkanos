<?php

use App\Modules\Business\Models\Role;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('seeds the five template roles for a new business', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    $roles = $business->roles()->pluck('template')->sort()->values()->all();

    expect($roles)->toBe([
        RoleTemplates::TEMPLATE_ACCOUNTANT,
        RoleTemplates::TEMPLATE_CASHIER,
        RoleTemplates::TEMPLATE_MANAGER,
        RoleTemplates::TEMPLATE_OWNER,
        RoleTemplates::TEMPLATE_WAREHOUSE,
    ]);

    expect($business->roles()->where('template', RoleTemplates::TEMPLATE_OWNER)->firstOrFail()
        ->permissions()->count())->toBe(count(RoleTemplates::catalog()));
});

it('creates a custom role with chosen permissions', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    post("/businesses/{$business->getKey()}/roles", [
        'name' => 'Stock Clerk',
        'permissions' => ['business.view', 'branch.view'],
    ])->assertRedirect();

    /** @var Role $role */
    $role = $business->roles()->where('name', 'Stock Clerk')->firstOrFail();

    expect($role->template)->toBe(RoleTemplates::TEMPLATE_CUSTOM)
        ->and($role->permissions()->pluck('name')->sort()->values()->all())
        ->toBe(['branch.view', 'business.view']);

    assertDatabaseHas('audit_logs', [
        'action' => 'roles.created',
        'auditable_type' => Role::class,
        'auditable_id' => $role->getKey(),
        'user_id' => $owner->getKey(),
    ]);
});

it('rejects a custom role with an unknown permission or a duplicate name', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    post("/businesses/{$business->getKey()}/roles", [
        'name' => 'Bad Role',
        'permissions' => ['does.not.exist'],
    ])->assertSessionHasErrors('permissions.0');

    post("/businesses/{$business->getKey()}/roles", [
        'name' => 'Owner',
        'permissions' => ['business.view'],
    ])->assertSessionHasErrors('name');

    assertDatabaseMissing('roles', ['name' => 'Bad Role']);
});

it('lets a manager view and manage roles (manager has every permission)', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    actingAs($manager);

    get("/businesses/{$business->getKey()}/roles")->assertOk();

    post("/businesses/{$business->getKey()}/roles", [
        'name' => 'Manager Role',
        'permissions' => ['business.view'],
    ])->assertRedirect();

    assertDatabaseHas('roles', ['name' => 'Manager Role']);
});

it('edits a template role’s permissions but refuses to rename it', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $cashier = $business->roles()->where('template', RoleTemplates::TEMPLATE_CASHIER)->firstOrFail();

    patch("/businesses/{$business->getKey()}/roles/{$cashier->getKey()}", [
        'permissions' => ['business.view', 'branch.view', 'members.view'],
    ])->assertRedirect();

    expect($cashier->fresh()->permissions()->pluck('name')->sort()->values()->all())
        ->toBe(['branch.view', 'business.view', 'members.view']);

    patch("/businesses/{$business->getKey()}/roles/{$cashier->getKey()}", [
        'name' => 'Renamed',
        'permissions' => ['business.view'],
    ])->assertSessionHasErrors('name');

    expect($cashier->fresh()->name)->toBe('Cashier');
});

it('deletes a custom role and its assignments, but never a template', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    $custom = $business->roles()->create([
        'name' => 'Temp',
        'template' => RoleTemplates::TEMPLATE_CUSTOM,
    ]);

    $member = createUser();
    $memberRow = addMemberWithRole($member, $business, RoleTemplates::TEMPLATE_CASHIER);
    $memberRow->memberRoles()->create([
        'role_id' => $custom->getKey(),
    ]);

    \Pest\Laravel\delete("/businesses/{$business->getKey()}/roles/{$custom->getKey()}")->assertRedirect();

    assertDatabaseMissing('roles', ['id' => $custom->getKey()]);
    assertDatabaseMissing('member_roles', ['role_id' => $custom->getKey()]);

    $template = $business->roles()->where('template', RoleTemplates::TEMPLATE_OWNER)->firstOrFail();

    \Pest\Laravel\delete("/businesses/{$business->getKey()}/roles/{$template->getKey()}")
        ->assertSessionHasErrors('role');

    assertDatabaseHas('roles', ['id' => $template->getKey()]);
});

it('lists roles with their permissions', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    get("/businesses/{$business->getKey()}/roles")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Roles/Index')
            ->has('roles', 5)
            ->where('roles.0.template', 'owner')
            ->has('catalog'));
});

it('gives the manager template every catalog permission like the owner', function () {
    $catalog = array_keys(RoleTemplates::catalog());

    expect(RoleTemplates::templates()[RoleTemplates::TEMPLATE_MANAGER])->toBe($catalog)
        ->and(RoleTemplates::templates()[RoleTemplates::TEMPLATE_OWNER])->toBe($catalog);

    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    expect($business->roles()->where('template', RoleTemplates::TEMPLATE_MANAGER)->firstOrFail()
        ->permissions()->count())->toBe(count($catalog));
});

it('labels every catalog permission in Arabic and English under one sidebar group', function () {
    $catalog = array_keys(RoleTemplates::catalog());
    sort($catalog);

    $flatten = function (array $node, string $prefix = '') use (&$flatten): array {
        $keys = [];
        foreach ($node as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) {
                $keys = [...$keys, ...$flatten($value, $name)];
            } else {
                $keys[] = $name;
            }
        }

        return $keys;
    };

    foreach (['ar', 'en'] as $locale) {
        $file = require lang_path("{$locale}/roles.php");
        $labels = $flatten($file['permissions']);
        sort($labels);

        expect($labels)->toBe($catalog)
            ->and(array_keys($file['groups']))->toBe(array_keys(RoleTemplates::permissionGroups()))
            ->and($file['templates']['owner'])->not->toBeEmpty()
            ->and($file['templates']['manager'])->not->toBeEmpty();
    }

    $grouped = array_merge(...array_values(RoleTemplates::permissionGroups()));
    sort($grouped);

    expect($grouped)->toBe($catalog)
        ->and((require lang_path('ar/roles.php'))['templates'])->toMatchArray([
            'owner' => 'المالك',
            'manager' => 'المدير',
            'cashier' => 'الكاشير',
            'accountant' => 'المحاسب',
            'warehouse' => 'أمين المخزن',
        ]);
});

it('shares the current user permission names for sidebar gating', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    get("/businesses/{$business->getKey()}/roles")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('permissions', function ($permissions) {
                /** @var list<string> $names */
                $names = $permissions instanceof Collection
                    ? $permissions->values()->all()
                    : (is_array($permissions) ? array_values($permissions) : []);

                return in_array('roles.view', $names, true)
                    && in_array('sales.view', $names, true)
                    && count($names) === count(RoleTemplates::catalog());
            }));
});
