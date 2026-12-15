<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\SupplierProductCode;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Actions\CreateSupplierAction;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function suppliersBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner];
}

function suppliersUrl(int $businessId): string
{
    return "/businesses/{$businessId}/parties/suppliers";
}

/** @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function supplierPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'El-Sewedy Cables',
        'phone' => '01012345678',
        'tax_id' => '987654321',
        'payment_terms_days' => 45,
        'status' => 'active',
        'notes' => 'Main cable supplier',
        'opening_balance' => '0',
        'tags' => ['cables'],
        'contacts' => [
            ['name' => 'Omar Ali', 'role' => 'Sales', 'phone' => '01123456789', 'email' => null, 'is_primary' => true],
        ],
        'addresses' => [
            ['label' => 'warehouse', 'governorate' => 'Cairo', 'city' => 'Cairo', 'address' => 'Industrial zone 3', 'is_default' => true],
        ],
    ], $overrides);
}

it('normalizes an Egyptian phone on creation', function () {
    [$business, $owner] = suppliersBusiness();
    actingAs($owner);

    $response = post(suppliersUrl($business->getKey()), supplierPayload());

    $response->assertRedirect();

    $supplier = Supplier::query()->where('business_id', $business->getKey())->firstOrFail();

    expect($supplier->phone)->toBe('+201012345678')
        ->and($supplier->code)->toBe('SUP-0001')
        ->and($supplier->contacts)->toHaveCount(1)
        ->and($supplier->contacts->first()->phone)->toBe('+201123456789')
        ->and($supplier->addresses)->toHaveCount(1);
});

it('refuses an invalid phone and a duplicate phone in the same business', function () {
    [$business, $owner] = suppliersBusiness();
    actingAs($owner);

    post(suppliersUrl($business->getKey()), supplierPayload(['phone' => '12345']))
        ->assertSessionHasErrors('phone');

    post(suppliersUrl($business->getKey()), supplierPayload())
        ->assertRedirect();

    post(suppliersUrl($business->getKey()), supplierPayload(['name' => 'Another Name']))
        ->assertSessionHasErrors('phone');

    expect(Supplier::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('allows the same phone in another business', function () {
    [$business, $owner] = suppliersBusiness();
    actingAs($owner);

    post(suppliersUrl($business->getKey()), supplierPayload())->assertRedirect();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    post(suppliersUrl($other->getKey()), supplierPayload())->assertRedirect();

    expect(Supplier::query()->where('business_id', $other->getKey())->count())->toBe(1);
});

it('posts a payable journal for a non-zero opening balance and none for zero', function () {
    [$business, $owner] = suppliersBusiness();
    actingAs($owner);

    post(suppliersUrl($business->getKey()), supplierPayload(['opening_balance' => '3200.0000']))
        ->assertRedirect();

    $supplier = Supplier::query()->where('business_id', $business->getKey())->firstOrFail();
    $entry = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'supplier_opening')
        ->where('source_id', $supplier->getKey())
        ->firstOrFail();

    expect($entry->document_number)->toBe('SOB-SUP-0001')
        ->and($entry->status)->toBe('posted')
        ->and($entry->lines->firstWhere('credit', '3200.0000')->account->code)->toBe('2110')
        ->and($entry->lines->firstWhere('debit', '3200.0000')->account->code)->toBe('3300');

    post(suppliersUrl($business->getKey()), supplierPayload(['name' => 'Second', 'phone' => '01512345678']))
        ->assertRedirect();

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('resolves supplier product codes and the product default supplier to the real supplier', function () {
    [$business, $owner] = suppliersBusiness();
    actingAs($owner);

    post(suppliersUrl($business->getKey()), supplierPayload())->assertRedirect();
    $supplier = Supplier::query()->where('business_id', $business->getKey())->firstOrFail();

    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => Category::factory()->create(['business_id' => $business->getKey()])->getKey(),
    ]);

    $code = SupplierProductCode::create([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'supplier_id' => $supplier->getKey(),
        'supplier_code' => 'SW-100',
        'supplier_name' => 'Sewedy cable 3x2.5',
    ]);

    $product->update(['default_supplier_id' => $supplier->getKey()]);

    expect($code->fresh()->supplier->is($supplier))->toBeTrue()
        ->and($product->fresh()->defaultSupplier->is($supplier))->toBeTrue();

    get(suppliersUrl($business->getKey()).'/'.$supplier->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('productCodes', 1)
            ->where('productCodes.0.supplier_code', 'SW-100'));
});

it('refuses two primary contacts and two default addresses', function () {
    [$business, $owner] = suppliersBusiness();
    actingAs($owner);

    post(suppliersUrl($business->getKey()), supplierPayload([
        'contacts' => [
            ['name' => 'A', 'phone' => '01011111111', 'is_primary' => true],
            ['name' => 'B', 'phone' => '01022222222', 'is_primary' => true],
        ],
    ]))->assertSessionHasErrors('contacts');

    post(suppliersUrl($business->getKey()), supplierPayload([
        'addresses' => [
            ['label' => 'a', 'is_default' => true],
            ['label' => 'b', 'is_default' => true],
        ],
    ]))->assertSessionHasErrors('addresses');

    expect(Supplier::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('updates a supplier but never its code or opening balance', function () {
    [$business, $owner] = suppliersBusiness();
    actingAs($owner);

    post(suppliersUrl($business->getKey()), supplierPayload(['opening_balance' => '1000.0000']))
        ->assertRedirect();

    $supplier = Supplier::query()->where('business_id', $business->getKey())->firstOrFail();

    put(suppliersUrl($business->getKey()).'/'.$supplier->getKey(), supplierPayload([
        'name' => 'Renamed',
        'phone' => '01099999999',
        'opening_balance' => '9999.0000',
        'contacts' => [],
        'addresses' => [],
    ]))->assertRedirect();

    $supplier->refresh();

    expect($supplier->name)->toBe('Renamed')
        ->and($supplier->phone)->toBe('+201099999999')
        ->and($supplier->code)->toBe('SUP-0001')
        ->and($supplier->opening_balance)->toBe('1000.0000')
        ->and($supplier->contacts)->toHaveCount(0);
});

it('forbids a cashier and 404s a foreign business', function () {
    [$business, $owner] = suppliersBusiness();

    $supplier = app(CreateSupplierAction::class)(
        $business, supplierPayload(), [], [], $owner,
    );

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get(suppliersUrl($business->getKey()))->assertForbidden();
    post(suppliersUrl($business->getKey()), supplierPayload())->assertForbidden();
    get(suppliersUrl($business->getKey()).'/'.$supplier->getKey())->assertForbidden();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get(suppliersUrl($business->getKey()))->assertNotFound();
    get(suppliersUrl($business->getKey()).'/'.$supplier->getKey())->assertNotFound();
});

it('searches by name, phone and code, and shows the opening journal link', function () {
    [$business, $owner] = suppliersBusiness();
    actingAs($owner);

    post(suppliersUrl($business->getKey()), supplierPayload(['opening_balance' => '750.0000']))
        ->assertRedirect();
    post(suppliersUrl($business->getKey()), supplierPayload(['name' => 'Delta Trading', 'phone' => '01234567890']))
        ->assertRedirect();

    get(suppliersUrl($business->getKey()).'?q=Sewedy')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('suppliers.data', 1));

    get(suppliersUrl($business->getKey()).'?q=%2B201234567890')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('suppliers.data', 1));

    get(suppliersUrl($business->getKey()).'?q=SUP-0002')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('suppliers.data', 1));

    $supplier = Supplier::query()->where('business_id', $business->getKey())->where('code', 'SUP-0001')->firstOrFail();

    get(suppliersUrl($business->getKey()).'/'.$supplier->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('supplier.code', 'SUP-0001')
            ->where('openingEntry.document_number', 'SOB-SUP-0001')
            ->has('supplier.contacts', 1)
            ->has('supplier.addresses', 1));
});

it('nulls the supplier link when the supplier is deleted', function () {
    [$business, $owner] = suppliersBusiness();
    actingAs($owner);

    post(suppliersUrl($business->getKey()), supplierPayload())->assertRedirect();
    $supplier = Supplier::query()->where('business_id', $business->getKey())->firstOrFail();

    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => Category::factory()->create(['business_id' => $business->getKey()])->getKey(),
    ]);
    $product->update(['default_supplier_id' => $supplier->getKey()]);

    $supplier->delete();

    expect($product->fresh()->default_supplier_id)->toBeNull();
});
