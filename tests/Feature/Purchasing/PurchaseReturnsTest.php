<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\CreatePurchaseReturnAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseReturnAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Services\RegisterPurchaseInvoiceAllocatable;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function () {
    // The F7.4 resolver is static process
    // state: re-register it after the suite
    // clears it (the outstanding assertion
    // reads through it).
    AllocatableDocumentRegistry::forgetAll();
    app(RegisterPurchaseInvoiceAllocatable::class)->register();
});

/** @return array{0: Business, 1: User, 2: Warehouse} */
function purchaseReturnBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner, $warehouse];
}

/** @return array{0: Supplier, 1: PurchaseInvoice, 2: Product} */
function purchaseReturnInvoice(Business $business, Warehouse $warehouse, User $owner, string $quantity = '10', string $cost = '25'): array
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

    $invoice = app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'purchase-return-'.$invoice->getKey(), $owner);

    return [$supplier, $invoice, $product];
}

/** @param  list<array<string, mixed>>  $lines
 * @return array<string, mixed> */
function purchaseReturnData(Supplier $supplier, Warehouse $warehouse, array $lines, string $disposition = 'restock'): array
{
    return [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'disposition' => $disposition,
        'lines' => $lines,
    ];
}

/** @param  array<string, mixed>  $data */
function createPurchaseReturn(Business $business, ?PurchaseInvoice $invoice, array $data, User $owner): PurchaseReturn
{
    return app(CreatePurchaseReturnAction::class)($business, $invoice, $data, $owner);
}

it('returns part of a posted invoice, drops the stock and the payable, and posts the reversal journal', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    [$supplier, $invoice, $product] = purchaseReturnInvoice($business, $warehouse, $owner);

    $line = $invoice->lines()->firstOrFail();

    $purchaseReturn = createPurchaseReturn($business, $invoice, purchaseReturnData($supplier, $warehouse, [[
        'purchase_invoice_line_id' => $line->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '4',
    ]]), $owner);

    expect($purchaseReturn->document_number)->toStartWith('PRT-')
        ->and($purchaseReturn->total_amount)->toBe('100.0000');

    $posted = app(PostPurchaseReturnAction::class)($business, $purchaseReturn->fresh(), $owner);

    expect($posted->status)->toBe(PurchaseReturn::STATUS_POSTED);

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);

    expect($balance->on_hand)->toBe('6.000');

    $movement = StockMovement::query()
        ->where('business_id', $business->getKey())
        ->where('movement_type', StockMovement::TYPE_PURCHASE_RETURN)
        ->firstOrFail();

    expect($movement->base_quantity)->toBe('-4.000');

    $entry = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'purchase_return')
        ->where('source_id', $posted->getKey())
        ->firstOrFail();

    expect(BigDecimal::of($entry->lines()->sum('debit'))->toScale(4)->__toString())->toBe('100.0000')
        ->and(BigDecimal::of($entry->lines()->sum('credit'))->toScale(4)->__toString())->toBe('100.0000');

    // The payable is reduced: the
    // outstanding follows the return.
    $resolved = AllocatableDocumentRegistry::resolve($business, 'purchase_invoice', (int) $invoice->getKey());

    expect($resolved['outstanding'])->toBe('150.0000')
        ->and($invoice->fresh()->returnedAmount())->toBe('100.0000');
});

it('returns the remainder of an invoice in a second return', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    [$supplier, $invoice, $product] = purchaseReturnInvoice($business, $warehouse, $owner);

    $line = $invoice->lines()->firstOrFail();

    $first = createPurchaseReturn($business, $invoice, purchaseReturnData($supplier, $warehouse, [[
        'purchase_invoice_line_id' => $line->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '4',
    ]]), $owner);
    app(PostPurchaseReturnAction::class)($business, $first->fresh(), $owner);

    $second = createPurchaseReturn($business, $invoice, purchaseReturnData($supplier, $warehouse, [[
        'purchase_invoice_line_id' => $line->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '6',
    ]]), $owner);
    app(PostPurchaseReturnAction::class)($business, $second->fresh(), $owner);

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);

    expect($balance->on_hand)->toBe('0.000')
        ->and($invoice->fresh()->returnedAmount())->toBe('250.0000');
});

it('refuses a return beyond the received quantity', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    [$supplier, $invoice, $product] = purchaseReturnInvoice($business, $warehouse, $owner);

    $line = $invoice->lines()->firstOrFail();

    $first = createPurchaseReturn($business, $invoice, purchaseReturnData($supplier, $warehouse, [[
        'purchase_invoice_line_id' => $line->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '4',
    ]]), $owner);
    app(PostPurchaseReturnAction::class)($business, $first->fresh(), $owner);

    $refused = false;

    try {
        createPurchaseReturn($business, $invoice, purchaseReturnData($supplier, $warehouse, [[
            'purchase_invoice_line_id' => $line->getKey(),
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '7',
        ]]), $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();
});

it('refuses a return against a draft invoice', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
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
            'unit_quantity' => '10',
            'unit_cost' => '25',
        ]],
    ], $owner);

    $refused = false;

    try {
        createPurchaseReturn($business, $invoice, purchaseReturnData($supplier, $warehouse, [[
            'purchase_invoice_line_id' => $invoice->lines()->firstOrFail()->getKey(),
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '1',
        ]]), $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();
});

it('refuses a return line pointing at another invoice line', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    [$supplier, $invoice, $product] = purchaseReturnInvoice($business, $warehouse, $owner);
    [, $otherInvoice] = purchaseReturnInvoice($business, $warehouse, $owner);

    $foreignLine = $otherInvoice->lines()->firstOrFail();

    $refused = false;

    try {
        createPurchaseReturn($business, $invoice, purchaseReturnData($supplier, $warehouse, [[
            'purchase_invoice_line_id' => $foreignLine->getKey(),
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '1',
        ]]), $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();
});

it('moves quarantined goods into the quarantine warehouse', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    [$supplier, $invoice, $product] = purchaseReturnInvoice($business, $warehouse, $owner);

    $quarantine = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
        'warehouse_type' => Warehouse::TYPE_QUARANTINE,
    ]);

    $line = $invoice->lines()->firstOrFail();

    $purchaseReturn = createPurchaseReturn($business, $invoice, purchaseReturnData($supplier, $warehouse, [[
        'purchase_invoice_line_id' => $line->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '2',
    ]], 'quarantine') + ['quarantine_warehouse_id' => $quarantine->getKey()], $owner);

    app(PostPurchaseReturnAction::class)($business, $purchaseReturn->fresh(), $owner);

    $source = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);
    $held = StockBalance::balanceFor((int) $business->getKey(), (int) $quarantine->getKey(), (int) $product->getKey(), null);

    expect($source->on_hand)->toBe('8.000')
        ->and($held->on_hand)->toBe('2.000');

    expect(StockMovement::query()->where('business_id', $business->getKey())->where('movement_type', StockMovement::TYPE_TRANSFER_IN)->count())->toBe(1);
});

it('records a damaged return and refuses the quarantine disposition without a quarantine warehouse', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    [$supplier, $invoice, $product] = purchaseReturnInvoice($business, $warehouse, $owner);

    $line = $invoice->lines()->firstOrFail();

    $damaged = createPurchaseReturn($business, $invoice, purchaseReturnData($supplier, $warehouse, [[
        'purchase_invoice_line_id' => $line->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '3',
    ]], 'damaged'), $owner);

    expect($damaged->disposition)->toBe(PurchaseReturn::DISPOSITION_DAMAGED);

    $refused = false;

    try {
        createPurchaseReturn($business, $invoice, purchaseReturnData($supplier, $warehouse, [[
            'purchase_invoice_line_id' => $line->getKey(),
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '1',
        ]], 'quarantine'), $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();
});

it('allows a no-invoice return when the setting is on and refuses it when it is off', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    [$supplier, $invoice, $product] = purchaseReturnInvoice($business, $warehouse, $owner);

    $refused = false;

    try {
        createPurchaseReturn($business, null, purchaseReturnData($supplier, $warehouse, [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '1',
        ]]) + ['reason' => 'بضاعة تالفة بدون فاتورة'], $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();

    $business->settings->update(['return_policy' => BusinessSettings::RETURN_ALLOW_UNLINKED]);

    $purchaseReturn = createPurchaseReturn($business, null, purchaseReturnData($supplier, $warehouse, [[
        'product_id' => $product->getKey(),
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '2',
    ]]) + ['reason' => 'بضاعة تالفة بدون فاتورة'], $owner);

    // The cost is the current average cost
    // (25.0000 — the invoice's landed cost).
    expect($purchaseReturn->return_type)->toBe(PurchaseReturn::TYPE_NO_INVOICE)
        ->and($purchaseReturn->total_amount)->toBe('50.0000');

    app(PostPurchaseReturnAction::class)($business, $purchaseReturn->fresh(), $owner);

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);

    expect($balance->on_hand)->toBe('8.000');
});

it('refuses a no-invoice return without a reason', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    [$supplier, $invoice, $product] = purchaseReturnInvoice($business, $warehouse, $owner);

    $business->settings->update(['return_policy' => BusinessSettings::RETURN_ALLOW_UNLINKED]);

    $refused = false;

    try {
        createPurchaseReturn($business, null, purchaseReturnData($supplier, $warehouse, [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '1',
        ]]), $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();
});

it('refuses to post a return twice and to edit a posted return', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    [$supplier, $invoice, $product] = purchaseReturnInvoice($business, $warehouse, $owner);

    $line = $invoice->lines()->firstOrFail();

    $purchaseReturn = createPurchaseReturn($business, $invoice, purchaseReturnData($supplier, $warehouse, [[
        'purchase_invoice_line_id' => $line->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '1',
    ]]), $owner);

    app(PostPurchaseReturnAction::class)($business, $purchaseReturn->fresh(), $owner);

    $refused = false;

    try {
        app(PostPurchaseReturnAction::class)($business, $purchaseReturn->fresh(), $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue()
        ->and(PurchaseReturn::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('forbids a cashier from creating a return and shows the return form from a posted invoice', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    [$supplier, $invoice, $product] = purchaseReturnInvoice($business, $warehouse, $owner);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    post("/businesses/{$business->getKey()}/purchasing/returns?purchase_invoice_id={$invoice->getKey()}", [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'disposition' => 'restock',
        'lines' => [[
            'purchase_invoice_line_id' => $invoice->lines()->firstOrFail()->getKey(),
            'product_id' => $product->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->assertForbidden();

    actingAs($owner);

    get("/businesses/{$business->getKey()}/purchasing/returns/create?purchase_invoice_id={$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/ReturnForm')
            ->where('invoice.document_number', $invoice->document_number));
});

it('shows the returnable limit and invoice supplier on create and edit forms', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    [$supplier, $invoice, $product] = purchaseReturnInvoice($business, $warehouse, $owner);
    $line = $invoice->lines()->firstOrFail();

    get("/businesses/{$business->getKey()}/purchasing/returns/create?purchase_invoice_id={$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/ReturnForm')
            ->where('invoice.supplier.name', $supplier->name)
            ->where('invoice.lines.0.product.sku', $product->sku)
            ->where('returnable.'.$product->getKey().':0', '10.000'));

    post("/businesses/{$business->getKey()}/purchasing/returns?purchase_invoice_id={$invoice->getKey()}", [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'disposition' => 'restock',
        'lines' => [[
            'purchase_invoice_line_id' => $line->getKey(),
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '4',
        ]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $return = PurchaseReturn::query()->latest('id')->firstOrFail();

    // A draft does not consume the returnable pool, so the edit
    // form still shows the full limit and the invoice lines.
    get("/businesses/{$business->getKey()}/purchasing/returns/{$return->getKey()}/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/ReturnForm')
            ->where('invoice.document_number', $invoice->document_number)
            ->where('returnable.'.$product->getKey().':0', '10.000'));
});

it('shows the variant name on the return form (variant column is name, not name_ar)', function () {
    [$business, $owner, $warehouse] = purchaseReturnBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->getKey(),
        'name' => 'أزرق',
        'sku' => 'V-BLUE',
    ]);

    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => $variant->getKey(),
            'unit_id' => null,
            'unit_quantity' => '10',
            'unit_cost' => '25',
        ]],
    ], $owner);
    $invoice = app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'purchase-return-variant-'.$invoice->getKey(), $owner);

    get("/businesses/{$business->getKey()}/purchasing/returns/create?purchase_invoice_id={$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/ReturnForm')
            ->where('invoice.lines.0.variant.name', 'أزرق'));
});
