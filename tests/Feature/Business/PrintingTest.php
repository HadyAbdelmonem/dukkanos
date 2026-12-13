<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with a standard-class product priced 10.00 a piece
 * in the seeded Retail list, 100 pieces on hand at 6.00 average
 * cost, a 14% tax rate, a cashbox and an instapay account whose
 * masked identifier is `•••• 1234`, the default payment methods,
 * and a regular customer.
 *
 * @return array{0: Business, 1: User, 2: Product, 3: Unit, 4: Warehouse, 5: Customer, 6: CashAccount, 7: CashAccount}
 */
function prtBusiness(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['tax_class' => 'standard', 'barcode' => '6221234567890']);

    TaxRate::create([
        'business_id' => $business->getKey(),
        'name' => 'ضريبة 14%',
        'rate' => '14',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
    ]);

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

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    $cashbox = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    $instapay = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_INSTAPAY,
        'masked_identifier' => '•••• 1234',
    ]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay];
}

function prtMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

/**
 * A posted invoice for 2 × 10.00 = 20.00 net, 14% VAT 2.80,
 * total 22.80, paid split: cash 10.00 into the cashbox +
 * instapay 12.80 into the masked account.
 */
function prtPostedInvoice(Business $business, Product $product, Unit $piece, Warehouse $warehouse, Customer $customer, CashAccount $cashbox, CashAccount $instapay): SalesInvoice
{
    $draft = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
        ]],
    ])->assertCreated()->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draft}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [
            ['payment_method_id' => (int) prtMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) $cashbox->getKey(), 'amount' => '10.0000'],
            ['payment_method_id' => (int) prtMethod($business, 'instapay')->getKey(), 'cash_account_id' => (int) $instapay->getKey(), 'amount' => '12.8000', 'external_reference' => 'TXN-1'],
        ],
    ])->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draft);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->total_amount)->toBe('22.8000');

    return $invoice;
}

function prtDraftInvoice(Business $business, Product $product, Unit $piece, Warehouse $warehouse, Customer $customer): SalesInvoice
{
    $draft = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
        ]],
    ])->assertCreated()->json('invoice.id');

    return SalesInvoice::query()->findOrFail($draft);
}

test('the A4 invoice print shows the invoice, lines, totals and split payments', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = prtBusiness();
    $invoice = prtPostedInvoice($business, $product, $piece, $warehouse, $customer, $cashbox, $instapay);

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/print")
        ->assertOk()
        ->assertSee($invoice->document_number)
        ->assertSee($business->name)
        ->assertSee('22.80')
        ->assertDontSee('22.8000')
        ->assertSee('20.00')
        ->assertSee('2.80')
        ->assertSee('•••• 1234')
        ->assertSee('02/12/2026')
        ->assertDontSee('2026-12-02')
        ->assertSee('@page', false)
        ->assertSee('size: A4', false);
});

test('the 80 mm receipt shows split methods with masked accounts and no full numbers', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = prtBusiness();
    $invoice = prtPostedInvoice($business, $product, $piece, $warehouse, $customer, $cashbox, $instapay);

    $response = get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/receipt");
    $response->assertOk()
        ->assertSee($invoice->document_number)
        ->assertSee('22.80')
        ->assertSee('10.00')
        ->assertSee('12.80')
        ->assertSee('•••• 1234')
        ->assertSee('02/12/2026 14:00')
        ->assertDontSee('2026-12-02')
        ->assertSee('size: 80mm', false)
        ->assertSee('width: 80mm', false)
        ->assertDontSee('4111111111111111');

    // Exact payment: no change line, no outstanding line.
    $response->assertDontSee('الباقي')
        ->assertDontSee('المتبقي');
});

test('the receipt shows change on overpayment', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = prtBusiness();

    $draft = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
        ]],
    ])->assertCreated()->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draft}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'cash_tendered' => '30.0000',
        'splits' => [
            ['payment_method_id' => (int) prtMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) $cashbox->getKey(), 'amount' => '22.8000'],
        ],
    ])->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draft);
    expect($invoice->change_due)->toBe('7.2000');

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/receipt")
        ->assertOk()
        ->assertSee('7.20')
        ->assertSee('الباقي');
});

test('a draft invoice has no receipt, and a cancelled invoice prints as cancelled', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = prtBusiness();
    $draft = prtDraftInvoice($business, $product, $piece, $warehouse, $customer);

    get("/businesses/{$business->getKey()}/sales/invoices/{$draft->getKey()}/receipt")
        ->assertRedirect("/businesses/{$business->getKey()}/sales/invoices/{$draft->getKey()}")
        ->assertSessionHas('error', __('sales.receipt_draft_refused'));

    $invoice = prtPostedInvoice($business, $product, $piece, $warehouse, $customer, $cashbox, $instapay);

    post("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/cancel", [
        'cancel_reason' => 'test cancel',
    ])->assertRedirect();

    expect(SalesInvoice::query()->findOrFail($invoice->getKey())->status)
        ->toBe(SalesInvoice::STATUS_CANCELLED);

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/receipt")
        ->assertOk()
        ->assertSee('ملغى');
});

test('printing is permission-scoped: cashier can print, strangers cannot', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = prtBusiness();
    $invoice = prtPostedInvoice($business, $product, $piece, $warehouse, $customer, $cashbox, $instapay);

    $cashier = User::factory()->create();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/print")->assertOk();
    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/receipt")->assertOk();

    $outsider = User::factory()->create();
    actingAs($outsider);

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/print")->assertNotFound();
    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/receipt")->assertNotFound();
});

test('print template settings save and render on the next print', function (): void {
    Storage::fake('public');
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = prtBusiness();
    $invoice = prtPostedInvoice($business, $product, $piece, $warehouse, $customer, $cashbox, $instapay);

    // A cashier may print but may NOT change settings.
    $cashier = User::factory()->create();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    post("/businesses/{$business->getKey()}/settings", [
        '_method' => 'PATCH',
        'print_footer_text' => 'شكرًا لتعاملكم معنا',
    ])->assertForbidden();

    actingAs($owner);

    post("/businesses/{$business->getKey()}/settings", [
        '_method' => 'PATCH',
        'print_footer_text' => 'شكرًا لتعاملكم معنا',
        'print_logo' => UploadedFile::fake()->image('logo.png'),
    ])->assertRedirect();

    expect($business->settings()->firstOrFail()->print_footer_text)->toBe('شكرًا لتعاملكم معنا')
        ->and($business->settings()->firstOrFail()->print_logo_path)->toStartWith('business-logos/');

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/print")
        ->assertOk()
        ->assertSee('شكرًا لتعاملكم معنا')
        ->assertSee('business-logos/');

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/receipt")
        ->assertOk()
        ->assertSee('شكرًا لتعاملكم معنا');
});

test('a non-image logo upload is refused', function (): void {
    [$business] = prtBusiness();

    post("/businesses/{$business->getKey()}/settings", [
        '_method' => 'PATCH',
        'print_logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
    ])->assertSessionHasErrors('print_logo');
});

test('the statement page carries print CSS that hides the app shell', function (): void {
    $source = file_get_contents(resource_path('js/Pages/Business/Statements/PartyShow.vue'));

    expect($source)->toContain('@media print')
        ->and($source)->toContain('header')
        ->and($source)->toContain('.no-print');
});
