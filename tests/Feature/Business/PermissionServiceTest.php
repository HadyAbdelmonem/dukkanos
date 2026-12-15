<?php

use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Models\Permission;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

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

    // F2.9: cash_accounts are real now, so the drawer test uses
    // real accounts (the F2.4 version used a test-only permission
    // and a fake id 1, which the new FK on member_roles forbids).
    // The catalog permission is the real cash_account.view.
    $branch = createBranch(['business_id' => $business->getKey()]);
    $drawer1 = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey()]);
    $drawer2 = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey()]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER, null, null, $drawer1->getKey());

    expect(permissionService()->userCan($cashier, $business, 'cash_account.view', null, null, $drawer1->getKey()))->toBeTrue()
        ->and(permissionService()->userCan($cashier, $business, 'cash_account.view', null, null, $drawer2->getKey()))->toBeFalse()
        ->and(permissionService()->userCan($cashier, $business, 'cash_account.view'))->toBeFalse();
});

it('restricts a branch-scoped manager to that branch’s cash accounts (F2.9)', function () {
    $owner = actingAsUser();
    $business = createBusinessFor($owner);

    $branch1 = createBranch(['business_id' => $business->getKey()]);
    $branch2 = createBranch(['business_id' => $business->getKey()]);
    $account1 = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch1->getKey()]);
    $account2 = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch2->getKey()]);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER, $branch1->getKey());

    expect(permissionService()->userCan($manager, $business, 'cash_account.view', $branch1->getKey(), null, $account1->getKey()))->toBeTrue()
        ->and(permissionService()->userCan($manager, $business, 'cash_account.view', $branch2->getKey(), null, $account2->getKey()))->toBeFalse()
        ->and(permissionService()->userCan($manager, $business, 'cash_account.view'))->toBeFalse();
});
