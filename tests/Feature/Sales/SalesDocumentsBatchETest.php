<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\Warranty;
use App\Modules\Sales\Services\CollectionAgingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

/**
 * Batch E — sales documents leftovers: invoice due date (stored
 * wins in aging), order delivery date + negotiated price /
 * discount type-value, return server preview, warranty filters.
 *
 * @return array{0: Business, 1: User, 2: User, 3: Warehouse, 4: Customer, 5: Product, 6: Unit}
 */
function beBusiness(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['tax_class' => 'exempt']);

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
        'source_number' => 'PUR-BE-1',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'credit_limit' => '100000.0000',
        'payment_terms_days' => 30,
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    return [$business, $owner, $cashier, $warehouse, $customer, $product, $piece];
}

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('stores an explicit due date on a credit invoice and aging respects it over derived terms', function (): void {
    [$business, $owner, $cashier, $warehouse, $customer, $product, $piece] = beBusiness();

    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'payment_type' => 'credit',
        'due_date' => '2026-12-10',
        'submit_action' => 'post',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ])->assertCreated();

    $invoice = SalesInvoice::query()->findOrFail($response->json('invoice.id'));

    expect($invoice->due_date?->toDateString())->toBe('2026-12-10')
        // Derived would be posted 2026-12-02 + 30 days = 2027-01-01.
        ->and(CollectionAgingService::dueDateFor($invoice, $customer))->toBe('2026-12-10');

    // On 2026-12-20 the stored date makes it overdue even
    // though the derived date would not.
    $rows = app(CollectionAgingService::class)
        ->overdueRows($business, CarbonImmutable::parse('2026-12-20'));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['oldest_due_date'])->toBe('2026-12-10')
        ->and($rows[0]['max_age_days'])->toBe(10);
});

it('derives the due date from payment terms when none is stored and nulls it for cash', function (): void {
    [$business, $owner, $cashier, $warehouse, $customer, $product, $piece] = beBusiness();

    $credit = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'payment_type' => 'credit',
        'submit_action' => 'post',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->assertCreated();

    $invoice = SalesInvoice::query()->findOrFail($credit->json('invoice.id'));

    expect($invoice->due_date)->toBeNull()
        ->and(CollectionAgingService::dueDateFor($invoice, $customer))->toBe('2027-01-01');

    $cash = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'payment_type' => 'cash',
        'due_date' => '2026-12-10',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->assertCreated();

    expect(SalesInvoice::query()->findOrFail($cash->json('invoice.id'))->due_date)->toBeNull();
});

it('stores order delivery date, negotiated price and discount type/value', function (): void {
    [$business, $owner, $cashier, $warehouse, $customer, $product, $piece] = beBusiness();

    $response = postJson("/businesses/{$business->getKey()}/sales/orders", [
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'delivery_date' => '2026-12-15',
        'invoice_discount_type' => 'percent',
        'invoice_discount_value' => '10',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '10',
            'unit_price_override' => '12',
            'discount_type' => 'amount',
            'discount_amount' => '20',
        ]],
    ])->assertCreated();

    $order = SalesOrder::query()->with('lines')->findOrFail($response->json('order.id'));

    // 10 x 12 = 120, line amount discount 20 -> 100,
    // order percent discount 10% -> 90 (tax exempt).
    expect($order->delivery_date?->toDateString())->toBe('2026-12-15')
        ->and($order->invoice_discount_type)->toBe('percent')
        ->and((string) $order->invoice_discount_value)->toBe('10.0000')
        ->and((string) $order->total_amount)->toBe('90.0000')
        ->and((string) $order->lines->first()->unit_price_override)->toBe('12.0000')
        ->and($order->lines->first()->discount_type)->toBe('amount');
});

it('refuses an order price override from a cashier without sales.edit_price', function (): void {
    [$business, $owner, $cashier, $warehouse, $customer, $product, $piece] = beBusiness();

    actingAs($cashier);

    postJson("/businesses/{$business->getKey()}/sales/orders", [
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '1',
            'unit_price_override' => '12',
        ]],
    ])->assertUnprocessable();

    expect(SalesOrder::query()->count())->toBe(0);
});

it('previews a return value, tax and unit price server-side without writing', function (): void {
    [$business, $owner, $cashier, $warehouse, $customer, $product, $piece] = beBusiness();

    $invoiceResponse = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'payment_type' => 'credit',
        'submit_action' => 'post',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ])->assertCreated();

    $invoice = SalesInvoice::query()->with('lines')->findOrFail($invoiceResponse->json('invoice.id'));

    $preview = postJson("/businesses/{$business->getKey()}/sales/returns/preview", [
        'sales_invoice_id' => $invoice->getKey(),
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'disposition' => 'restock',
        'lines' => [[
            'sales_invoice_line_id' => $invoice->lines->first()->getKey(),
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '4',
        ]],
    ])->assertOk();

    // 4 of 10 pieces at 10.00, tax exempt.
    expect($preview->json('total'))->toBe('40.00')
        ->and($preview->json('tax'))->toBe('0.00')
        ->and($preview->json('lines.0.unit_price'))->toBe('10.0000')
        ->and(SalesReturn::query()->count())->toBe(0);
});

it('filters warranties by customer, product and expiry range', function (): void {
    [$business, $owner, $cashier, $warehouse, $customer, $product, $piece] = beBusiness();

    $invoiceResponse = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'payment_type' => 'credit',
        'submit_action' => 'post',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->assertCreated();

    $invoice = SalesInvoice::query()->with('lines')->findOrFail($invoiceResponse->json('invoice.id'));

    $warranty = Warranty::create([
        'business_id' => $business->getKey(),
        'customer_id' => $customer->getKey(),
        'sales_invoice_id' => $invoice->getKey(),
        'sales_invoice_line_id' => $invoice->lines->first()->getKey(),
        'product_id' => $product->getKey(),
        'warranty_number' => 'WR-BE-1',
        'coverage_start_date' => '2026-12-02',
        'coverage_end_date' => '2027-12-02',
        'status' => 'active',
    ]);

    $otherCustomer = Customer::factory()->create(['business_id' => $business->getKey()]);

    get("/businesses/{$business->getKey()}/sales/warranties?customer_id={$customer->getKey()}&product_id={$product->getKey()}&expiry_from=2027-01-01&expiry_to=2027-12-31")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('warranties.data.0.id', (int) $warranty->getKey())
            ->has('warranties.data', 1));

    get("/businesses/{$business->getKey()}/sales/warranties?customer_id={$otherCustomer->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('warranties.data', 0));

    get("/businesses/{$business->getKey()}/sales/warranties?expiry_to=2027-01-01")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('warranties.data', 0));
});

it('stores quotation payment and delivery terms', function (): void {
    [$business, $owner, $cashier, $warehouse, $customer, $product, $piece] = beBusiness();

    $response = postJson("/businesses/{$business->getKey()}/sales/quotations", [
        'customer_id' => $customer->getKey(),
        'valid_until' => '2026-12-31',
        'payment_terms' => '50% مقدمًا',
        'delivery_terms' => 'التسليم خلال أسبوع',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->assertCreated();

    $quotation = Quotation::query()->findOrFail($response->json('quotation.id'));

    expect($quotation->payment_terms)->toBe('50% مقدمًا')
        ->and($quotation->delivery_terms)->toBe('التسليم خلال أسبوع');
});
