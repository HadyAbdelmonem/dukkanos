<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerGroup;
use App\Modules\Parties\Support\EgyptianPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function customersBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner];
}

function customersUrl(int $businessId): string
{
    return "/businesses/{$businessId}/parties/customers";
}

/** @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function customerPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Ahmed Mohamed',
        'phone' => '01012345678',
        'tax_id' => '123456789',
        'credit_limit' => '5000.0000',
        'payment_terms_days' => 30,
        'status' => 'active',
        'notes' => 'Wholesale buyer',
        'opening_balance' => '0',
        'tags' => ['wholesale'],
        'contacts' => [
            ['name' => 'Sara Ahmed', 'role' => 'Accountant', 'phone' => '01123456789', 'email' => null, 'is_primary' => true],
        ],
        'addresses' => [
            ['label' => 'shop', 'governorate' => 'Fayoum', 'city' => 'Fayoum', 'address' => 'Main street 12', 'is_default' => true],
        ],
    ], $overrides);
}

it('normalizes an Egyptian phone on creation', function () {
    [$business, $owner] = customersBusiness();
    actingAs($owner);

    $response = post(customersUrl($business->getKey()), customerPayload());

    $response->assertRedirect();

    $customer = Customer::query()->where('business_id', $business->getKey())->firstOrFail();

    expect($customer->phone)->toBe('+201012345678')
        ->and($customer->code)->toBe('CUS-0001')
        ->and($customer->contacts)->toHaveCount(1)
        ->and($customer->contacts->first()->phone)->toBe('+201123456789')
        ->and($customer->addresses)->toHaveCount(1);
});

it('defaults a new customer to 7 credit days, keeps an explicit 0, and follows the business setting (F9.6 patch)', function () {
    [$business, $owner] = customersBusiness();
    actingAs($owner);

    // No terms given: the 7-day business default.
    $noTerms = customerPayload(['name' => 'No Terms', 'phone' => '01011111111']);
    unset($noTerms['payment_terms_days']);
    post(customersUrl($business->getKey()), $noTerms)->assertRedirect();
    expect(Customer::query()->where('business_id', $business->getKey())->where('name', 'No Terms')->firstOrFail()->payment_terms_days)->toBe(7);

    // An explicit 0 stays 0 (cash terms) — only a missing value defaults.
    post(customersUrl($business->getKey()), customerPayload(['name' => 'Cash Terms', 'phone' => '01022222222', 'payment_terms_days' => 0]))->assertRedirect();
    expect(Customer::query()->where('business_id', $business->getKey())->where('name', 'Cash Terms')->firstOrFail()->payment_terms_days)->toBe(0);

    // The setting moves the default for the next customer.
    $business->settings()->update(['default_payment_terms_days' => 14]);
    $fourteen = customerPayload(['name' => 'Fourteen Days', 'phone' => '01033333333']);
    unset($fourteen['payment_terms_days']);
    post(customersUrl($business->getKey()), $fourteen)->assertRedirect();
    expect(Customer::query()->where('business_id', $business->getKey())->where('name', 'Fourteen Days')->firstOrFail()->payment_terms_days)->toBe(14);
});

it('refuses an invalid phone and a duplicate phone in the same business', function () {
    [$business, $owner] = customersBusiness();
    actingAs($owner);

    post(customersUrl($business->getKey()), customerPayload(['phone' => '12345']))
        ->assertSessionHasErrors('phone');

    post(customersUrl($business->getKey()), customerPayload())
        ->assertRedirect();

    post(customersUrl($business->getKey()), customerPayload(['name' => 'Another Name']))
        ->assertSessionHasErrors('phone');

    expect(Customer::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('allows the same phone in another business', function () {
    [$business, $owner] = customersBusiness();
    actingAs($owner);

    post(customersUrl($business->getKey()), customerPayload())->assertRedirect();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    app(SeedDefaultChartOfAccountsAction::class)($other, $otherOwner);
    app(SeedDefaultAccountMappingsAction::class)($other, $otherOwner);
    actingAs($otherOwner);

    post(customersUrl($other->getKey()), customerPayload())->assertRedirect();

    expect(Customer::query()->where('business_id', $other->getKey())->count())->toBe(1);
});

it('posts a receivable journal for a non-zero opening balance and none for zero', function () {
    [$business, $owner] = customersBusiness();
    actingAs($owner);

    post(customersUrl($business->getKey()), customerPayload(['opening_balance' => '2500.0000']))
        ->assertRedirect();

    $customer = Customer::query()->where('business_id', $business->getKey())->firstOrFail();
    $entry = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'customer_opening')
        ->where('source_id', $customer->getKey())
        ->firstOrFail();

    expect($entry->document_number)->toBe('COB-CUS-0001')
        ->and($entry->status)->toBe('posted')
        ->and($entry->lines->firstWhere('debit', '2500.0000')->account->code)->toBe('1210')
        ->and($entry->lines->firstWhere('credit', '2500.0000')->account->code)->toBe('3300');

    post(customersUrl($business->getKey()), customerPayload(['name' => 'Second', 'phone' => '01512345678']))
        ->assertRedirect();

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('refuses a foreign group and a foreign price list', function () {
    [$business, $owner] = customersBusiness();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    $foreignGroup = CustomerGroup::factory()->create(['business_id' => $other->getKey()]);
    actingAs($owner);

    post(customersUrl($business->getKey()), customerPayload(['group_id' => $foreignGroup->getKey()]))
        ->assertSessionHasErrors('group_id');

    $foreignList = PriceList::factory()->create(['business_id' => $other->getKey()]);
    post(customersUrl($business->getKey()), customerPayload(['default_price_list_id' => $foreignList->getKey()]))
        ->assertSessionHasErrors('default_price_list_id');

    expect(Customer::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses two primary contacts and two default addresses', function () {
    [$business, $owner] = customersBusiness();
    actingAs($owner);

    post(customersUrl($business->getKey()), customerPayload([
        'contacts' => [
            ['name' => 'A', 'phone' => '01011111111', 'is_primary' => true],
            ['name' => 'B', 'phone' => '01022222222', 'is_primary' => true],
        ],
    ]))->assertSessionHasErrors('contacts');

    post(customersUrl($business->getKey()), customerPayload([
        'addresses' => [
            ['label' => 'a', 'is_default' => true],
            ['label' => 'b', 'is_default' => true],
        ],
    ]))->assertSessionHasErrors('addresses');

    expect(Customer::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('updates a customer but never its code or opening balance', function () {
    [$business, $owner] = customersBusiness();
    actingAs($owner);

    post(customersUrl($business->getKey()), customerPayload(['opening_balance' => '1000.0000']))
        ->assertRedirect();

    $customer = Customer::query()->where('business_id', $business->getKey())->firstOrFail();

    put(customersUrl($business->getKey()).'/'.$customer->getKey(), customerPayload([
        'name' => 'Renamed',
        'phone' => '01099999999',
        'opening_balance' => '9999.0000',
        'contacts' => [],
        'addresses' => [],
    ]))->assertRedirect();

    $customer->refresh();

    expect($customer->name)->toBe('Renamed')
        ->and($customer->phone)->toBe('+201099999999')
        ->and($customer->code)->toBe('CUS-0001')
        ->and($customer->opening_balance)->toBe('1000.0000')
        ->and($customer->contacts)->toHaveCount(0);
});

it('forbids a cashier and 404s a foreign business', function () {
    [$business, $owner] = customersBusiness();

    $customer = app(CreateCustomerAction::class)(
        $business, customerPayload(), [], [], $owner,
    );

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get(customersUrl($business->getKey()))->assertForbidden();
    post(customersUrl($business->getKey()), customerPayload())->assertForbidden();
    get(customersUrl($business->getKey()).'/'.$customer->getKey())->assertForbidden();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get(customersUrl($business->getKey()))->assertNotFound();
    get(customersUrl($business->getKey()).'/'.$customer->getKey())->assertNotFound();
});

it('searches by name, phone and code, and shows the opening journal link', function () {
    [$business, $owner] = customersBusiness();
    actingAs($owner);

    post(customersUrl($business->getKey()), customerPayload(['opening_balance' => '750.0000']))
        ->assertRedirect();
    post(customersUrl($business->getKey()), customerPayload(['name' => 'Mona Ali', 'phone' => '01234567890']))
        ->assertRedirect();

    get(customersUrl($business->getKey()).'?q=Ahmed')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('customers.data', 1));

    get(customersUrl($business->getKey()).'?q=%2B201234567890')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('customers.data', 1));

    get(customersUrl($business->getKey()).'?q=CUS-0002')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('customers.data', 1));

    $customer = Customer::query()->where('business_id', $business->getKey())->where('code', 'CUS-0001')->firstOrFail();

    get(customersUrl($business->getKey()).'/'.$customer->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('customer.code', 'CUS-0001')
            ->where('openingEntry.document_number', 'COB-CUS-0001')
            ->has('customer.contacts', 1)
            ->has('customer.addresses', 1));
});

it('normalizes Egyptian phone formats', function () {
    expect(EgyptianPhone::normalize('01012345678'))->toBe('+201012345678')
        ->and(EgyptianPhone::normalize('+201012345678'))->toBe('+201012345678')
        ->and(EgyptianPhone::normalize('00201012345678'))->toBe('+201012345678')
        ->and(EgyptianPhone::normalize('٠١٠١٢٣٤٥٦٧٨'))->toBe('+201012345678')
        ->and(EgyptianPhone::normalize('010 1234 5678'))->toBe('+201012345678')
        ->and(EgyptianPhone::isValidMobile('01012345678'))->toBeTrue()
        ->and(EgyptianPhone::isValidMobile('12345'))->toBeFalse();
});
