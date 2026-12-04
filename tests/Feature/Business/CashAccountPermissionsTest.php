<?php

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\Permission;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/** @return array{Business, CashAccount} */
function cashSetup(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey()]);

    return [$business, $account];
}

it('grants the cash permissions to the documented templates', function () {
    $templates = RoleTemplates::templates();

    $manager = $templates[RoleTemplates::TEMPLATE_MANAGER];
    $cashier = $templates[RoleTemplates::TEMPLATE_CASHIER];
    $accountant = $templates[RoleTemplates::TEMPLATE_ACCOUNTANT];
    $warehouse = $templates[RoleTemplates::TEMPLATE_WAREHOUSE];

    expect($manager)
        ->toContain('cash_account.view', 'cash_account.view_balances', 'cash_account.view_ledger', 'cash_account.transfer', 'cash_account.approve_transfer')
        ->and(array_intersect(['cash_account.reverse_payment', 'cash_account.reconcile'], $manager))->toBe([])
        // F12.11: the manager runs and pauses backups too.
        ->and($manager)->toContain('backup.view', 'backup.manage')
        ->and($cashier)
        ->toContain('cash_account.view', 'cash_account.view_balances', 'cash_account.create_receipt', 'cash_account.create_payment')
        ->and(array_intersect(['cash_account.view_ledger', 'cash_account.transfer', 'cash_account.approve_transfer'], $cashier))->toBe([])
        ->and($accountant)
        ->toContain('cash_account.view', 'cash_account.view_balances', 'cash_account.view_ledger', 'cash_account.reverse_payment', 'cash_account.reconcile')
        ->and(array_intersect(['cash_account.create_receipt', 'cash_account.transfer'], $accountant))->toBe([])
        ->and(array_intersect(['cash_account.view', 'cash_account.view_balances'], $warehouse))->toBe([]);
});

it('lets a manager view the ledger but not a cashier', function () {
    [$business, $account] = cashSetup();

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);
    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER, cashAccountId: $account->getKey());

    expect(permissionService()->userCan($manager, $business, 'cash_account.view_ledger', $account->branch_id, null, $account->getKey()))->toBeTrue()
        ->and(permissionService()->userCan($cashier, $business, 'cash_account.view_ledger', $account->branch_id, null, $account->getKey()))->toBeFalse();
});

it('backfills the new permissions for existing businesses (migration 000019)', function () {
    [$business] = cashSetup();

    $permissionIds = Permission::query()
        ->whereIn('name', ['cash_account.view', 'cash_account.approve_transfer', 'backup.manage'])
        ->pluck('id');

    expect($permissionIds)->toHaveCount(3);

    foreach (RoleTemplates::templates() as $template => $permissions) {
        $role = $business->roles()->where('template', $template)->firstOrFail();

        foreach ($permissions as $name) {
            if (! in_array($name, ['cash_account.view', 'cash_account.approve_transfer', 'backup.manage'], true)) {
                continue;
            }

            expect($role->permissions()->where('name', $name)->exists())->toBeTrue();
        }
    }

    // And the member_roles FK exists now.
    expect(Schema::hasColumn('member_roles', 'cash_account_id'))->toBeTrue();
});
