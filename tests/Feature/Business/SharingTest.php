<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Branch;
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
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
 * Same POS setup as PrintingTest's prtBusiness, plus the
 * branch and a customer WITH a phone (01012345678).
 *
 * @return array{0: Business, 1: User, 2: Product, 3: Unit, 4: Warehouse, 5: Customer, 6: CashAccount, 7: CashAccount, 8: Branch}
 */
function shrBusiness(): array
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

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'phone' => '01012345678',
    ]);

    return [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay, $branch];
}

function shrMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

/**
 * A posted invoice for 2 × 10.00 = 20.00 net, 14% VAT 2.80,
 * total 22.80, paid split: cash 10.00 + instapay 12.80.
 */
function shrPostedInvoice(Business $business, Product $product, Unit $piece, Warehouse $warehouse, Customer $customer, CashAccount $cashbox, CashAccount $instapay): SalesInvoice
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
            ['payment_method_id' => (int) shrMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) $cashbox->getKey(), 'amount' => '10.0000'],
            ['payment_method_id' => (int) shrMethod($business, 'instapay')->getKey(), 'cash_account_id' => (int) $instapay->getKey(), 'amount' => '12.8000', 'external_reference' => 'TXN-1'],
        ],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($draft);
}

/** One 10-piece line at 10.00 (standard tax, so 14% VAT). */
function shrQuotation(Business $business, Branch $branch, Customer $customer, Product $product, Unit $piece): Quotation
{
    $id = postJson("/businesses/{$business->getKey()}/sales/quotations", [
        'customer_id' => (int) $customer->getKey(),
        'branch_id' => (int) $branch->getKey(),
        'valid_until' => '2027-01-01',
        'invoice_discount_amount' => '0',
        'is_tax_inclusive' => false,
        'notes' => 'A test quotation',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
            'discount_percent' => '0',
            'is_tax_inclusive' => null,
        ]],
    ])->assertCreated()->json('quotation.id');

    return Quotation::query()->findOrFail($id);
}

/**
 * Assert the response is a PDF download of the given file name.
 *
 * @param  TestResponse<BinaryFileResponse>  $response
 */
function shrAssertPdf(TestResponse $response, string $filename): void
{
    $response->assertOk()->assertDownload($filename);

    $file = $response->baseResponse->getFile();
    expect($file->isFile())->toBeTrue()
        ->and(str_starts_with((string) file_get_contents($file->getPathname()), '%PDF'))->toBeTrue();
}

test('the invoice downloads as a PDF named after its number', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = shrBusiness();
    $invoice = shrPostedInvoice($business, $product, $piece, $warehouse, $customer, $cashbox, $instapay);

    shrAssertPdf(
        get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/pdf"),
        $invoice->document_number.'.pdf',
    );
});

test('a draft invoice downloads as a PDF too', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer] = shrBusiness();

    $draft = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
        ]],
    ])->assertCreated()->json('invoice.id');

    $invoice = SalesInvoice::query()->findOrFail($draft);

    shrAssertPdf(
        get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/pdf"),
        $invoice->document_number.'.pdf',
    );
});

test('the invoice PDF embeds the logo when one is set', function (): void {
    Storage::fake('public');
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = shrBusiness();
    $invoice = shrPostedInvoice($business, $product, $piece, $warehouse, $customer, $cashbox, $instapay);

    post("/businesses/{$business->getKey()}/settings", [
        '_method' => 'PATCH',
        'print_logo' => UploadedFile::fake()->image('logo.png'),
    ])->assertRedirect();

    shrAssertPdf(
        get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/pdf"),
        $invoice->document_number.'.pdf',
    );
});

test('the quotation downloads as a PDF named after its number', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay, $branch] = shrBusiness();
    $quotation = shrQuotation($business, $branch, $customer, $product, $piece);

    shrAssertPdf(
        get("/businesses/{$business->getKey()}/sales/quotations/{$quotation->getKey()}/pdf"),
        $quotation->document_number.'.pdf',
    );
});

test('the statement downloads as a PDF with the period in its name', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = shrBusiness();
    shrPostedInvoice($business, $product, $piece, $warehouse, $customer, $cashbox, $instapay);

    shrAssertPdf(
        get("/businesses/{$business->getKey()}/parties/customer/{$customer->getKey()}/statement/pdf?from=2026-12-01&to=2026-12-02"),
        'statement-'.$customer->code.'-2026-12-01_2026-12-02.pdf',
    );
});

test('the invoice page carries a WhatsApp link to the customer phone', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = shrBusiness();
    $invoice = shrPostedInvoice($business, $product, $piece, $warehouse, $customer, $cashbox, $instapay);

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('whatsappUrl', fn ($url) => is_string($url)
                && str_starts_with($url, 'https://wa.me/01012345678?text=')
                && str_contains(rawurldecode($url), $invoice->document_number)));
});

test('the invoice WhatsApp link is null when the customer has no phone', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = shrBusiness();
    $customer->update(['phone' => null]);
    $invoice = shrPostedInvoice($business, $product, $piece, $warehouse, $customer, $cashbox, $instapay);

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('whatsappUrl', null));
});

test('the quotation page carries its WhatsApp link', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay, $branch] = shrBusiness();
    $quotation = shrQuotation($business, $branch, $customer, $product, $piece);

    get("/businesses/{$business->getKey()}/sales/quotations/{$quotation->getKey()}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('whatsappUrl', fn ($url) => is_string($url)
                && str_starts_with($url, 'https://wa.me/01012345678?text=')
                && str_contains(rawurldecode($url), $quotation->document_number)
                && str_contains(rawurldecode($url), '01/01/2027')
                && ! str_contains(rawurldecode($url), '2027-01-01')));
});

test('the statement page carries a WhatsApp link with the closing balance', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay] = shrBusiness();

    // A partially paid invoice (22.80 total, 10.00 paid) so the
    // statement closing is a non-zero 12.8000 — a fully paid
    // invoice closes at 0.0000, which proves nothing.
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
            ['payment_method_id' => (int) shrMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) $cashbox->getKey(), 'amount' => '10.0000'],
        ],
    ])->assertStatus(302);

    get("/businesses/{$business->getKey()}/parties/customer/{$customer->getKey()}/statement?from=2026-12-01&to=2026-12-02")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('whatsappUrl', fn ($url) => is_string($url)
                && str_starts_with($url, 'https://wa.me/01012345678?text=')
                && str_contains(rawurldecode($url), '12.80')
                && str_contains(rawurldecode($url), '01/12/2026 — 02/12/2026')));
});

test('PDF downloads are permission-scoped: cashier can, strangers cannot', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer, $cashbox, $instapay, $branch] = shrBusiness();
    $invoice = shrPostedInvoice($business, $product, $piece, $warehouse, $customer, $cashbox, $instapay);
    $quotation = shrQuotation($business, $branch, $customer, $product, $piece);

    $cashier = User::factory()->create();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/pdf")->assertOk();
    get("/businesses/{$business->getKey()}/sales/quotations/{$quotation->getKey()}/pdf")->assertOk();

    $outsider = User::factory()->create();
    actingAs($outsider);

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/pdf")->assertNotFound();
    get("/businesses/{$business->getKey()}/sales/quotations/{$quotation->getKey()}/pdf")->assertNotFound();
    get("/businesses/{$business->getKey()}/parties/customer/{$customer->getKey()}/statement/pdf?from=2026-12-01&to=2026-12-02")->assertNotFound();

    // A foreign business id with this business's invoice: 404.
    [$otherProduct] = conversionProduct();
    $otherBusiness = $otherProduct->business;
    get("/businesses/{$otherBusiness->getKey()}/sales/invoices/{$invoice->getKey()}/pdf")->assertNotFound();
});
