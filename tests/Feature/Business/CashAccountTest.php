<?php

use App\Models\AuditLog;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Models\Permission;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{Business, CashAccount, CashAccount} */
function twoDrawers(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $drawer1 = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey(), 'name_ar' => 'الدرج الأول', 'name_en' => 'Drawer 1']);
    $drawer2 = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey(), 'name_ar' => 'الدرج الثاني', 'name_en' => 'Drawer 2']);

    return [$business, $drawer1, $drawer2];
}

it('lists only the drawers a cashier may view (E2.5/E2.6)', function () {
    [$business, $drawer1] = twoDrawers();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER, cashAccountId: $drawer1->getKey());
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/cash-accounts")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/CashAccounts/Index')
            ->where('accounts.data', fn ($rows) => count($rows) === 1 && $rows[0]['id'] === $drawer1->getKey())
            // sqlite returns the decimal as int 0, MySQL as the
            // string "0.0000" — compare numerically. (F9.1 renamed
            // the old `balance` field — it held the opening balance
            // — to `expected_balance`, the real balance.)
            ->where('accounts.data.0.expected_balance', fn ($value) => (float) $value === 0.0));
});

it('denies a cashier the other drawer’s detail and hides its balance (E2.6)', function () {
    [$business, $drawer1, $drawer2] = twoDrawers();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER, cashAccountId: $drawer1->getKey());
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/cash-accounts/{$drawer1->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/CashAccounts/Show')
            ->where('account.balance', fn ($value) => (float) $value === 0.0)
            ->where('canViewLedger', false));

    get("/businesses/{$business->getKey()}/cash-accounts/{$drawer2->getKey()}")
        ->assertForbidden();
});

it('hides the balance from a role with view but no view_balances', function () {
    [$business, $drawer1] = twoDrawers();

    $role = $business->roles()->create([
        'name' => 'Viewer',
        'template' => RoleTemplates::TEMPLATE_CUSTOM,
    ]);
    $role->permissions()->attach(
        Permission::query()->where('name', 'cash_account.view')->firstOrFail()->getKey()
    );

    $viewer = createUser();
    $member = BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $viewer->getKey(),
        'status' => BusinessMember::STATUS_ACTIVE,
        'invited_at' => now(),
        'joined_at' => now(),
    ]);
    MemberRole::create([
        'business_member_id' => $member->getKey(),
        'role_id' => $role->getKey(),
    ]);
    actingAs($viewer);

    get("/businesses/{$business->getKey()}/cash-accounts/{$drawer1->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account.balance', null)
            ->where('canViewBalances', false));
});

it('404s a cross-tenant account (E2.3)', function () {
    [$business, $drawer1] = twoDrawers();
    $otherBusiness = createBusinessFor(createUser());
    $foreign = CashAccount::factory()->create(['business_id' => $otherBusiness->getKey()]);

    get("/businesses/{$business->getKey()}/cash-accounts/{$foreign->getKey()}")
        ->assertNotFound();
});

it('seeds the first account from the wizard cashbox name (migration 000020)', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $business->settings()->update(['first_cashbox_name' => 'خزنة الفيوم']);

    CashAccount::query()->delete();

    $migration = require database_path('migrations/2026_12_01_000020_seed_first_cash_account_from_wizard.php');
    $migration->up();

    $account = CashAccount::query()->where('business_id', $business->getKey())->firstOrFail();

    expect($account->name_ar)->toBe('خزنة الفيوم')
        ->and($account->type)->toBe('cashbox')
        ->and($account->status)->toBe('active')
        ->and($account->currency)->toBe('EGP');

    // Re-running skips businesses that already have an account.
    $migration->up();

    expect(CashAccount::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('invites a member with a cash-account scope', function () {
    [$business, $drawer1] = twoDrawers();
    $invited = createUser();

    post("/businesses/{$business->getKey()}/members", [
        'email' => $invited->email,
        'role_id' => $business->roles()->where('template', RoleTemplates::TEMPLATE_CASHIER)->firstOrFail()->getKey(),
        'cash_account_id' => $drawer1->getKey(),
    ])->assertRedirect();

    // Phase 19: the invite is a token invitation carrying the
    // cash-account scope; the membership (with that scope) is
    // created only when the invitee accepts.
    $invitation = BusinessInvitation::query()
        ->where('business_id', $business->getKey())
        ->where('email', $invited->email)
        ->firstOrFail();

    expect($invitation->cash_account_id)->toBe($drawer1->getKey())
        ->and(BusinessMember::query()->where('user_id', $invited->getKey())->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'members.invited')->where('business_id', $business->getKey())->exists())->toBeTrue();
});

it('refuses an invite scoped to a foreign cash account', function () {
    [$business] = twoDrawers();
    $otherBusiness = createBusinessFor(createUser());
    $foreign = CashAccount::factory()->create(['business_id' => $otherBusiness->getKey()]);

    post("/businesses/{$business->getKey()}/members", [
        'email' => createUser()->email,
        'role_id' => $business->roles()->where('template', RoleTemplates::TEMPLATE_CASHIER)->firstOrFail()->getKey(),
        'cash_account_id' => $foreign->getKey(),
    ])->assertSessionHasErrors('cash_account_id');
});
