<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerGroup;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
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
function dqtBusiness(): array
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

/** @param array<string, mixed> $overrides */
function dqtCustomer(Business $business, User $owner, string $name, ?string $phone, array $overrides = []): Customer
{
    return app(CreateCustomerAction::class)($business, array_merge([
        'name' => $name,
        'phone' => $phone,
        'tax_id' => null,
        'credit_limit' => '0',
        'payment_terms_days' => 0,
        'status' => 'active',
        'notes' => null,
        'opening_balance' => '0',
        'tags' => null,
    ], $overrides), [], [], $owner);
}

/** @return array{0: Warehouse, 1: Product, 2: Unit} */
function dqtProductSetup(Business $business, User $owner): array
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

function dqtCreateDraft(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece): int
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

function dqtPostInvoice(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece): SalesInvoice
{
    $draftId = dqtCreateDraft($business, $warehouse, $customer, $product, $piece);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/post", [
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($draftId);
}

function dqtCheckoutInvoice(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $amount): SalesInvoice
{
    $draftId = dqtCreateDraft($business, $warehouse, $customer, $product, $piece);

    $methodId = (int) PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->value('id');
    $accountId = (int) CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->value('id');

    // The checkout posts the draft AND pays it in one step (a posted
    // invoice refuses a checkout with a different idempotency key).
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => $methodId,
            'cash_account_id' => $accountId,
            'amount' => $amount,
        ]],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($draftId);
}

function dqtMergeUrl(Business $business, Customer $duplicate): string
{
    return "/businesses/{$business->getKey()}/parties/customers/{$duplicate->getKey()}/merge";
}

function dqtCsv(): string
{
    return "gl_account_code,side,amount\n1110,debit,5000\n1210,debit,12000\n2110,credit,3000\n";
}

/** @return TestResponse<JsonResponse> */
function dqtPreview(Business $business, string $csv): TestResponse
{
    return post(
        "/businesses/{$business->getKey()}/accounting/opening-balances/import/preview",
        [
            'file' => UploadedFile::fake()->createWithContent('opening.csv', $csv),
            'posted_at' => '2026-12-02',
        ],
        ['Accept' => 'application/json'],
    );
}

it('detects duplicate customers by phone and by name', function () {
    [$business, $owner] = dqtBusiness();

    // The create flow refuses a duplicate phone, so the pair fixtures
    // are built directly: they stand for legacy or imported data, which
    // is exactly what the detector exists to find.
    $a = Customer::factory()->create(['business_id' => $business->getKey(), 'name' => 'Ahmed Mohamed', 'phone' => '+201012345678']);
    $b = Customer::factory()->create(['business_id' => $business->getKey(), 'name' => 'Ahmed Mohamed', 'phone' => '01012345678']);
    $c = dqtCustomer($business, $owner, 'Ahmed Mohamed', '01198765432');
    $d = dqtCustomer($business, $owner, 'Sara Ali', '01055555555');

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    dqtCustomer($other, $otherOwner, 'Ahmed Mohamed', '01012345678');

    actingAs($owner);

    get("/businesses/{$business->getKey()}/data-quality")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('pairs.data', 3)
            ->where('pairs.data.0.reason', 'phone')
            ->where('pairs.data.0.a.id', $a->getKey())
            ->where('pairs.data.0.b.id', $b->getKey())
            ->where('pairs.data.1.reason', 'name')
            ->where('pairs.data.2.reason', 'name')
        );

    // The fourth customer shares nothing with anyone; the other
    // business's customer is invisible here.
    expect($d->getKey())->not->toBe($a->getKey());
});

it('merges a zero-balance duplicate without rewriting history', function () {
    [$business, $owner] = dqtBusiness();

    $survivor = dqtCustomer($business, $owner, 'Ahmed Mohamed', '01012345678');
    $duplicate = dqtCustomer($business, $owner, 'Ahmed Mohamed', '01099999999');

    // A fully-paid posted invoice on the duplicate: history that must
    // stay pointing at the duplicate after the merge.
    [$warehouse, $product, $piece] = dqtProductSetup($business, $owner);
    $invoice = dqtCheckoutInvoice($business, $warehouse, $duplicate, $product, $piece, '50.0000');

    postJson(dqtMergeUrl($business, $duplicate), ['survivor_id' => $survivor->getKey()])
        ->assertStatus(302);

    $duplicate->refresh();
    expect($duplicate->status)->toBe(Customer::STATUS_ARCHIVED)
        ->and($duplicate->merged_into_customer_id)->toBe((int) $survivor->getKey())
        ->and($survivor->fresh()->name)->toBe('Ahmed Mohamed')
        ->and(SalesInvoice::query()->findOrFail($invoice->getKey())->customer_id)->toBe((int) $duplicate->getKey())
        ->and(AuditLog::query()->where('action', 'parties.customer_merged')->where('auditable_id', $duplicate->getKey())->exists())->toBeTrue();

    get("/businesses/{$business->getKey()}/parties/customers/{$duplicate->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('customer.merged_into_customer_id', (int) $survivor->getKey())
            ->where('customer.merged_into_name', 'Ahmed Mohamed')
        );
});

it('refuses to merge a duplicate with an open balance', function () {
    [$business, $owner] = dqtBusiness();

    $survivor = dqtCustomer($business, $owner, 'Ahmed Mohamed', '01012345678');

    // Case 1: a non-zero opening balance.
    $opening = dqtCustomer($business, $owner, 'Ahmed Mohamed', '01011111111', ['opening_balance' => '100.0000']);
    postJson(dqtMergeUrl($business, $opening), ['survivor_id' => $survivor->getKey()])
        ->assertStatus(422)
        ->assertJsonValidationErrors('duplicate');
    expect($opening->fresh()->status)->toBe(Customer::STATUS_ACTIVE);

    // Case 2: an outstanding posted invoice.
    $owed = dqtCustomer($business, $owner, 'Ahmed Mohamed', '01022222222');
    [$warehouse, $product, $piece] = dqtProductSetup($business, $owner);
    dqtPostInvoice($business, $warehouse, $owed, $product, $piece);
    postJson(dqtMergeUrl($business, $owed), ['survivor_id' => $survivor->getKey()])
        ->assertStatus(422)
        ->assertJsonValidationErrors('duplicate');
    expect($owed->fresh()->status)->toBe(Customer::STATUS_ACTIVE);
});

it('refuses invalid merges: same customer, foreign survivor, already merged', function () {
    [$business, $owner] = dqtBusiness();

    $survivor = dqtCustomer($business, $owner, 'Ahmed Mohamed', '01012345678');
    $duplicate = dqtCustomer($business, $owner, 'Ahmed Mohamed', '01099999999');

    postJson(dqtMergeUrl($business, $survivor), ['survivor_id' => $survivor->getKey()])
        ->assertStatus(422)
        ->assertJsonValidationErrors('duplicate');

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    $foreign = dqtCustomer($other, $otherOwner, 'Ahmed Mohamed', '01012345678');
    actingAs($owner);

    // A foreign survivor is a 404: the controller scopes both lookups
    // to the business, so nothing leaks about the other business.
    postJson(dqtMergeUrl($business, $duplicate), ['survivor_id' => $foreign->getKey()])
        ->assertStatus(404);

    postJson(dqtMergeUrl($business, $duplicate), ['survivor_id' => $survivor->getKey()])
        ->assertStatus(302);

    // The duplicate is archived now: a second merge is refused.
    postJson(dqtMergeUrl($business, $duplicate), ['survivor_id' => $survivor->getKey()])
        ->assertStatus(422)
        ->assertJsonValidationErrors('duplicate');
});

it('imports opening balances from a CSV file with a preview', function () {
    [$business, $owner] = dqtBusiness();

    $preview = dqtPreview($business, dqtCsv());
    $preview->assertOk()
        ->assertJsonPath('parsed.rows', fn ($rows) => count($rows) === 3)
        ->assertJsonPath('parsed.errors', [])
        ->assertJsonPath('parsed.debit_total', '17000.0000')
        ->assertJsonPath('parsed.credit_total', '3000.0000')
        ->assertJsonPath('parsed.plug', '14000.0000')
        ->assertJsonPath('parsed.plug_side', 'credit');

    $token = $preview->json('token');
    expect($token)->toBeString();

    postJson("/businesses/{$business->getKey()}/accounting/opening-balances/import/confirm", ['token' => $token])
        ->assertStatus(201)
        ->assertJsonPath('document_number', 'OB-0001');

    /** @var JournalEntry $entry */
    $entry = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'opening_balances')
        ->firstOrFail();

    expect($entry->document_number)->toBe('OB-0001');

    $lines = JournalEntryLine::query()
        ->where('journal_entry_id', $entry->getKey())
        ->get()
        ->map(fn (JournalEntryLine $line): array => [
            'account' => $line->account->code,
            'debit' => $line->debit,
            'credit' => $line->credit,
        ])->all();

    expect($lines)->toContain(['account' => '1110', 'debit' => '5000.0000', 'credit' => '0.0000'])
        ->and($lines)->toContain(['account' => '1210', 'debit' => '12000.0000', 'credit' => '0.0000'])
        ->and($lines)->toContain(['account' => '2110', 'debit' => '0.0000', 'credit' => '3000.0000'])
        ->and($lines)->toContain(['account' => '3300', 'debit' => '0.0000', 'credit' => '14000.0000']);

    // The token is one-time: a second confirm is refused.
    postJson("/businesses/{$business->getKey()}/accounting/opening-balances/import/confirm", ['token' => $token])
        ->assertStatus(422)
        ->assertJsonValidationErrors('token');
});

it('shows row errors for an invalid CSV and refuses the import', function () {
    [$business, $owner] = dqtBusiness();

    $csv = "gl_account_code,side,amount\n9999,debit,100\n1110,sideways,100\n1110,debit,0\n1110,debit\n";
    $preview = dqtPreview($business, $csv);

    $preview->assertOk()
        ->assertJsonPath('parsed.rows', [])
        ->assertJsonPath('token', null);

    $errors = $preview->json('parsed.errors');
    expect($errors)->toHaveCount(4);

    postJson("/businesses/{$business->getKey()}/accounting/opening-balances/import/confirm", ['token' => 'no-such-token'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('token');

    expect(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'opening_balances')->exists())->toBeFalse();
});

it('bulk-edits customers and refuses bad selections', function () {
    [$business, $owner] = dqtBusiness();

    $a = dqtCustomer($business, $owner, 'Ahmed Mohamed', '01012345678');
    $b = dqtCustomer($business, $owner, 'Sara Ali', '01055555555');
    $group = CustomerGroup::factory()->create(['business_id' => $business->getKey()]);

    postJson("/businesses/{$business->getKey()}/parties/customers/bulk-update", [
        'customer_ids' => [$a->getKey(), $b->getKey()],
        'group_id' => $group->getKey(),
        'credit_limit' => '7500.0000',
        'payment_terms_days' => 14,
    ])->assertStatus(302);

    expect($a->fresh()->group_id)->toBe((int) $group->getKey())
        ->and($a->fresh()->credit_limit)->toBe('7500.0000')
        ->and($a->fresh()->payment_terms_days)->toBe(14)
        ->and($b->fresh()->group_id)->toBe((int) $group->getKey())
        ->and(AuditLog::query()->where('action', 'parties.customer_updated')->where('auditable_id', $a->getKey())->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'parties.customer_updated')->where('auditable_id', $b->getKey())->exists())->toBeTrue();

    // A foreign customer id is refused (and nothing changes).
    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    $foreign = dqtCustomer($other, $otherOwner, 'Ahmed Mohamed', '01012345678');
    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/parties/customers/bulk-update", [
        'customer_ids' => [$a->getKey(), $foreign->getKey()],
        'credit_limit' => '1.0000',
    ])->assertStatus(422);
    expect($a->fresh()->credit_limit)->toBe('7500.0000');

    // An empty selection and an archived status are refused.
    postJson("/businesses/{$business->getKey()}/parties/customers/bulk-update", [
        'customer_ids' => [],
        'credit_limit' => '1.0000',
    ])->assertStatus(422);

    postJson("/businesses/{$business->getKey()}/parties/customers/bulk-update", [
        'customer_ids' => [$a->getKey()],
        'status' => 'archived',
    ])->assertStatus(422);
});
