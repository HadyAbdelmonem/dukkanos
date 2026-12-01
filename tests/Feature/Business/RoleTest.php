<?php

use App\Modules\Business\Models\Role;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;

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

it('lets a manager view roles but not manage them', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    actingAs($manager);

    get("/businesses/{$business->getKey()}/roles")->assertOk();

    post("/businesses/{$business->getKey()}/roles", [
        'name' => 'Nope',
        'permissions' => ['business.view'],
    ])->assertForbidden();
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
