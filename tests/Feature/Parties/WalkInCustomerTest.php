<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Actions\CreateBusinessAction;
use App\Modules\Parties\Actions\EnsureWalkInCustomerAction;
use App\Modules\Parties\Actions\UpdateCustomerAction;
use App\Modules\Parties\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

it('creates exactly one walk-in customer per business, idempotently', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    $first = app(EnsureWalkInCustomerAction::class)($business);
    $second = app(EnsureWalkInCustomerAction::class)($business);

    expect($first->getKey())->toBe($second->getKey())
        ->and(Customer::query()->where('business_id', $business->getKey())->where('is_walk_in', true)->count())->toBe(1)
        ->and($first->code)->toBe('WALK-IN')
        ->and($first->name)->toBe('عميل نقدي')
        ->and($first->phone)->toBeNull()
        ->and($first->credit_limit)->toBe('0.0000')
        ->and($first->payment_terms_days)->toBe(0)
        ->and($first->opening_balance)->toBe('0.0000')
        ->and($first->status)->toBe(Customer::STATUS_ACTIVE);
});

it('creates the walk-in customer when a business is created through the action', function () {
    $owner = actingAsOwner();

    $business = app(CreateBusinessAction::class)($owner, ['name' => 'New Shop', 'activity_preset' => 'electrical']);

    $walkIn = Customer::query()->where('business_id', $business->getKey())->where('is_walk_in', true)->firstOrFail();

    expect($walkIn->code)->toBe('WALK-IN');
});

it('never creates a walk-in customer through the customers store', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    actingAs($owner);

    post("/businesses/{$business->getKey()}/parties/customers", [
        'name' => 'Sneaky',
        'phone' => '01012345678',
        'is_walk_in' => true,
    ])->assertRedirect();

    $customer = Customer::query()->where('business_id', $business->getKey())->where('name', 'Sneaky')->firstOrFail();

    expect($customer->is_walk_in)->toBeFalse();
});

it('refuses to edit the walk-in customer on the page, the endpoint and the action', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $walkIn = app(EnsureWalkInCustomerAction::class)($business);
    actingAs($owner);

    get("/businesses/{$business->getKey()}/parties/customers/{$walkIn->getKey()}/edit")->assertForbidden();

    put("/businesses/{$business->getKey()}/parties/customers/{$walkIn->getKey()}", [
        'name' => 'Renamed',
    ])->assertForbidden();

    app(UpdateCustomerAction::class)($business, $walkIn, ['name' => 'Renamed'], [], [], $owner);
})->throws(ValidationException::class);

it('has no opening journal', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $walkIn = app(EnsureWalkInCustomerAction::class)($business);

    expect(JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'customer_opening')
        ->where('source_id', $walkIn->getKey())
        ->count())->toBe(0);
});

it('shows the walk-in customer in the index with its badge, and 404s it for a foreign business', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $walkIn = app(EnsureWalkInCustomerAction::class)($business);
    actingAs($owner);

    get("/businesses/{$business->getKey()}/parties/customers")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('customers.data', 1)
            ->where('customers.data.0.code', 'WALK-IN')
            ->where('customers.data.0.is_walk_in', true));

    get("/businesses/{$business->getKey()}/parties/customers/{$walkIn->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('customer.is_walk_in', true));

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get("/businesses/{$business->getKey()}/parties/customers/{$walkIn->getKey()}")->assertNotFound();
});
