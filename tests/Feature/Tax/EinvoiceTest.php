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
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Tax\Actions\RetryEinvoiceSubmissionsAction;
use App\Modules\Tax\Models\EinvoiceConnection;
use App\Modules\Tax\Models\EinvoiceSubmission;
use App\Modules\Tax\Services\FakeEinvoiceGateway;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Monolog\Handler\TestHandler;
use Monolog\Logger;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');

    // The fake gateway is a singleton — its recorded calls
    // must not leak from one test into the next.
    app(FakeEinvoiceGateway::class)->reset();
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

// ---------------------------------------------------------------------
// Fixture (mirrors StampDutyTest's stdBusiness): one business with a
// conversion product (the barcode is the GS1 itemCode), a 14% tax
// rate, a Retail price of 10.0000, a funded cashbox and a customer.
// ---------------------------------------------------------------------

/** @return array{0: Business, 1: Product, 2: Unit, 3: Customer} */
function eivBusiness(bool $withTin = true): array
{
    [$product, $piece, $carton] = conversionProduct();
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
        'unit_quantity' => '1000.000',
        'unit_cost' => '6.0000',
    ], $owner);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'currency' => 'EGP',
        'opening_balance' => '100000.0000',
    ]);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل ضريبي',
        'tax_id' => $withTin ? '123456789' : null,
    ]);

    return [$business, $product, $piece, $customer];
}

function eivWarehouse(Business $business): Warehouse
{
    return Warehouse::query()->where('business_id', $business->getKey())->firstOrFail();
}

/** Posts a draft with the given quantity and checks it out (no splits). */
function eivPostInvoice(Business $business, Product $product, Unit $unit, Customer $customer, string $qty = '200'): SalesInvoice
{
    post("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) eivWarehouse($business)->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $unit->getKey(),
            'unit_quantity' => $qty,
        ]],
    ])->assertRedirect();

    $draftId = (int) SalesInvoice::query()->orderByDesc('id')->firstOrFail()->getKey();

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertRedirect();

    return SalesInvoice::query()->findOrFail($draftId);
}

function eivConnection(Business $business, string $environment = 'sandbox'): EinvoiceConnection
{
    return EinvoiceConnection::create([
        'business_id' => $business->getKey(),
        'environment' => $environment,
        'client_id' => 'test-client',
        'client_secret' => 'test-secret',
        'seller_tin' => '987654321',
        'branch_id' => '0',
        'webhook_secret' => 'webhook-secret-for-tests',
        'status' => EinvoiceConnection::STATUS_CONNECTED,
    ]);
}

function eivFake(): FakeEinvoiceGateway
{
    return app(FakeEinvoiceGateway::class);
}

// ---------------------------------------------------------------------
// The build
// ---------------------------------------------------------------------

it('refuses to build a document for a product without a barcode (E13.5)', function (): void {
    [$business, $product, $piece, $customer] = eivBusiness();

    $product->update(['barcode' => null]);

    $invoice = eivPostInvoice($business, $product, $piece, $customer);

    post("/businesses/{$business->getKey()}/einvoice-submissions/sales_invoice/{$invoice->getKey()}/submit")
        ->assertSessionHasErrors('einvoice');

    expect(EinvoiceSubmission::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('submits a posted B2B sales invoice and polls it to cleared (E13.5)', function (): void {
    [$business, $product, $piece, $customer] = eivBusiness();
    eivConnection($business);
    $fake = eivFake();

    $invoice = eivPostInvoice($business, $product, $piece, $customer);

    post("/businesses/{$business->getKey()}/einvoice-submissions/sales_invoice/{$invoice->getKey()}/submit")
        ->assertRedirect();

    $submission = EinvoiceSubmission::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();

    // The invoice: 200 x 10 = 2000 + 280 VAT = 2280.
    expect($submission->status)->toBe(EinvoiceSubmission::STATUS_SUBMITTED)
        ->and($submission->channel)->toBe('b2b')
        ->and($submission->submission_uuid)->not->toBeNull()
        ->and($submission->document_uuid)->not->toBeNull()
        ->and($submission->attempts)->toBe(1)
        ->and($submission->payload['totals']['totalAmount'])->toBe('2280.0000')
        ->and($submission->payload['totals']['taxAmount'])->toBe('280.0000')
        ->and($submission->payload['lines'][0]['itemCode'])->toBe('6221234567890')
        ->and($submission->payload['buyer']['tin'])->toBe('123456789')
        ->and(count($fake->submissions))->toBe(1);

    post("/businesses/{$business->getKey()}/einvoice-submissions/{$submission->getKey()}/poll")
        ->assertRedirect();

    $submission->refresh();

    expect($submission->status)->toBe(EinvoiceSubmission::STATUS_CLEARED)
        ->and($submission->qr_code)->not->toBeNull()
        ->and($submission->cleared_at)->not->toBeNull();
});

it('submits a B2C invoice as an e-receipt with an anonymised buyer (E13.6)', function (): void {
    [$business, $product, $piece, $customer] = eivBusiness(false);
    eivConnection($business);

    $invoice = eivPostInvoice($business, $product, $piece, $customer);

    post("/businesses/{$business->getKey()}/einvoice-submissions/sales_invoice/{$invoice->getKey()}/submit")
        ->assertRedirect();

    $submission = EinvoiceSubmission::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();

    expect($submission->channel)->toBe('b2c')
        ->and($submission->payload['buyer']['tin'])->toBeNull();
});

it('does not duplicate an external submission on a second submit (E13.5)', function (): void {
    [$business, $product, $piece, $customer] = eivBusiness();
    eivConnection($business);
    $fake = eivFake();

    $invoice = eivPostInvoice($business, $product, $piece, $customer);

    post("/businesses/{$business->getKey()}/einvoice-submissions/sales_invoice/{$invoice->getKey()}/submit")
        ->assertRedirect();
    post("/businesses/{$business->getKey()}/einvoice-submissions/sales_invoice/{$invoice->getKey()}/submit")
        ->assertRedirect();

    expect(EinvoiceSubmission::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(count($fake->submissions))->toBe(1);
});

it('retries a timeout with the same payload and no second submission (E13.5)', function (): void {
    [$business, $product, $piece, $customer] = eivBusiness();
    eivConnection($business);
    $fake = eivFake();
    $fake->failNextWithTimeout = true;

    $invoice = eivPostInvoice($business, $product, $piece, $customer);

    post("/businesses/{$business->getKey()}/einvoice-submissions/sales_invoice/{$invoice->getKey()}/submit")
        ->assertRedirect();

    $submission = EinvoiceSubmission::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();

    // The timeout left the submission submitted with no UUIDs.
    expect($submission->status)->toBe(EinvoiceSubmission::STATUS_SUBMITTED)
        ->and($submission->submission_uuid)->toBeNull()
        ->and($submission->attempts)->toBe(1);

    $result = app(RetryEinvoiceSubmissionsAction::class)($business);

    expect($result['retried'])->toBe(1);

    $submission->refresh();

    expect($submission->attempts)->toBe(2)
        ->and($submission->submission_uuid)->not->toBeNull()
        ->and($submission->last_error)->toBeNull()
        ->and(EinvoiceSubmission::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(count($fake->submissions))->toBe(1);
});

it('refuses a retry that comes back with a different submission UUID (E13.5)', function (): void {
    [$business, $product, $piece, $customer] = eivBusiness();
    eivConnection($business);
    $fake = eivFake();

    $invoice = eivPostInvoice($business, $product, $piece, $customer);

    post("/businesses/{$business->getKey()}/einvoice-submissions/sales_invoice/{$invoice->getKey()}/submit")
        ->assertRedirect();

    $submission = EinvoiceSubmission::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();

    $storedUuid = $submission->submission_uuid;

    // The deliberate-failure proof: with dedup off, the
    // gateway answers the retry with a NEW submission UUID
    // — a second external submission. The retry must refuse
    // to record it.
    $fake->deduplicate = false;

    $result = app(RetryEinvoiceSubmissionsAction::class)($business);

    expect($result['refused'])->toBe(1);

    $submission->refresh();

    expect($submission->submission_uuid)->toBe($storedUuid)
        ->and($submission->attempts)->toBe(1);

    // Restored: the same retry reuses the stored UUID.
    $fake->deduplicate = true;

    $result = app(RetryEinvoiceSubmissionsAction::class)($business);

    expect($result['retried'])->toBe(1);
});

it('records a rejection with the ETA error codes (E13.5)', function (): void {
    [$business, $product, $piece, $customer] = eivBusiness();
    eivConnection($business);
    $fake = eivFake();
    $fake->rejectNextWithCodes = ['E1001', 'E1007'];

    $invoice = eivPostInvoice($business, $product, $piece, $customer);

    post("/businesses/{$business->getKey()}/einvoice-submissions/sales_invoice/{$invoice->getKey()}/submit")
        ->assertRedirect();

    $submission = EinvoiceSubmission::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();

    expect($submission->status)->toBe(EinvoiceSubmission::STATUS_REJECTED)
        ->and($submission->last_error)->toContain('E1001')
        ->and($submission->last_error)->toContain('E1007');
});

it('refuses production without a signer (E13.6)', function (): void {
    [$business, $product, $piece, $customer] = eivBusiness();
    eivConnection($business, 'production');

    $invoice = eivPostInvoice($business, $product, $piece, $customer);

    post("/businesses/{$business->getKey()}/einvoice-submissions/sales_invoice/{$invoice->getKey()}/submit")
        ->assertSessionHasErrors('einvoice');

    expect(EinvoiceSubmission::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses a webhook with a bad signature and ignores an unknown status (E13.6)', function (): void {
    [$business, $product, $piece, $customer] = eivBusiness();
    eivConnection($business);

    $invoice = eivPostInvoice($business, $product, $piece, $customer);

    post("/businesses/{$business->getKey()}/einvoice-submissions/sales_invoice/{$invoice->getKey()}/submit")
        ->assertRedirect();

    $submission = EinvoiceSubmission::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();

    $handler = new TestHandler;
    Log::swap(new Logger('test', [$handler]));

    // A bad signature is refused with 401.
    postJson("/einvoice/webhooks/{$business->getKey()}", [
        'submissionUUID' => $submission->submission_uuid,
        'status' => 'cleared',
    ], ['X-ETA-Signature' => 'not-the-signature'])->assertStatus(401);

    // An unknown status is logged and ignored (200, no change).
    // postJson sends json_encode($data) as the body, so the
    // signature is computed over that exact string.
    $unknownBody = [
        'submissionUUID' => $submission->submission_uuid,
        'status' => 'something-the-system-does-not-know',
    ];
    $goodSignature = hash_hmac('sha256', (string) json_encode($unknownBody), 'webhook-secret-for-tests');

    postJson("/einvoice/webhooks/{$business->getKey()}", $unknownBody, [
        'X-ETA-Signature' => $goodSignature,
    ])->assertOk();

    $submission->refresh();

    expect($submission->status)->toBe(EinvoiceSubmission::STATUS_SUBMITTED)
        ->and($handler->hasWarningThatContains('einvoice.webhook_unknown_status'))->toBeTrue();

    // A valid signature with a known status clears it.
    $clearBody = [
        'submissionUUID' => $submission->submission_uuid,
        'status' => 'cleared',
        'qrCode' => 'eta-qr-webhook',
    ];
    $clearSignature = hash_hmac('sha256', (string) json_encode($clearBody), 'webhook-secret-for-tests');

    postJson("/einvoice/webhooks/{$business->getKey()}", $clearBody, [
        'X-ETA-Signature' => $clearSignature,
    ])->assertOk();

    $submission->refresh();

    expect($submission->status)->toBe(EinvoiceSubmission::STATUS_CLEARED)
        ->and($submission->qr_code)->toBe('eta-qr-webhook');

    // The same webhook again is a no-op.
    postJson("/einvoice/webhooks/{$business->getKey()}", $clearBody, [
        'X-ETA-Signature' => $clearSignature,
    ])->assertOk();

    expect($submission->refresh()->status)->toBe(EinvoiceSubmission::STATUS_CLEARED);
});

it('refuses the cashier on the e-invoice pages (E13.5)', function (): void {
    [$business] = eivBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');

    actingAs($cashier);

    get("/businesses/{$business->getKey()}/einvoice-submissions")->assertForbidden();
    get("/businesses/{$business->getKey()}/einvoice-connection")->assertForbidden();
});
