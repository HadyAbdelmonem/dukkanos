<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Business\Actions\CreateCashAccountAction;
use App\Modules\Business\Actions\UpdateCashAccountAction;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

/** @return array<string, string> */
function cashAccountPayload(): array
{
    return [
        'name_ar' => 'صندوق الفرع',
        'name_en' => 'Branch Cashbox',
        'type' => 'cashbox',
        'currency' => 'EGP',
    ];
}

it('creates a cash account of every type with its policies and assigned users', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);
    actingAs($owner);

    foreach (CashAccount::TYPES as $type) {
        post("/businesses/{$business->getKey()}/cash-accounts", [
            ...cashAccountPayload(),
            'type' => $type,
            'name_ar' => 'حساب '.$type,
            'name_en' => 'Account '.$type,
            'reconciliation_policy' => 'statement',
            'overdraft_allowed' => true,
            'allowed_methods' => ['cash', 'instapay'],
            'assigned_user_ids' => [$owner->getKey()],
        ])->assertRedirect();
    }

    $accounts = CashAccount::query()->where('business_id', $business->getKey())->get();

    expect($accounts)->toHaveCount(7)
        ->and($accounts->firstWhere('type', 'instapay')->reconciliation_policy)->toBe('statement')
        ->and($accounts->firstWhere('type', 'instapay')->overdraft_allowed)->toBeTrue()
        ->and($accounts->firstWhere('type', 'instapay')->allowed_methods)->toBe(['cash', 'instapay'])
        ->and($accounts->firstWhere('type', 'instapay')->assignedUsers()->count())->toBe(1);
});

it('refuses a full card number as the masked identifier', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(CreateCashAccountAction::class)($business, [
        ...cashAccountPayload(),
        'masked_identifier' => '4111111111111111',
    ], [], $owner);
})->throws(ValidationException::class);

it('refuses a foreign branch and a non-member assigned user', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    $foreignBranch = createBranch(['business_id' => $other->getKey()]);

    app(CreateCashAccountAction::class)($business, [
        ...cashAccountPayload(),
        'branch_id' => $foreignBranch->getKey(),
    ], [], $owner);
})->throws(ValidationException::class);

it('refuses a non-member assigned user', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $stranger = createUser();

    app(CreateCashAccountAction::class)($business, cashAccountPayload(), [$stranger->getKey()], $owner);
})->throws(ValidationException::class);

it('does not re-seed the first account', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    expect(CashAccount::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses to change type or branch once an opening balance exists, and allows it before', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $otherBranch = createBranch(['business_id' => $business->getKey()]);

    $fresh = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'opening_balance' => '0.0000',
    ]);

    $updated = app(UpdateCashAccountAction::class)($business, $fresh, [
        'type' => 'bank',
        'branch_id' => $otherBranch->getKey(),
    ], null, $owner);

    expect($updated->type)->toBe('bank')
        ->and($updated->branch_id)->toBe($otherBranch->getKey());

    $withBalance = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'opening_balance' => '500.0000',
    ]);

    app(UpdateCashAccountAction::class)($business, $withBalance, ['type' => 'bank'], null, $owner);
})->throws(ValidationException::class);

it('refuses to change the branch once an opening balance exists', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $otherBranch = createBranch(['business_id' => $business->getKey()]);

    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'opening_balance' => '500.0000',
    ]);

    app(UpdateCashAccountAction::class)($business, $account, ['branch_id' => $otherBranch->getKey()], null, $owner);
})->throws(ValidationException::class);

it('freezes, unfreezes and archives an account, audited, and refuses an invalid transition', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    actingAs($owner);

    $account = CashAccount::factory()->create(['business_id' => $business->getKey()]);

    post("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/status", ['status' => 'frozen'])
        ->assertRedirect();
    expect($account->fresh()->status)->toBe('frozen');

    post("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/status", ['status' => 'active'])
        ->assertRedirect();
    expect($account->fresh()->status)->toBe('active');

    post("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/status", ['status' => 'archived'])
        ->assertRedirect();
    expect($account->fresh()->status)->toBe('archived');

    // Archived -> frozen is not a valid transition.
    post("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/status", ['status' => 'frozen'])
        ->assertSessionHasErrors('status');

    expect(AuditLog::query()
        ->where('action', 'cash_account.status_changed')
        ->where('business_id', $business->getKey())
        ->count())->toBe(3);
});

it('keeps an archived account visible in the index', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    actingAs($owner);

    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'status' => 'archived']);

    get("/businesses/{$business->getKey()}/cash-accounts")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('accounts.data', 1)
            ->where('accounts.data.0.status', 'archived'));
});

it('forbids a cashier from creating or editing an account', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $account = CashAccount::factory()->create(['business_id' => $business->getKey()]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/cash-accounts/create")->assertForbidden();
    post("/businesses/{$business->getKey()}/cash-accounts", cashAccountPayload())->assertForbidden();
    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/edit")->assertForbidden();
    put("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}", ['name_ar' => 'X'])->assertForbidden();
});

it('404s a foreign business account', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $account = CashAccount::factory()->create(['business_id' => $business->getKey()]);

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get("/businesses/{$other->getKey()}/cash-accounts/{$account->getKey()}")->assertNotFound();
    put("/businesses/{$other->getKey()}/cash-accounts/{$account->getKey()}", ['name_ar' => 'X'])->assertNotFound();
});
