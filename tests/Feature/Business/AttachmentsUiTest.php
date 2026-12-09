<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Models\Expense;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\CreateInternalTransferAction;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\InternalTransfer;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\CreateSupplierRmaAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierRma;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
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
 * A business with the chart, periods, payment methods, a
 * cashbox + a bank account, a customer and a supplier.
 *
 * @return array{0: Business, 1: User, 2: CashAccount, 3: CashAccount, 4: Customer, 5: Supplier}
 */
function attBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    $cashbox = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    $bank = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_BANK]);
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $cashbox, $bank, $customer, $supplier];
}

function attCashMethod(Business $business): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();
}

/** A 100.00 receipt from the customer into the cashbox. */
function attPayment(Business $business, Customer $customer, CashAccount $cashbox, User $owner): Payment
{
    return app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => (int) $customer->getKey(),
        'total_amount' => '100.0000',
    ], [[
        'payment_method_id' => (int) attCashMethod($business)->getKey(),
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '100.0000',
    ]], [], 'att-payment-'.Str::uuid(), $owner);
}

/** A 50.00 internal transfer from the cashbox to the bank. */
function attTransfer(Business $business, CashAccount $cashbox, CashAccount $bank, User $owner): InternalTransfer
{
    return app(CreateInternalTransferAction::class)($business, [
        'from_account_id' => (int) $cashbox->getKey(),
        'to_account_id' => (int) $bank->getKey(),
        'amount' => '50.0000',
        'fee_amount' => '0.0000',
        'in_transit' => false,
    ], $owner);
}

/** A posted purchase invoice (10 × 25.00) for the supplier. */
function attPurchaseInvoice(Business $business, Supplier $supplier, User $owner): PurchaseInvoice
{
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => (int) $supplier->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '10',
            'unit_cost' => '25',
        ]],
    ], $owner);

    return app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'att-invoice-'.$invoice->getKey(), $owner);
}

/** An RMA for 4 defective pieces of the posted invoice. */
function attRma(Business $business, Supplier $supplier, PurchaseInvoice $invoice, User $owner): SupplierRma
{
    $warehouse = Warehouse::query()->where('business_id', $business->getKey())->firstOrFail();

    return app(CreateSupplierRmaAction::class)($business, $invoice, [
        'supplier_id' => (int) $supplier->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'reason' => 'defective batch',
        'lines' => [[
            'purchase_invoice_line_id' => (int) $invoice->lines()->firstOrFail()->getKey(),
            'unit_id' => null,
            'unit_quantity' => '4',
            'defect_description' => 'dead on arrival',
            'serial_number' => 'SN-123',
        ]],
    ], $owner);
}

/** A 500.00 rent expense. */
function attExpense(Business $business): Expense
{
    $account = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '5210')
        ->firstOrFail();

    post("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => (int) $account->getKey(),
        'total_amount' => '500.0000',
        'tax_amount' => '0.0000',
        'incurred_at' => '2026-12-02',
    ])->assertRedirect();

    return Expense::query()->latest('id')->firstOrFail();
}

/** A received cheque (no allocations). */
function attCheque(Business $business, Customer $customer): Cheque
{
    postJson("/businesses/{$business->getKey()}/cheques", [
        'direction' => 'received',
        'customer_id' => (int) $customer->getKey(),
        'bank_name' => 'البنك الأهلي',
        'cheque_number' => '100001',
        'amount' => '50.0000',
        'received_at' => '2026-12-02',
        'due_date' => '2026-12-10',
    ])->assertRedirect();

    return Cheque::query()->latest('id')->firstOrFail();
}

/** A well-formed fake PDF (the malformed-file check needs a real %PDF- header). */
function attPdf(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n%fake pdf content\n");
}

test('the payment show page carries the attachments section', function (): void {
    [$business, $owner, $cashbox, $bank, $customer] = attBusiness();
    $payment = attPayment($business, $customer, $cashbox, $owner);

    get("/businesses/{$business->getKey()}/payments/{$payment->getKey()}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('attachments')
            ->where('attachments', [])
            ->where('canUpload', true)
            ->where('canDelete', true));
});

test('a PDF uploads to a payment and shows on the next render', function (): void {
    [$business, $owner, $cashbox, $bank, $customer] = attBusiness();
    $payment = attPayment($business, $customer, $cashbox, $owner);

    post("/businesses/{$business->getKey()}/payments/{$payment->getKey()}/attachments", [
        'file' => attPdf(),
    ])->assertRedirect();

    $row = Attachment::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($row->attachable_type)->toBe(Payment::class)
        ->and($row->attachable_id)->toBe((int) $payment->getKey())
        ->and($row->original_name)->toBe('receipt.pdf')
        ->and(Storage::disk($row->disk)->exists($row->path))->toBeTrue();

    get("/businesses/{$business->getKey()}/payments/{$payment->getKey()}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('attachments', 1)
            ->where('attachments.0.original_name', 'receipt.pdf'));
});

test('a malformed file is refused on a payment', function (): void {
    [$business, $owner, $cashbox, $bank, $customer] = attBusiness();
    $payment = attPayment($business, $customer, $cashbox, $owner);

    post("/businesses/{$business->getKey()}/payments/{$payment->getKey()}/attachments", [
        'file' => UploadedFile::fake()->create('malware.pdf', 10, 'application/pdf'),
    ])->assertSessionHasErrors('file');

    expect(Attachment::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

test('a payment attachment deletes (soft) and strangers cannot upload', function (): void {
    [$business, $owner, $cashbox, $bank, $customer] = attBusiness();
    $payment = attPayment($business, $customer, $cashbox, $owner);

    post("/businesses/{$business->getKey()}/payments/{$payment->getKey()}/attachments", [
        'file' => attPdf(),
    ])->assertRedirect();

    $row = Attachment::query()->where('business_id', $business->getKey())->firstOrFail();

    delete("/businesses/{$business->getKey()}/payments/{$payment->getKey()}/attachments/{$row->getKey()}")
        ->assertRedirect();

    expect(Attachment::query()->where('business_id', $business->getKey())->count())->toBe(0)
        ->and(Attachment::withTrashed()->where('business_id', $business->getKey())->count())->toBe(1);

    // The cashier holds no attachments.upload: 403.
    $cashier = User::factory()->create();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    post("/businesses/{$business->getKey()}/payments/{$payment->getKey()}/attachments", [
        'file' => attPdf(),
    ])->assertForbidden();

    // An outsider: 404.
    actingAs(User::factory()->create());

    post("/businesses/{$business->getKey()}/payments/{$payment->getKey()}/attachments", [
        'file' => attPdf(),
    ])->assertNotFound();
});

test('a PDF uploads to an internal transfer and deletes', function (): void {
    [$business, $owner, $cashbox, $bank] = attBusiness();
    $transfer = attTransfer($business, $cashbox, $bank, $owner);

    get("/businesses/{$business->getKey()}/internal-transfers/{$transfer->getKey()}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('attachments')
            ->where('canUpload', true));

    post("/businesses/{$business->getKey()}/internal-transfers/{$transfer->getKey()}/attachments", [
        'file' => attPdf(),
    ])->assertRedirect();

    $row = Attachment::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($row->attachable_type)->toBe(InternalTransfer::class)
        ->and($row->attachable_id)->toBe((int) $transfer->getKey());

    delete("/businesses/{$business->getKey()}/internal-transfers/{$transfer->getKey()}/attachments/{$row->getKey()}")
        ->assertRedirect();

    expect(Attachment::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

test('a photo uploads to an RMA and deletes', function (): void {
    [$business, $owner, $cashbox, $bank, $customer, $supplier] = attBusiness();
    $invoice = attPurchaseInvoice($business, $supplier, $owner);
    $rma = attRma($business, $supplier, $invoice, $owner);

    get("/businesses/{$business->getKey()}/purchasing/rmas/{$rma->getKey()}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('attachments')
            ->where('canManage', true)
            ->where('canDelete', true));

    post("/businesses/{$business->getKey()}/purchasing/rmas/{$rma->getKey()}/attachments", [
        'file' => UploadedFile::fake()->image('defect.jpg'),
    ])->assertRedirect();

    $row = Attachment::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($row->attachable_type)->toBe(SupplierRma::class)
        ->and($row->attachable_id)->toBe((int) $rma->getKey())
        ->and($row->original_name)->toBe('defect.jpg');

    delete("/businesses/{$business->getKey()}/purchasing/rmas/{$rma->getKey()}/attachments/{$row->getKey()}")
        ->assertRedirect();

    expect(Attachment::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

test('the manager can upload to an RMA and delete (manager has every permission)', function (): void {
    [$business, $owner, $cashbox, $bank, $customer, $supplier] = attBusiness();
    $invoice = attPurchaseInvoice($business, $supplier, $owner);
    $rma = attRma($business, $supplier, $invoice, $owner);

    $manager = User::factory()->create();
    addMemberWithRole($manager, $business, 'manager');
    actingAs($manager);

    post("/businesses/{$business->getKey()}/purchasing/rmas/{$rma->getKey()}/attachments", [
        'file' => UploadedFile::fake()->image('defect.jpg'),
    ])->assertRedirect();

    $row = Attachment::query()->where('business_id', $business->getKey())->firstOrFail();

    delete("/businesses/{$business->getKey()}/purchasing/rmas/{$rma->getKey()}/attachments/{$row->getKey()}")
        ->assertRedirect();
});

test('the already-built surfaces still accept uploads: purchase invoice, expense, cheque', function (): void {
    [$business, $owner, $cashbox, $bank, $customer, $supplier] = attBusiness();
    $invoice = attPurchaseInvoice($business, $supplier, $owner);
    $expense = attExpense($business);
    $cheque = attCheque($business, $customer);

    post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}/attachments", [
        'file' => attPdf(),
    ])->assertRedirect();

    post("/businesses/{$business->getKey()}/expenses/{$expense->getKey()}/attachments", [
        'file' => attPdf(),
    ])->assertRedirect();

    post("/businesses/{$business->getKey()}/cheques/{$cheque->getKey()}/attachments", [
        'file' => attPdf(),
    ])->assertRedirect();

    expect(Attachment::query()->where('business_id', $business->getKey())->count())->toBe(3);
});
