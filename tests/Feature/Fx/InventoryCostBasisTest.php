<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Fx\Actions\RecordExchangeRateAction;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Purchasing\Actions\CreatePurchaseReturnAction;
use App\Modules\Purchasing\Actions\PostPurchaseReturnAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-05 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User, 2: Warehouse} */
function fxiBusiness(): array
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
    app(SeedDefaultPaymentMethodsAction::class)($business);

    return [$business, $owner, $warehouse];
}

function fxiRate(Business $business, User $actor, string $currency, string $rate, string $from): void
{
    app(RecordExchangeRateAction::class)(
        $business,
        $currency,
        $rate,
        CarbonImmutable::parse($from),
        $actor,
    );
}

/** SQLite returns a SUM without the decimal scale — normalize it. */
function fxiScaled(string|float|int $value): string
{
    return (string) BigDecimal::of((string) $value)->toScale(4);
}

/**
 * The base (debit − credit) balance of a role's GL account.
 */
function fxiGlBalance(Business $business, string $role): string
{
    $account = AccountMappingResolver::accountFor($business, $role);

    expect($account)->not->toBeNull();

    return fxiScaled(JournalEntryLine::query()
        ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
        ->where('journal_entries.business_id', $business->getKey())
        ->where('journal_entries.status', JournalEntry::STATUS_POSTED)
        ->where('journal_entry_lines.gl_account_id', $account->getKey())
        ->selectRaw('COALESCE(SUM(base_debit) - SUM(base_credit), 0) as balance')
        ->value('balance'));
}

/**
 * A business with a USD-priced product (2000.00 a piece in the
 * Retail list), a customer, and USD 48.50 recorded from
 * 2026-12-01. No stock yet — the tests buy it with USD invoices.
 *
 * @return array{0: Business, 1: User, 2: Warehouse, 3: Customer, 4: Product, 5: Unit}
 */
function fxiSalesBusiness(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '2000.0000',
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    fxiRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $warehouse, $customer, $product, $piece];
}

/** A posted purchase invoice for 10 pieces at the given unit cost and currency. */
function fxiBuy(Business $business, Supplier $supplier, Warehouse $warehouse, int $productId, string $unitCost, string $currency, ?int $unitId = null): PurchaseInvoice
{
    $payload = [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'freight_amount' => '0',
        'freight_allocation' => 'by_value',
        'discount_amount' => '0',
        'is_tax_inclusive' => false,
        'notes' => null,
        'currency' => $currency,
        'lines' => [[
            'product_id' => $productId,
            'variant_id' => null,
            'unit_id' => $unitId,
            'unit_quantity' => '10',
            'unit_cost' => $unitCost,
            'discount_amount' => '0',
        ]],
    ];

    post("/businesses/{$business->getKey()}/purchasing/invoices", $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();

    post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}/post", [
        'idempotency_key' => 'fxi-post-'.$invoice->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    return $invoice->refresh();
}

/** The receipt movement written for an invoice, in posting order. */
function fxiReceiptMovement(Business $business, PurchaseInvoice $invoice): StockMovement
{
    return StockMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'purchase_invoice')
        ->where('source_id', $invoice->getKey())
        ->where('movement_type', StockMovement::TYPE_PURCHASE_RECEIPT)
        ->orderBy('id')
        ->firstOrFail();
}

/** A posted credit sale of $quantity pieces. */
function fxiSell(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity): SalesInvoice
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => $quantity,
        ]],
    ]);
    $response->assertCreated();
    $invoiceId = (int) $response->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

it('capitalizes a foreign receipt into base currency at its transaction rate', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxiSalesBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = fxiBuy($business, $supplier, $warehouse, $product->getKey(), '25', 'USD', $piece->getKey());

    $movement = fxiReceiptMovement($business, $invoice);

    // 25.0000 USD x 48.50 = 1212.5000 EGP per piece.
    expect((string) $movement->unit_cost)->toBe('1212.5000');

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);

    expect($balance->on_hand)->toBe('10.000')
        ->and((string) $balance->average_cost)->toBe('1212.5000');

    // Stock value (10 x 1212.50) equals the inventory GL.
    expect(fxiScaled((string) BigDecimal::of((string) $balance->average_cost)->multipliedBy(BigDecimal::of((string) $balance->on_hand))))->toBe('12125.0000')
        ->and(fxiGlBalance($business, 'inventory'))->toBe('12125.0000');
});

it('keeps the moving weighted average correct across rate changes', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxiSalesBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    fxiBuy($business, $supplier, $warehouse, $product->getKey(), '25', 'USD', $piece->getKey());

    fxiRate($business, $owner, 'USD', '50.25000000', '2026-12-05');

    $second = fxiBuy($business, $supplier, $warehouse, $product->getKey(), '25', 'USD', $piece->getKey());

    expect((string) fxiReceiptMovement($business, $second)->unit_cost)->toBe('1256.2500');

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);

    // (10 x 1212.50 + 10 x 1256.25) / 20 = 1234.3750.
    expect($balance->on_hand)->toBe('20.000')
        ->and((string) $balance->average_cost)->toBe('1234.3750');

    expect(fxiGlBalance($business, 'inventory'))->toBe('24687.5000');
});

it('prices a partial sale at the moving average and keeps the GL in step', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxiSalesBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    fxiBuy($business, $supplier, $warehouse, $product->getKey(), '25', 'USD', $piece->getKey());

    fxiRate($business, $owner, 'USD', '50.25000000', '2026-12-05');

    fxiBuy($business, $supplier, $warehouse, $product->getKey(), '25', 'USD', $piece->getKey());

    $sale = fxiSell($business, $customer, $warehouse, $product, $piece, '5');

    // COGS = 5 x 1234.3750 = 6171.8750.
    expect(fxiGlBalance($business, 'cogs'))->toBe('6171.8750');

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);

    expect($balance->on_hand)->toBe('15.000')
        ->and((string) $balance->average_cost)->toBe('1234.3750');

    // Remaining stock value (15 x 1234.3750) equals the inventory GL.
    expect(fxiScaled((string) BigDecimal::of((string) $balance->average_cost)->multipliedBy(BigDecimal::of((string) $balance->on_hand))))->toBe('18515.6250')
        ->and(fxiGlBalance($business, 'inventory'))->toBe('18515.6250');

    // The issue movement carries the average as its cost.
    $issue = StockMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_invoice')
        ->where('source_id', $sale->getKey())
        ->orderBy('id')
        ->firstOrFail();

    expect((string) $issue->unit_cost)->toBe('1234.3750');
});

it('leaves the base-currency case unchanged', function (): void {
    [$business, $owner, $warehouse] = fxiBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $invoice = fxiBuy($business, $supplier, $warehouse, $product->getKey(), '25', 'EGP');

    expect((string) fxiReceiptMovement($business, $invoice)->unit_cost)->toBe('25.0000');

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);

    expect((string) $balance->average_cost)->toBe('25.0000')
        ->and(fxiGlBalance($business, 'inventory'))->toBe('250.0000');
});

it('moves quarantined goods into the quarantine warehouse at the base cost', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxiSalesBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = fxiBuy($business, $supplier, $warehouse, $product->getKey(), '25', 'USD', $piece->getKey());

    $quarantine = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
        'warehouse_type' => Warehouse::TYPE_QUARANTINE,
    ]);

    $line = $invoice->lines()->firstOrFail();

    $purchaseReturn = app(CreatePurchaseReturnAction::class)($business, $invoice, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'disposition' => 'quarantine',
        'quarantine_warehouse_id' => $quarantine->getKey(),
        'lines' => [[
            'purchase_invoice_line_id' => $line->getKey(),
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '2',
        ]],
    ], $owner);

    app(PostPurchaseReturnAction::class)($business, $purchaseReturn->fresh(), $owner);

    $held = StockBalance::balanceFor((int) $business->getKey(), (int) $quarantine->getKey(), (int) $product->getKey(), null);

    expect($held->on_hand)->toBe('2.000')
        ->and((string) $held->average_cost)->toBe('1212.5000');
});

it('keeps cost basis tenant-isolated', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxiSalesBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    fxiBuy($business, $supplier, $warehouse, $product->getKey(), '25', 'USD', $piece->getKey());

    [$otherBusiness, $otherOwner, $otherWarehouse] = fxiBusiness();

    expect(StockBalance::query()->where('business_id', $otherBusiness->getKey())->count())->toBe(0)
        ->and(fxiGlBalance($otherBusiness, 'inventory'))->toBe('0.0000');
});
