<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Actions\AnonymizeCustomerAction;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Parties\Actions\EnsureWalkInCustomerAction;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User} */
function pdpBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    return [$business, $owner];
}

function pdpCustomer(Business $business, User $owner, string $name = 'Ahmed Mohamed', string $phone = '01012345678', bool $consent = false): Customer
{
    return app(CreateCustomerAction::class)($business, [
        'name' => $name,
        'phone' => $phone,
        'tax_id' => '123456789',
        'credit_limit' => '0',
        'payment_terms_days' => 0,
        'status' => 'active',
        'notes' => 'A regular customer',
        'opening_balance' => '0',
        'tags' => ['vip'],
        'marketing_consent' => $consent,
    ], [
        ['name' => 'Mona Ahmed', 'role' => 'Accountant', 'phone' => '01111111111', 'email' => 'mona@example.com', 'is_primary' => true],
    ], [
        ['label' => 'Home', 'governorate' => 'Fayoum', 'city' => 'Fayoum', 'address' => '1 Main St', 'is_default' => true],
    ], $owner);
}

/** @return array{0: Warehouse, 1: Product, 2: Unit} */
function pdpProductSetup(Business $business, User $owner): array
{
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    $product = createProduct([
        'business_id' => $business->getKey(),
        'tax_class' => 'exempt',
    ]);
    $piece = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة']);
    assignUnit($product, $piece, 'base', '1');

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);

    return [$warehouse, $product, $piece];
}

function pdpCreateDraft(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '5',
        ]],
    ]);
    $response->assertStatus(201);

    return (int) $response->json('invoice.id');
}

function pdpPostInvoice(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece): SalesInvoice
{
    $draftId = pdpCreateDraft($business, $warehouse, $customer, $product, $piece);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/post", [
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($draftId);
}

function pdpCheckoutInvoice(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece): SalesInvoice
{
    $draftId = pdpCreateDraft($business, $warehouse, $customer, $product, $piece);

    $methodId = (int) PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->value('id');
    $accountId = (int) CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->value('id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => $methodId,
            'cash_account_id' => $accountId,
            'amount' => '50.0000',
        ]],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($draftId);
}

it('exports a customer\'s data and audits the export', function () {
    [$business, $owner] = pdpBusiness();
    $customer = pdpCustomer($business, $owner, consent: true);
    [$warehouse, $product, $piece] = pdpProductSetup($business, $owner);
    $invoice = pdpCheckoutInvoice($business, $warehouse, $customer, $product, $piece);

    $response = get("/businesses/{$business->getKey()}/parties/customers/{$customer->getKey()}/export");
    $response->assertOk();
    $response->assertHeader('Content-Disposition', "attachment; filename=customer-{$customer->getKey()}-data.json");

    $data = json_decode((string) $response->streamedContent(), true);

    expect($data['customer']['name'])->toBe('Ahmed Mohamed')
        ->and($data['customer']['phone'])->toBe('+201012345678')
        ->and($data['customer']['tax_id'])->toBe('123456789')
        ->and($data['customer']['marketing_consent'])->toBeTrue()
        ->and($data['customer']['tags'])->toBe(['vip'])
        ->and($data['contacts'])->toHaveCount(1)
        ->and($data['contacts'][0]['name'])->toBe('Mona Ahmed')
        ->and($data['addresses'])->toHaveCount(1)
        ->and($data['addresses'][0]['governorate'])->toBe('Fayoum')
        ->and($data['sales_invoices'])->toHaveCount(1)
        ->and($data['sales_invoices'][0]['document_number'])->toBe($invoice->document_number)
        ->and($data['payments'])->toHaveCount(1);

    expect(AuditLog::query()->where('action', 'parties.customer_data_exported')->count())->toBe(1);

    // A cashier may not export personal data.
    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/parties/customers/{$customer->getKey()}/export")->assertForbidden();
});

it('anonymizes a customer but keeps the accounting records', function () {
    [$business, $owner] = pdpBusiness();
    $customer = pdpCustomer($business, $owner, consent: true);
    [$warehouse, $product, $piece] = pdpProductSetup($business, $owner);
    $invoice = pdpCheckoutInvoice($business, $warehouse, $customer, $product, $piece);

    post("/businesses/{$business->getKey()}/parties/customers/{$customer->getKey()}/anonymize")
        ->assertRedirect("/businesses/{$business->getKey()}/parties/customers/{$customer->getKey()}");

    $fresh = $customer->fresh();
    expect($fresh->name)->toBe(AnonymizeCustomerAction::PLACEHOLDER_NAME)
        ->and($fresh->phone)->toBeNull()
        ->and($fresh->tax_id)->toBeNull()
        ->and($fresh->notes)->toBeNull()
        ->and($fresh->tags)->toBeNull()
        ->and($fresh->marketing_consent)->toBeFalse()
        ->and($fresh->status)->toBe(Customer::STATUS_ARCHIVED)
        ->and($fresh->contacts()->count())->toBe(0)
        ->and($fresh->addresses()->count())->toBe(0);

    // The accounting records survive and still point at the customer.
    $invoice->refresh();
    expect($invoice->customer_id)->toBe((int) $customer->getKey())
        ->and($invoice->total_amount)->toBe('50.0000');
    expect(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'sales_invoice')->count())->toBe(1);

    // The audit row carries no personal data.
    $audit = AuditLog::query()->where('action', 'parties.customer_anonymized')->firstOrFail();
    expect(json_encode($audit->changes))->not->toContain('Ahmed')
        ->and(json_encode($audit->changes))->not->toContain('01012345678');

    // Manager has every permission (owner instruction 2026-12-09),
    // including anonymize; a cashier still gets 403.
    $manager = createUser();
    addMemberWithRole($manager, $business, 'manager');
    actingAs($manager);

    $other = pdpCustomer($business, $manager, 'Sara Ali', '01099999999');
    post("/businesses/{$business->getKey()}/parties/customers/{$other->getKey()}/anonymize")->assertRedirect();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    $third = pdpCustomer($business, $cashier, 'Mona Ali', '01088888888');
    post("/businesses/{$business->getKey()}/parties/customers/{$third->getKey()}/anonymize")->assertForbidden();
});

it('refuses to anonymize a customer with an open balance, the walk-in, or an archived customer', function () {
    [$business, $owner] = pdpBusiness();
    $customer = pdpCustomer($business, $owner);
    [$warehouse, $product, $piece] = pdpProductSetup($business, $owner);
    pdpPostInvoice($business, $warehouse, $customer, $product, $piece);

    postJson("/businesses/{$business->getKey()}/parties/customers/{$customer->getKey()}/anonymize")
        ->assertStatus(422)
        ->assertJsonValidationErrors('customer');

    expect($customer->fresh()->name)->toBe('Ahmed Mohamed');

    $walkIn = app(EnsureWalkInCustomerAction::class)($business);
    postJson("/businesses/{$business->getKey()}/parties/customers/{$walkIn->getKey()}/anonymize")
        ->assertStatus(422)
        ->assertJsonValidationErrors('customer');

    $archived = pdpCustomer($business, $owner, 'Old Customer', '01077777777');
    $archived->update(['status' => Customer::STATUS_ARCHIVED]);
    postJson("/businesses/{$business->getKey()}/parties/customers/{$archived->getKey()}/anonymize")
        ->assertStatus(422)
        ->assertJsonValidationErrors('customer');
});

it('stores the marketing consent flag on create and update', function () {
    [$business, $owner] = pdpBusiness();
    $customer = pdpCustomer($business, $owner, consent: true);

    expect($customer->marketing_consent)->toBeTrue();

    post("/businesses/{$business->getKey()}/parties/customers/{$customer->getKey()}", [
        '_method' => 'PUT',
        'name' => 'Ahmed Mohamed',
        'phone' => '01012345678',
        'marketing_consent' => false,
    ])->assertRedirect();

    expect($customer->fresh()->marketing_consent)->toBeFalse();
});

it('logs a customer record view in the audit trail', function () {
    [$business, $owner] = pdpBusiness();
    $customer = pdpCustomer($business, $owner);

    get("/businesses/{$business->getKey()}/parties/customers/{$customer->getKey()}")->assertOk();

    $audit = AuditLog::query()->where('action', 'parties.customer_accessed')->firstOrFail();
    expect((int) $audit->user_id)->toBe((int) $owner->getKey())
        ->and((int) $audit->changes['customer_id'])->toBe((int) $customer->getKey());
});

it('accepts a retention period of 1 to 10 years and renders it on the privacy page', function () {
    [$business, $owner] = pdpBusiness();

    patch("/businesses/{$business->getKey()}/settings", [
        'data_retention_years' => 7,
    ])->assertRedirect();

    expect((int) $business->fresh()->settings->data_retention_years)->toBe(7);

    patch("/businesses/{$business->getKey()}/settings", [
        'data_retention_years' => 0,
    ])->assertSessionHasErrors('data_retention_years');

    patch("/businesses/{$business->getKey()}/settings", [
        'data_retention_years' => 11,
    ])->assertSessionHasErrors('data_retention_years');

    get("/businesses/{$business->getKey()}/privacy")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/PrivacyNotice')->where('retentionYears', 7));

    // A foreign business 404s.
    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get("/businesses/{$business->getKey()}/privacy")->assertNotFound();
    expect($other->getKey())->not->toBe($business->getKey());
});
