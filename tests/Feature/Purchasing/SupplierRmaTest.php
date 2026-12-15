<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Purchasing\Actions\CloseSupplierRmaAction;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\CreateSupplierRmaAction;
use App\Modules\Purchasing\Actions\LogSupplierRmaAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\ResolveSupplierRmaAction;
use App\Modules\Purchasing\Actions\SendSupplierRmaAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierCredit;
use App\Modules\Purchasing\Models\SupplierRma;
use App\Modules\Purchasing\Services\RegisterPurchaseInvoiceAllocatable;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

/** @return array{0: Business, 1: User, 2: Warehouse, 3: Warehouse} */
function supplierRmaBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);
    $quarantine = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'warehouse_type' => Warehouse::TYPE_QUARANTINE,
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner, $warehouse, $quarantine];
}

/** @return array{0: Supplier, 1: PurchaseInvoice, 2: Product} */
function supplierRmaInvoice(Business $business, Warehouse $warehouse, User $owner, string $quantity = '10', string $cost = '25'): array
{
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => $quantity,
            'unit_cost' => $cost,
        ]],
    ], $owner);
    $invoice = app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'supplier-rma-'.$invoice->getKey(), $owner);

    return [$supplier, $invoice, $product];
}

/** @return array<string, mixed> */
function supplierRmaData(Supplier $supplier, Warehouse $warehouse, int $invoiceLineId, string $quantity = '4'): array
{
    return [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'reason' => 'defective batch',
        'lines' => [[
            'purchase_invoice_line_id' => $invoiceLineId,
            'unit_id' => null,
            'unit_quantity' => $quantity,
            'defect_description' => 'dead on arrival',
            'serial_number' => 'SN-123',
        ]],
    ];
}

/** @param array<string, mixed> $data */
function createSupplierRma(Business $business, PurchaseInvoice $invoice, array $data, User $owner): SupplierRma
{
    return app(CreateSupplierRmaAction::class)($business, $invoice, $data, $owner);
}

function supplierRmaOnHand(Business $business, Warehouse $warehouse, Product $product): string
{
    return (string) StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand;
}

it('runs the full lifecycle: log moves the goods to quarantine, replace stocks the replacement in, close ends it', function () {
    [$business, $owner, $warehouse, $quarantine] = supplierRmaBusiness();
    [$supplier, $invoice, $product] = supplierRmaInvoice($business, $warehouse, $owner);

    expect(supplierRmaOnHand($business, $warehouse, $product))->toBe('10.000');

    $rma = createSupplierRma($business, $invoice, supplierRmaData($supplier, $warehouse, (int) $invoice->lines->first()->getKey()), $owner);

    expect($rma->status)->toBe(SupplierRma::STATUS_DRAFT);

    // The draft claims nothing yet.
    expect(supplierRmaOnHand($business, $warehouse, $product))->toBe('10.000');

    $rma = app(LogSupplierRmaAction::class)($business, $rma, [], $owner);

    expect($rma->status)->toBe(SupplierRma::STATUS_LOGGED)
        ->and(supplierRmaOnHand($business, $warehouse, $product))->toBe('6.000')
        ->and(supplierRmaOnHand($business, $quarantine, $product))->toBe('4.000');

    $rma = app(SendSupplierRmaAction::class)($business, $rma, $owner);

    expect($rma->status)->toBe(SupplierRma::STATUS_SENT);

    $rma = app(ResolveSupplierRmaAction::class)($business, $rma, ['outcome' => 'replaced'], $owner);

    expect($rma->status)->toBe(SupplierRma::STATUS_REPLACED)
        ->and(supplierRmaOnHand($business, $warehouse, $product))->toBe('10.000')
        ->and(supplierRmaOnHand($business, $quarantine, $product))->toBe('0.000');

    $rma = app(CloseSupplierRmaAction::class)($business, $rma, $owner);

    expect($rma->status)->toBe(SupplierRma::STATUS_CLOSED);
});

it('credits the payable and writes the journal on the Credited outcome', function () {
    [$business, $owner, $warehouse, $quarantine] = supplierRmaBusiness();
    [$supplier, $invoice, $product] = supplierRmaInvoice($business, $warehouse, $owner);

    $rma = createSupplierRma($business, $invoice, supplierRmaData($supplier, $warehouse, (int) $invoice->lines->first()->getKey()), $owner);
    $rma = app(LogSupplierRmaAction::class)($business, $rma, [], $owner);
    $rma = app(SendSupplierRmaAction::class)($business, $rma, $owner);
    $rma = app(ResolveSupplierRmaAction::class)($business, $rma, ['outcome' => 'credited'], $owner);

    expect($rma->status)->toBe(SupplierRma::STATUS_CREDITED)
        ->and(supplierRmaOnHand($business, $quarantine, $product))->toBe('0.000');

    $credit = SupplierCredit::query()
        ->where('supplier_rma_id', $rma->getKey())
        ->firstOrFail();

    expect($credit->amount)->toBe('100.0000')
        ->and($credit->document_number)->toStartWith('CRN-');

    $entry = $credit->rma->lines->first()->invoiceLine->invoice->journalEntry();
    $journal = JournalEntry::query()
        ->where('source_type', 'supplier_rma_credit')
        ->where('source_id', $rma->getKey())
        ->firstOrFail();

    expect(BigDecimal::of($journal->lines()->sum('debit'))->toScale(4)->__toString())->toBe('100.0000')
        ->and(BigDecimal::of($journal->lines()->sum('credit'))->toScale(4)->__toString())->toBe('100.0000');

    // The payable is reduced: the
    // outstanding follows the credit.
    AllocatableDocumentRegistry::forgetAll();
    app(RegisterPurchaseInvoiceAllocatable::class)->register();
    $resolved = AllocatableDocumentRegistry::resolve($business, 'purchase_invoice', (int) $invoice->getKey());

    expect($resolved['total'])->toBe('150.0000');
});

it('returns the goods to sellable on Repaired and writes the write-off journal on Rejected', function () {
    [$business, $owner, $warehouse, $quarantine] = supplierRmaBusiness();
    [$supplier, $invoice, $product] = supplierRmaInvoice($business, $warehouse, $owner);

    $rma = createSupplierRma($business, $invoice, supplierRmaData($supplier, $warehouse, (int) $invoice->lines->first()->getKey()), $owner);
    $rma = app(LogSupplierRmaAction::class)($business, $rma, [], $owner);
    $rma = app(SendSupplierRmaAction::class)($business, $rma, $owner);
    $rma = app(ResolveSupplierRmaAction::class)($business, $rma, ['outcome' => 'repaired'], $owner);

    expect($rma->status)->toBe(SupplierRma::STATUS_REPAIRED)
        ->and(supplierRmaOnHand($business, $warehouse, $product))->toBe('10.000')
        ->and(supplierRmaOnHand($business, $quarantine, $product))->toBe('0.000');

    // A second RMA, rejected with a
    // write-off: the goods leave
    // quarantine and the journal writes
    // the loss off.
    $second = createSupplierRma($business, $invoice, supplierRmaData($supplier, $warehouse, (int) $invoice->lines->first()->getKey(), '3'), $owner);
    $second = app(LogSupplierRmaAction::class)($business, $second, [], $owner);
    $second = app(SendSupplierRmaAction::class)($business, $second, $owner);
    $second = app(ResolveSupplierRmaAction::class)($business, $second, ['outcome' => 'rejected', 'disposition' => 'write_off'], $owner);

    expect($second->status)->toBe(SupplierRma::STATUS_REJECTED)
        ->and($second->rejected_disposition)->toBe('write_off')
        ->and(supplierRmaOnHand($business, $quarantine, $product))->toBe('0.000')
        ->and(supplierRmaOnHand($business, $warehouse, $product))->toBe('7.000');

    $journal = JournalEntry::query()
        ->where('source_type', 'supplier_rma_write_off')
        ->where('source_id', $second->getKey())
        ->firstOrFail();

    expect(BigDecimal::of($journal->lines()->sum('debit'))->toScale(4)->__toString())->toBe('75.0000')
        ->and(BigDecimal::of($journal->lines()->sum('credit'))->toScale(4)->__toString())->toBe('75.0000');
});

it('refuses a quantity beyond the received quantity and a second claim on the same goods', function () {
    [$business, $owner, $warehouse, $quarantine] = supplierRmaBusiness();
    [$supplier, $invoice, $product] = supplierRmaInvoice($business, $warehouse, $owner);
    $lineId = (int) $invoice->lines->first()->getKey();

    $refused = false;

    try {
        createSupplierRma($business, $invoice, supplierRmaData($supplier, $warehouse, $lineId, '11'), $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();

    $rma = createSupplierRma($business, $invoice, supplierRmaData($supplier, $warehouse, $lineId, '6'), $owner);
    app(LogSupplierRmaAction::class)($business, $rma, [], $owner);

    $secondRefused = false;

    try {
        createSupplierRma($business, $invoice, supplierRmaData($supplier, $warehouse, $lineId, '5'), $owner);
    } catch (ValidationException) {
        $secondRefused = true;
    }

    expect($secondRefused)->toBeTrue();
});

it('refuses an RMA against a draft invoice and enforces the lifecycle order', function () {
    [$business, $owner, $warehouse, $quarantine] = supplierRmaBusiness();
    [$supplier, $invoice, $product] = supplierRmaInvoice($business, $warehouse, $owner);

    $draft = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '2',
            'unit_cost' => '25',
        ]],
    ], $owner);

    $refused = false;

    try {
        createSupplierRma($business, $draft, supplierRmaData($supplier, $warehouse, (int) $draft->lines->first()->getKey(), '1'), $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();

    $rma = createSupplierRma($business, $invoice, supplierRmaData($supplier, $warehouse, (int) $invoice->lines->first()->getKey()), $owner);

    $sendRefused = false;

    try {
        app(SendSupplierRmaAction::class)($business, $rma, $owner);
    } catch (ValidationException) {
        $sendRefused = true;
    }

    expect($sendRefused)->toBeTrue();

    $resolveRefused = false;

    try {
        app(ResolveSupplierRmaAction::class)($business, $rma, ['outcome' => 'replaced'], $owner);
    } catch (ValidationException) {
        $resolveRefused = true;
    }

    expect($resolveRefused)->toBeTrue();

    $closeRefused = false;

    try {
        app(CloseSupplierRmaAction::class)($business, $rma, $owner);
    } catch (ValidationException) {
        $closeRefused = true;
    }

    expect($closeRefused)->toBeTrue();
});

it('refuses logging past the warranty unless explicitly marked out-of-warranty', function () {
    [$business, $owner, $warehouse, $quarantine] = supplierRmaBusiness();
    [$supplier, $invoice, $product] = supplierRmaInvoice($business, $warehouse, $owner);

    $data = supplierRmaData($supplier, $warehouse, (int) $invoice->lines->first()->getKey());
    $data['warranty_until'] = CarbonImmutable::now()->subDays(5)->toDateString();

    $rma = createSupplierRma($business, $invoice, $data, $owner);

    $refused = false;

    try {
        app(LogSupplierRmaAction::class)($business, $rma, [], $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();

    $rma = app(LogSupplierRmaAction::class)($business, $rma, [
        'out_of_warranty' => true,
        'out_of_warranty_reason' => 'supplier accepted it anyway',
    ], $owner);

    expect($rma->status)->toBe(SupplierRma::STATUS_LOGGED)
        ->and($rma->out_of_warranty)->toBeTrue();
});

it('refuses a rejected outcome without a disposition and returns the goods to sellable for sell-as-is', function () {
    [$business, $owner, $warehouse, $quarantine] = supplierRmaBusiness();
    [$supplier, $invoice, $product] = supplierRmaInvoice($business, $warehouse, $owner);

    $rma = createSupplierRma($business, $invoice, supplierRmaData($supplier, $warehouse, (int) $invoice->lines->first()->getKey()), $owner);
    $rma = app(LogSupplierRmaAction::class)($business, $rma, [], $owner);
    $rma = app(SendSupplierRmaAction::class)($business, $rma, $owner);

    $refused = false;

    try {
        app(ResolveSupplierRmaAction::class)($business, $rma, ['outcome' => 'rejected'], $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();

    $rma = app(ResolveSupplierRmaAction::class)($business, $rma, ['outcome' => 'rejected', 'disposition' => 'sell_as_is'], $owner);

    expect($rma->status)->toBe(SupplierRma::STATUS_REJECTED)
        ->and(supplierRmaOnHand($business, $warehouse, $product))->toBe('10.000');
});

it('forbids a cashier from creating an RMA and shows the RMA form from a posted invoice', function () {
    [$business, $owner, $warehouse, $quarantine] = supplierRmaBusiness();
    [$supplier, $invoice, $product] = supplierRmaInvoice($business, $warehouse, $owner);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    post("/businesses/{$business->getKey()}/purchasing/rmas?purchase_invoice_id={$invoice->getKey()}", supplierRmaData($supplier, $warehouse, (int) $invoice->lines->first()->getKey()))
        ->assertStatus(403);

    actingAs($owner);

    get("/businesses/{$business->getKey()}/purchasing/rmas/create?purchase_invoice_id={$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/RmaForm')
            ->where('invoice.document_number', $invoice->document_number));
});

it('offers an invoice picker on direct create and builds the RMA from the picked invoice', function () {
    [$business, $owner, $warehouse, $quarantine] = supplierRmaBusiness();
    [$supplier, $invoice, $product] = supplierRmaInvoice($business, $warehouse, $owner);
    [$otherSupplier, $otherInvoice] = supplierRmaInvoice($business, $warehouse, $owner);

    // A draft invoice is never offered: an RMA claims posted lines only.
    $draft = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '2',
            'unit_cost' => '25',
        ]],
    ], $owner);

    get("/businesses/{$business->getKey()}/purchasing/rmas/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/RmaForm')
            ->where('invoice', null)
            ->has('pickerInvoices', 2)
            ->where('pickerInvoices.0.document_number', $otherInvoice->document_number)
            ->where('pickerInvoices.1.document_number', $invoice->document_number));

    // Filtering by supplier narrows the picker.
    get("/businesses/{$business->getKey()}/purchasing/rmas/create?picker_supplier_id={$supplier->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/RmaForm')
            ->has('pickerInvoices', 1)
            ->where('pickerInvoices.0.id', $invoice->getKey()));

    // Searching by document number narrows it too.
    get("/businesses/{$business->getKey()}/purchasing/rmas/create?picker_search={$invoice->document_number}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/RmaForm')
            ->has('pickerInvoices', 1)
            ->where('pickerInvoices.0.id', $invoice->getKey()));

    // Picking the invoice loads its lines with SKU, then the
    // store creates the RMA against that invoice.
    get("/businesses/{$business->getKey()}/purchasing/rmas/create?purchase_invoice_id={$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/RmaForm')
            ->where('invoice.supplier_name', $supplier->name)
            ->where('invoice.lines.0.sku', $product->sku)
            ->has('pickerInvoices', 0));

    post("/businesses/{$business->getKey()}/purchasing/rmas?purchase_invoice_id={$invoice->getKey()}",
        supplierRmaData($supplier, $warehouse, (int) $invoice->lines->first()->getKey()))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $rma = SupplierRma::query()->latest('id')->firstOrFail();

    expect($rma->supplier_id)->toBe($supplier->getKey())
        ->and($rma->lines()->firstOrFail()->purchase_invoice_line_id)
        ->toBe($invoice->lines->first()->getKey())
        ->and($draft->status)->toBe(PurchaseInvoice::STATUS_DRAFT);
});
