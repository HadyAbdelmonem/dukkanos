<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Business\Actions\CreateBusinessAction;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Payments\Actions\CreatePaymentMethodAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Actions\UpdatePaymentMethodAction;
use App\Modules\Payments\Models\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

it('seeds exactly eight default methods per business, idempotently', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    expect(app(SeedDefaultPaymentMethodsAction::class)($business))->toBe(8)
        ->and(app(SeedDefaultPaymentMethodsAction::class)($business))->toBe(0)
        ->and(PaymentMethod::query()->where('business_id', $business->getKey())->count())->toBe(8)
        ->and(PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'instapay')->firstOrFail()->is_manual_entry)->toBeTrue()
        ->and(PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'instapay')->firstOrFail()->requires_reference)->toBeTrue()
        ->and(PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'customer_credit')->firstOrFail()->split_eligible)->toBeFalse();
});

it('seeds the defaults when a business is created through the action', function () {
    $owner = actingAsOwner();

    $business = app(CreateBusinessAction::class)($owner, ['name' => 'New Shop', 'activity_preset' => 'electrical']);

    expect(PaymentMethod::query()->where('business_id', $business->getKey())->count())->toBe(8);
});

it('creates a custom method with its routing', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey()]);
    $otherAccount = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey()]);
    actingAs($owner);

    post("/businesses/{$business->getKey()}/payment-methods", [
        'code' => 'meza',
        'name_ar' => 'ميزة',
        'name_en' => 'Meeza',
        'allowed_transaction_types' => ['sale', 'receipt'],
        'default_account_id' => $account->getKey(),
        'allowed_account_ids' => [$account->getKey(), $otherAccount->getKey()],
        'requires_reference' => true,
        'split_eligible' => true,
        'branch_ids' => [$branch->getKey()],
    ])->assertRedirect();

    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'meza')->firstOrFail();

    expect($method->default_account_id)->toBe($account->getKey())
        ->and($method->allowedAccounts()->count())->toBe(2)
        ->and($method->branch_ids)->toBe([$branch->getKey()])
        ->and($method->requires_reference)->toBeTrue();
});

it('refuses a duplicate code', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    app(CreatePaymentMethodAction::class)($business, [
        'code' => 'cash',
        'name_ar' => 'نقدي آخر',
        'name_en' => 'Other Cash',
    ], [], $owner);
})->throws(ValidationException::class);

it('refuses a foreign default account and a default outside the allowed list', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    $foreign = CashAccount::factory()->create(['business_id' => $other->getKey()]);

    app(CreatePaymentMethodAction::class)($business, [
        'code' => 'custom',
        'name_ar' => 'مخصص',
        'name_en' => 'Custom',
        'default_account_id' => $foreign->getKey(),
    ], [], $owner);
})->throws(ValidationException::class);

it('refuses a default account outside the allowed list', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey()]);
    $otherAccount = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey()]);

    app(CreatePaymentMethodAction::class)($business, [
        'code' => 'custom',
        'name_ar' => 'مخصص',
        'name_en' => 'Custom',
        'default_account_id' => $otherAccount->getKey(),
    ], [$account->getKey()], $owner);
})->throws(ValidationException::class);

it('refuses a foreign branch id', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    $foreignBranch = createBranch(['business_id' => $other->getKey()]);

    app(CreatePaymentMethodAction::class)($business, [
        'code' => 'custom',
        'name_ar' => 'مخصص',
        'name_en' => 'Custom',
        'branch_ids' => [$foreignBranch->getKey()],
    ], [], $owner);
})->throws(ValidationException::class);

it('refuses an unknown method code in a cash account allowed_methods', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    post("/businesses/{$business->getKey()}/cash-accounts", [
        'name_ar' => 'صندوق',
        'name_en' => 'Cashbox',
        'type' => 'cashbox',
        'currency' => 'EGP',
        'allowed_methods' => ['cash', 'no_such_method'],
    ])->assertSessionHasErrors('allowed_methods');
});

it('keeps the code immutable on update', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();

    $updated = app(UpdatePaymentMethodAction::class)($business, $method, [
        'code' => 'renamed',
        'name_ar' => 'نقدي محدث',
    ], null, $owner);

    expect($updated->code)->toBe('cash')
        ->and($updated->name_ar)->toBe('نقدي محدث');
});

it('deactivates a method, audited, and keeps it visible', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cheque')->firstOrFail();
    actingAs($owner);

    post("/businesses/{$business->getKey()}/payment-methods/{$method->getKey()}/active", ['is_active' => false])
        ->assertRedirect();

    expect($method->fresh()->is_active)->toBeFalse()
        ->and(AuditLog::query()
            ->where('action', 'payment_method.status_changed')
            ->where('business_id', $business->getKey())
            ->count())->toBe(1);

    get("/businesses/{$business->getKey()}/payment-methods")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('methods.data', 8));
});

it('forbids a cashier from the settings pages', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/payment-methods")->assertForbidden();
    get("/businesses/{$business->getKey()}/payment-methods/create")->assertForbidden();
    post("/businesses/{$business->getKey()}/payment-methods", [
        'code' => 'x', 'name_ar' => 'x', 'name_en' => 'x',
    ])->assertForbidden();
    get("/businesses/{$business->getKey()}/payment-methods/{$method->getKey()}/edit")->assertForbidden();
    put("/businesses/{$business->getKey()}/payment-methods/{$method->getKey()}", ['name_ar' => 'X'])->assertForbidden();
});

it('404s a foreign business method', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get("/businesses/{$other->getKey()}/payment-methods/{$method->getKey()}/edit")->assertNotFound();
    put("/businesses/{$other->getKey()}/payment-methods/{$method->getKey()}", ['name_ar' => 'X'])->assertNotFound();
});
