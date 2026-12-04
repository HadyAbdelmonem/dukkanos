<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Support\RoleTemplates;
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
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

/**
 * Profit visibility (F8.11, E8.17): the
 * invoice/line profit comes from the cost
 * snapshot, is shown only to permitted
 * roles (owner, manager, accountant), and
 * unauthorized page props, APIs and
 * endpoints do not expose cost or profit.
 */
beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with one STANDARD product priced 10.00 a piece in the seeded
 * Retail list (10 pieces = 100.00 + 14% tax = 114.00), 100 pieces on hand at
 * 6.00 average cost, the default payment methods, a funded cashbox, a
 * regular customer, and one user per role.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: User, 6: Product, 7: Unit, 8: Branch, 9: Warehouse, 10: Customer}
 */
function profBusiness(): array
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

    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);

    $warehouseUser = createUser();
    addMemberWithRole($warehouseUser, $business, RoleTemplates::TEMPLATE_WAREHOUSE);

    return [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer];
}

function profMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

function profCashbox(Business $business): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->firstOrFail();
}

/**
 * A posted invoice for $quantity pieces of the piece product (10.00 each,
 * 14% tax): 10 pieces = 114.00. $paid is the amount paid in the same checkout
 * (null = nothing paid, a credit sale).
 */
function profPostedInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity = '10', ?string $paid = null): SalesInvoice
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

    $splits = $paid !== null
        ? [[
            'payment_method_id' => (int) profMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) profCashbox($business)->getKey(),
            'amount' => $paid,
        ]]
        : [];

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => $splits,
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

function profDraftInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece): SalesInvoice
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ]);
    $response->assertCreated();

    return SalesInvoice::query()->findOrFail((int) $response->json('invoice.id'));
}

/**
 * A second product priced 20.00 a piece, 50 pieces on hand at 12.00
 * average cost — for the two-line profit test.
 */
function profSecondProduct(Business $business, Unit $piece): Product
{
    $owner = auth()->user();
    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    $product = createProduct(['business_id' => $business->getKey(), 'tax_class' => 'standard']);
    assignUnit($product, $piece, 'base', '1');

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '20.0000',
    ]);

    $warehouse = Warehouse::query()->where('business_id', $business->getKey())->firstOrFail();

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0002',
        'unit_quantity' => '50.000',
        'unit_cost' => '12.0000',
    ], $owner);

    return $product;
}

/**
 * A posted linked return of $quantity pieces against the invoice, settled
 * as credit (the return reverses value and cost; the invoice profit nets).
 */
function profReturnPosted(Business $business, SalesInvoice $invoice, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity): void
{
    $line = $invoice->lines()->firstOrFail();

    $response = postJson("/businesses/{$business->getKey()}/sales/returns", [
        'sales_invoice_id' => (int) $invoice->getKey(),
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'disposition' => 'restock',
        'reason' => 'Customer changed their mind',
        'lines' => [[
            'sales_invoice_line_id' => (int) $line->getKey(),
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => $quantity,
        ]],
    ]);
    $response->assertCreated();

    postJson("/businesses/{$business->getKey()}/sales/returns/".(int) $response->json('salesReturn.id').'/post', [
        'settlement' => 'credit',
    ])->assertOk();
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function profPreviewPayload(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
{
    return array_merge([
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $unit->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '50',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ], $overrides);
}

it('shows the invoice and line profit to the owner (E8.17)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = profBusiness();

    actingAs($owner);

    $invoice = profPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $lineId = (int) $invoice->lines()->firstOrFail()->getKey();

    // 10 pieces at 10.00, 14% tax: net 100.00, cost 10 x 6.00 = 60.00,
    // profit 40.00, margin 40.00%.
    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesInvoiceShow')
            ->where('profit.profit', '40.0000')
            ->where('profit.net_revenue', '100.0000')
            ->where('profit.cost', '60.0000')
            ->where('profit.margin_percent', '40.00')
            ->where("profit.lines.{$lineId}.profit", '40.0000')
            ->where("profit.lines.{$lineId}.cost", '60.0000')
            ->where('invoice.lines.0.cost_snapshot', '6.0000'));
});

it('hides profit and cost from the cashier (E8.17)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = profBusiness();

    actingAs($owner);
    $invoice = profPostedInvoice($business, $customer, $warehouse, $product, $piece);

    actingAs($cashier);

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesInvoiceShow')
            ->where('profit', null)
            ->missing('invoice.lines.0.cost_snapshot'));
});

it('shows the profit to the manager and the accountant (E8.17)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = profBusiness();

    actingAs($owner);
    $invoice = profPostedInvoice($business, $customer, $warehouse, $product, $piece);

    actingAs($manager);
    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('profit.profit', '40.0000'));

    actingAs($accountant);
    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('profit.profit', '40.0000'));
});

it('refuses the show page to the warehouse user (E8.17)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = profBusiness();

    actingAs($owner);
    $invoice = profPostedInvoice($business, $customer, $warehouse, $product, $piece);

    actingAs($warehouseUser);

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")->assertForbidden();
});

it('shows no profit for a draft invoice, even to the owner (E8.17)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = profBusiness();

    actingAs($owner);
    $invoice = profDraftInvoice($business, $customer, $warehouse, $product, $piece);

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('profit', null));
});

it('shows no profit for a cancelled invoice, even to the owner (E8.17)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = profBusiness();

    actingAs($owner);
    $invoice = profPostedInvoice($business, $customer, $warehouse, $product, $piece);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/cancel", [
        'cancel_reason' => 'Wrong customer',
    ])->assertOk();

    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('profit', null));
});

it('nets the profit of a posted return (E8.17)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = profBusiness();

    actingAs($owner);
    $invoice = profPostedInvoice($business, $customer, $warehouse, $product, $piece);
    profReturnPosted($business, $invoice, $customer, $warehouse, $product, $piece, '4');

    // 4 pieces back: value 40.00, cost 24.00 — the profit falls from
    // 40.00 to 24.00 on a net revenue of 60.00, margin still 40.00%.
    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('profit.profit', '24.0000')
            ->where('profit.net_revenue', '60.0000')
            ->where('profit.cost', '36.0000')
            ->where('profit.margin_percent', '40.00'));
});

it('computes the profit per line with different costs (E8.17)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = profBusiness();

    $productB = profSecondProduct($business, $piece);

    actingAs($owner);

    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '10',
            ],
            [
                'product_id' => (int) $productB->getKey(),
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '5',
            ],
        ],
    ]);
    $response->assertCreated();
    $invoiceId = (int) $response->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($invoiceId);
    $lines = $invoice->lines()->orderBy('id')->get();

    // Line A: net 100.00, cost 60.00, profit 40.00.
    // Line B: net 100.00, cost 60.00, profit 40.00.
    // Invoice: profit 80.00 on 200.00 net, margin 40.00%.
    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('profit.profit', '80.0000')
            ->where('profit.net_revenue', '200.0000')
            ->where('profit.cost', '120.0000')
            ->where('profit.margin_percent', '40.00')
            ->where('profit.lines.'.(int) $lines[0]->getKey().'.profit', '40.0000')
            ->where('profit.lines.'.(int) $lines[1]->getKey().'.profit', '40.0000'));
});

it('shows the profit column on the list to the owner and hides it from the cashier (E8.17)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = profBusiness();

    actingAs($owner);
    $invoice = profPostedInvoice($business, $customer, $warehouse, $product, $piece);

    get("/businesses/{$business->getKey()}/sales/invoices")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canViewProfit', true)
            ->where('invoices.data.0.profit.profit', '40.0000')
            ->where('invoices.data.0.profit.margin_percent', '40.00'));

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/sales/invoices")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canViewProfit', false)
            ->missing('invoices.data.0.profit'));
});

it('no longer exposes the cost snapshot on the returnable endpoint (E8.17)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = profBusiness();

    actingAs($owner);
    $invoice = profPostedInvoice($business, $customer, $warehouse, $product, $piece);

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/returnable")
        ->assertOk()
        ->assertJson(fn (AssertableJson $json) => $json
            ->has('lines', 1)
            ->missing('lines.0.cost_snapshot')
            ->where('lines.0.line_total', '114.0000')
            ->etc());
});

it('strips the average cost from the pricing preview for the cashier but keeps it for the owner (E8.17)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = profBusiness();

    // 2 pieces at 50% off = 5.00 a piece, below the 6.00 cost: the warn
    // policy flags it. The owner sees the cost; the cashier must not.
    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", profPreviewPayload($business, $warehouse, $customer, $product, $piece))
        ->assertOk()
        ->assertJsonPath('warnings.0.type', 'below_cost')
        ->assertJsonPath('warnings.0.average_cost', '6.0000');

    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", profPreviewPayload($business, $warehouse, $customer, $product, $piece))
        ->assertOk()
        ->assertJsonPath('warnings.0.type', 'below_cost')
        ->assertJson(fn (AssertableJson $json) => $json->missing('warnings.0.average_cost')->etc());
});
