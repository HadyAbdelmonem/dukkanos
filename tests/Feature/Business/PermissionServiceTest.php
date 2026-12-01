<?php

use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Models\Permission;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function permissionService(): PermissionService
{
    return app(PermissionService::class);
}

it('grants the owner template every catalog permission', function () {
    $owner = actingAsUser();
    $business = createBusinessFor($owner);

    foreach (array_keys(RoleTemplates::catalog()) as $permission) {
        expect(permissionService()->userCan($owner, $business, $permission))->toBeTrue($permission);
    }
});

it('grants each template exactly its documented permission set', function () {
    $owner = actingAsUser();
    $business = createBusinessFor($owner);

    $expected = RoleTemplates::templates();

    foreach ($expected as $template => $permissions) {
        $member = createUser();
        addMemberWithRole($member, $business, $template);

        foreach (array_keys(RoleTemplates::catalog()) as $permission) {
            expect(permissionService()->userCan($member, $business, $permission))
                ->toBe(in_array($permission, $permissions, true), "$template / $permission");
        }
    }
});

it('grants a custom role only its chosen permissions', function () {
    $owner = actingAsUser();
    $business = createBusinessFor($owner);
    $member = createUser();

    $role = $business->roles()->create([
        'name' => 'Stock Clerk',
        'template' => RoleTemplates::TEMPLATE_CUSTOM,
    ]);
    $role->permissions()->sync(
        Permission::query()
            ->whereIn('name', ['business.view', 'branch.view'])
            ->pluck('id'),
    );

    $memberRow = BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $member->getKey(),
        'status' => BusinessMember::STATUS_ACTIVE,
        'joined_at' => now(),
    ]);
    MemberRole::create([
        'business_member_id' => $memberRow->getKey(),
        'role_id' => $role->getKey(),
    ]);

    expect(permissionService()->userCan($member, $business, 'business.view'))->toBeTrue()
        ->and(permissionService()->userCan($member, $business, 'branch.view'))->toBeTrue()
        ->and(permissionService()->userCan($member, $business, 'business.update'))->toBeFalse()
        ->and(permissionService()->userCan($member, $business, 'members.invite'))->toBeFalse();
});

it('denies non-members and members of another business', function () {
    $owner = actingAsUser();
    $business = createBusinessFor($owner);

    $stranger = createUser();
    $otherBusiness = createBusinessFor(createUser());

    expect(permissionService()->userCan($stranger, $business, 'business.view'))->toBeFalse()
        ->and(permissionService()->userCan($owner, $otherBusiness, 'business.view'))->toBeFalse();
});

it('denies invited and suspended members', function () {
    $owner = actingAsUser();
    $business = createBusinessFor($owner);

    foreach ([BusinessMember::STATUS_INVITED, BusinessMember::STATUS_SUSPENDED, BusinessMember::STATUS_DECLINED] as $status) {
        $member = createUser();

        BusinessMember::create([
            'business_id' => $business->getKey(),
            'user_id' => $member->getKey(),
            'status' => $status,
            'invited_at' => now(),
        ]);

        expect(permissionService()->userCan($member, $business, 'business.view'))->toBeFalse($status);
    }
});

it('denies unknown permission names', function () {
    $owner = actingAsUser();
    $business = createBusinessFor($owner);

    expect(permissionService()->userCan($owner, $business, 'does.not.exist'))->toBeFalse();
});

it('scopes branch permissions by branch', function () {
    $owner = actingAsUser();
    $business = createBusinessFor($owner);
    $branch1 = createBranch(['business_id' => $business->getKey()]);
    $branch2 = createBranch(['business_id' => $business->getKey()]);

    $member = createUser();
    addMemberWithRole($member, $business, RoleTemplates::TEMPLATE_CASHIER, $branch1->getKey());

    // Branch-scoped assignment: passes for its own branch only.
    expect(permissionService()->userCan($member, $business, 'branch.view', $branch1->getKey()))->toBeTrue()
        ->and(permissionService()->userCan($member, $business, 'branch.view', $branch2->getKey()))->toBeFalse()
        // ...and never for a business-level check (no branch given).
        ->and(permissionService()->userCan($member, $business, 'branch.view'))->toBeFalse();

    // Tenant-scoped permissions ignore the branch assignment.
    expect(permissionService()->userCan($member, $business, 'business.view'))->toBeTrue();

    // An unscoped assignment covers every branch.
    $member2 = createUser();
    addMemberWithRole($member2, $business, RoleTemplates::TEMPLATE_CASHIER);

    expect(permissionService()->userCan($member2, $business, 'branch.view', $branch1->getKey()))->toBeTrue()
        ->and(permissionService()->userCan($member2, $business, 'branch.view', $branch2->getKey()))->toBeTrue()
        ->and(permissionService()->userCan($member2, $business, 'branch.view'))->toBeTrue();
});

it('scopes warehouse assignments by warehouse id (mechanism)', function () {
    $owner = actingAsUser();
    $business = createBusinessFor($owner);

    // No warehouse-scoped permission exists in the catalog yet (F6),
    // and no warehouses table either — so this test seeds a
    // test-only warehouse-scoped permission and proves the dispatch
    // matches on the warehouse id alone.
    $permission = Permission::create([
        'name' => 'test.warehouse_scope',
        'scope' => 'warehouse',
        'description' => 'Test-only warehouse-scoped permission.',
    ]);

    $role = $business->roles()->where('template', RoleTemplates::TEMPLATE_WAREHOUSE)->firstOrFail();
    $role->permissions()->attach($permission->getKey());

    $member = createUser();
    addMemberWithRole($member, $business, RoleTemplates::TEMPLATE_WAREHOUSE, null, 7);

    expect(permissionService()->userCan($member, $business, 'test.warehouse_scope', null, 7))->toBeTrue()
        ->and(permissionService()->userCan($member, $business, 'test.warehouse_scope', null, 8))->toBeFalse()
        ->and(permissionService()->userCan($member, $business, 'test.warehouse_scope'))->toBeFalse();

    $member2 = createUser();
    addMemberWithRole($member2, $business, RoleTemplates::TEMPLATE_WAREHOUSE);

    expect(permissionService()->userCan($member2, $business, 'test.warehouse_scope', null, 8))->toBeTrue();
});

it('scopes cash-account assignments by drawer (E2.5 drawer test)', function () {
    $owner = actingAsUser();
    $business = createBusinessFor($owner);

    // No cash-account-scoped permission exists in the catalog yet
    // (Phase 5 / F2.9), and no cash_accounts table either — so this
    // test seeds a test-only cash-account-scoped permission and
    // proves the drawer rule: a cashier assigned to drawer 1 cannot
    // use drawer 2.
    $permission = Permission::create([
        'name' => 'test.cash_account_scope',
        'scope' => 'cash_account',
        'description' => 'Test-only cash-account-scoped permission.',
    ]);

    $role = $business->roles()->where('template', RoleTemplates::TEMPLATE_CASHIER)->firstOrFail();
    $role->permissions()->attach($permission->getKey());

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER, null, null, 1);

    expect(permissionService()->userCan($cashier, $business, 'test.cash_account_scope', null, null, 1))->toBeTrue()
        ->and(permissionService()->userCan($cashier, $business, 'test.cash_account_scope', null, null, 2))->toBeFalse()
        ->and(permissionService()->userCan($cashier, $business, 'test.cash_account_scope'))->toBeFalse();
});
