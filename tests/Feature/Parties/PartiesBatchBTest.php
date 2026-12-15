<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function partiesBatchBBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    actingAs($owner);

    return [$business, $owner];
}

it('exposes customer balance, credit limit and overdue on the index and card (Batch B)', function () {
    [$business] = partiesBatchBBusiness();

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل الرصيد',
        'email' => 'balance@example.com',
        'credit_limit' => '9000.0000',
        'opening_balance' => '1500.0000',
    ]);
    // Opening balance due at creation: backdate so it is overdue.
    $customer->forceFill(['created_at' => now()->subDays(40)])->save();

    get("/businesses/{$business->getKey()}/parties/customers")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Parties/Customers/Index')
            ->where('canManage', true)
            ->where('customers.data.0.balance', '1500.0000')
            ->where('customers.data.0.overdue', '1500.0000')
            ->where('customers.data.0.credit_limit', '9000.0000')
            ->where('customers.data.0.email', 'balance@example.com'));

    get("/businesses/{$business->getKey()}/parties/customers/{$customer->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Parties/Customers/Show')
            ->where('balance', '1500.0000')
            ->where('overdue', '1500.0000')
            ->where('aging.total_outstanding', '1500.0000')
            ->where('customer.email', 'balance@example.com')
            ->where('canManage', true));
});

it('exposes supplier balance, overdue due and last payment on the index and card (Batch B)', function () {
    [$business, $owner] = partiesBatchBBusiness();

    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'مورد الرصيد',
        'bank_account' => 'EG123456',
        'group_name' => 'كهرباء',
        'opening_balance' => '2000.0000',
    ]);
    $supplier->forceFill(['created_at' => now()->subDays(40)])->save();

    Payment::factory()->create([
        'business_id' => $business->getKey(),
        'payment_type' => Payment::TYPE_PAYMENT,
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '500.0000',
        'created_by' => $owner->getKey(),
    ]);

    get("/businesses/{$business->getKey()}/parties/suppliers")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Parties/Suppliers/Index')
            ->where('canManage', true)
            ->where('suppliers.data.0.balance', '1500.0000')
            ->where('suppliers.data.0.overdue', '1500.0000')
            ->where('suppliers.data.0.last_payment_at', now()->toDateString())
            ->where('suppliers.data.0.group_name', 'كهرباء'));

    get("/businesses/{$business->getKey()}/parties/suppliers/{$supplier->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Parties/Suppliers/Show')
            ->where('balance', '1500.0000')
            ->where('supplier.bank_account', 'EG123456')
            ->where('supplier.group_name', 'كهرباء')
            ->where('canManage', true));
});

it('stores the customer main email and supplier bank account/group (Batch B)', function () {
    [$business] = partiesBatchBBusiness();

    post("/businesses/{$business->getKey()}/parties/customers", [
        'name' => 'عميل بريد',
        'phone' => '01012345678',
        'email' => 'main@example.com',
        'opening_balance' => '0',
    ])->assertRedirect();

    $customer = Customer::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($customer->email)->toBe('main@example.com');

    put("/businesses/{$business->getKey()}/parties/customers/{$customer->getKey()}", [
        'name' => 'عميل بريد',
        'phone' => '01012345678',
        'email' => 'updated@example.com',
    ])->assertRedirect();
    expect($customer->fresh()->email)->toBe('updated@example.com');

    post("/businesses/{$business->getKey()}/parties/customers", [
        'name' => 'بريد خاطئ',
        'phone' => '01099999999',
        'email' => 'not-an-email',
    ])->assertSessionHasErrors('email');

    post("/businesses/{$business->getKey()}/parties/suppliers", [
        'name' => 'مورد بنك',
        'phone' => '01112345678',
        'bank_account' => 'EG987654',
        'group_name' => 'إنارة',
        'opening_balance' => '0',
    ])->assertRedirect();

    $supplier = Supplier::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($supplier->bank_account)->toBe('EG987654')
        ->and($supplier->group_name)->toBe('إنارة');

    put("/businesses/{$business->getKey()}/parties/suppliers/{$supplier->getKey()}", [
        'name' => 'مورد بنك',
        'phone' => '01112345678',
        'bank_account' => 'EG111111',
        'group_name' => 'كابلات',
    ])->assertRedirect();
    expect($supplier->fresh()->bank_account)->toBe('EG111111')
        ->and($supplier->fresh()->group_name)->toBe('كابلات');
});

it('searches, totals and paginates the aging report (Batch B)', function () {
    [$business] = partiesBatchBBusiness();

    foreach (range(1, 17) as $i) {
        Customer::factory()->create([
            'business_id' => $business->getKey(),
            'name' => 'عميل أعمار '.$i,
            'opening_balance' => '100.0000',
        ]);
    }
    Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل مميز',
        'opening_balance' => '700.0000',
    ]);

    get("/businesses/{$business->getKey()}/parties/customer/aging")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Statements/Aging')
            ->has('parties.data', 15)
            ->where('parties.total', 18)
            ->where('totals.total_outstanding', '2400.0000')
            ->has('parties.data.0.rows', 1)
            ->has('parties.data.0.party.id'));

    get("/businesses/{$business->getKey()}/parties/customer/aging?q=".urlencode('مميز'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('parties.data', 1)
            ->where('parties.data.0.party.name', 'عميل مميز')
            ->where('totals.total_outstanding', '700.0000'));

    get("/businesses/{$business->getKey()}/parties/customer/aging?as_of=2026-01-31")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('asOf', '2026-01-31'));
});
