<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Actions\CreateExpenseAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\Permission;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectBoqLine;
use App\Modules\Projects\Services\ProjectFulfillmentService;
use App\Modules\Projects\Services\ProjectStatementService;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Sales\Actions\ConvertQuotationToOrderAction;
use App\Modules\Sales\Actions\CreateSalesInvoiceAction;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/**
 * Projects + BOQ (F15.2): the project entity, BOQ lines, the
 * BOQ → quotation → order → invoice chain (the project is
 * carried, a mismatch is refused), progressive fulfillment
 * (posted invoices deliver, returns take back), the statement
 * + profitability (received never enters the profit), closing
 * blocks new links, the `projects.manage` gate, and tenant
 * isolation.
 */
beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-05 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with one product priced 10.00 a piece in the seeded
 * Retail list, the default payment methods, a funded cashbox and
 * instapay account, a regular customer, a cashier and a manager.
 * The product has NO tax class and NO tax rate exists, so a
 * posted invoice of 10 pieces is exactly 100.00.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: Product, 5: Unit, 6: Warehouse, 7: Customer}
 */
function prjBusiness(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['barcode' => '6221234567890']);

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

    app(SeedDefaultPaymentMethodsAction::class)($business);

    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_INSTAPAY,
        'opening_balance' => '1000.0000',
    ]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer];
}

/** Buys 100 pieces at 6.00 (exactly 600.00, no VAT) via a purchase invoice. */
function prjBuy(Business $business, User $owner, Warehouse $warehouse, Product $product, Unit $piece): void
{
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'freight_amount' => '0',
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '100',
            'unit_cost' => '6.0000',
        ]],
    ], $owner);

    app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'prj-buy-'.$invoice->getKey(), $owner);
}

function prjMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

function prjAccount(Business $business, string $type): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', $type)
        ->firstOrFail();
}

function prjCategory(Business $business, string $code): ChartOfAccount
{
    return ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

/** Creates a project (code PRJ-0001) with one BOQ line: 10 pieces at 10.00. */
function prjProject(Business $business, Customer $customer, Product $product, Unit $piece): Project
{
    $response = post("/businesses/{$business->getKey()}/projects", [
        'customer_id' => (int) $customer->getKey(),
        'name' => 'Villa wiring — phase 1',
        'site_address' => 'Fayoum, plot 12',
        'start_date' => '2026-12-01',
        'expected_end_date' => '2027-02-01',
    ]);
    $response->assertRedirect();

    $project = Project::query()->where('business_id', $business->getKey())->firstOrFail();

    post("/businesses/{$business->getKey()}/projects/{$project->getKey()}/boq-lines", [
        'product_id' => (int) $product->getKey(),
        'description' => 'Copper wire 3mm',
        'unit_id' => (int) $piece->getKey(),
        'quantity' => '10',
        'unit_price' => '10.0000',
    ])->assertRedirect();

    return $project->fresh();
}

/** A posted invoice for 10 pieces (exactly 100.00, no tax), optionally linked to a project. */
function prjPostedInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, ?int $projectId = null): SalesInvoice
{
    $payload = [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ];

    if ($projectId !== null) {
        $payload['project_id'] = $projectId;
    }

    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", $payload);
    $response->assertCreated();
    $invoiceId = (int) $response->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** Posts a sales return of $quantity pieces against the invoice (restock). */
function prjReturn(Business $business, SalesInvoice $invoice, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity): SalesReturn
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
    $returnId = (int) $response->json('salesReturn.id');

    postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/post", [])
        ->assertOk();

    return SalesReturn::query()->findOrFail($returnId);
}

/** A receipt of $amount against one sales invoice, from the instapay account. */
function prjReceive(Business $business, User $owner, Customer $customer, SalesInvoice $invoice, string $amount, string $key): void
{
    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => $amount,
    ], [[
        'payment_method_id' => prjMethod($business, 'instapay')->getKey(),
        'cash_account_id' => prjAccount($business, CashAccount::TYPE_INSTAPAY)->getKey(),
        'amount' => $amount,
        'external_reference' => 'INSTAPAY-REF-1',
    ]], [[
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => $amount,
    ]], $key, $owner);
}

test('a project is created with a BOQ line and the code is sequential', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();

    $project = prjProject($business, $customer, $product, $piece);

    expect($project->code)->toBe('PRJ-0001')
        ->and($project->status)->toBe(Project::STATUS_ACTIVE)
        ->and($project->customer_id)->toBe((int) $customer->getKey());

    $line = ProjectBoqLine::query()->where('project_id', $project->getKey())->firstOrFail();

    expect($line->description)->toBe('Copper wire 3mm')
        ->and((string) $line->quantity)->toBe('10.000')
        ->and((string) $line->unit_price)->toBe('10.0000');

    $response = get("/businesses/{$business->getKey()}/projects/{$project->getKey()}");
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('project.code', 'PRJ-0001')
        ->where('boq.0.description', 'Copper wire 3mm')
        ->where('boq.0.product_name', $product->name_ar)
        ->where('boq.0.ordered', '10.000')
        ->where('boq.0.delivered', '0.000')
        ->where('boq.0.status', 'pending'));
});

test('the BOQ converts to a quotation priced at the BOQ price', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();

    $project = prjProject($business, $customer, $product, $piece);

    $response = post("/businesses/{$business->getKey()}/projects/{$project->getKey()}/from-boq");
    $response->assertRedirect();

    $quotation = Quotation::query()->where('project_id', $project->getKey())->firstOrFail();

    expect($quotation->status)->toBe(Quotation::STATUS_DRAFT)
        ->and((string) $quotation->total_amount)->toBe('100.0000')
        ->and((int) $quotation->customer_id)->toBe((int) $customer->getKey());

    $line = $quotation->lines()->firstOrFail();

    expect((int) $line->product_id)->toBe((int) $product->getKey())
        ->and((string) $line->unit_price)->toBe('10.0000')
        ->and((string) $line->unit_quantity)->toBe('10.000');
});

test('the project is carried through quotation to order to invoice', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();
    prjBuy($business, $owner, $warehouse, $product, $piece);

    $project = prjProject($business, $customer, $product, $piece);

    post("/businesses/{$business->getKey()}/projects/{$project->getKey()}/from-boq")->assertRedirect();
    $quotation = Quotation::query()->where('project_id', $project->getKey())->firstOrFail();

    // Accept the quotation, then convert it to an order.
    $quotation->update(['status' => Quotation::STATUS_ACCEPTED]);

    $order = app(ConvertQuotationToOrderAction::class)($business, $quotation->fresh(), [
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    expect((int) $order->project_id)->toBe((int) $project->getKey())
        ->and((int) $order->quotation_id)->toBe((int) $quotation->getKey());

    $invoice = app(CreateSalesInvoiceAction::class)($business, [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'sales_order_id' => (int) $order->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ], $owner);

    expect((int) $invoice->project_id)->toBe((int) $project->getKey());
});

test('a posted invoice fulfills the BOQ and a return takes back', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();
    prjBuy($business, $owner, $warehouse, $product, $piece);

    $project = prjProject($business, $customer, $product, $piece);
    $invoice = prjPostedInvoice($business, $customer, $warehouse, $product, $piece, (int) $project->getKey());

    $progress = app(ProjectFulfillmentService::class)->lineProgress($project->fresh());

    expect($progress)->toHaveCount(1)
        ->and($progress[0]['ordered'])->toBe('10.000')
        ->and($progress[0]['delivered'])->toBe('10.000')
        ->and($progress[0]['remaining'])->toBe('0.000')
        ->and($progress[0]['status'])->toBe('fulfilled');

    prjReturn($business, $invoice, $customer, $warehouse, $product, $piece, '4');

    $progress = app(ProjectFulfillmentService::class)->lineProgress($project->fresh());

    expect($progress[0]['delivered'])->toBe('6.000')
        ->and($progress[0]['remaining'])->toBe('4.000')
        ->and($progress[0]['status'])->toBe('partial');

    $totals = app(ProjectFulfillmentService::class)->totals($project->fresh());

    expect($totals['ordered'])->toBe('10.000')
        ->and($totals['delivered'])->toBe('6.000')
        ->and($totals['fulfilled_lines'])->toBe(0)
        ->and($totals['total_lines'])->toBe(1);
});

test('an explicit project that disagrees with the inherited one is refused', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();
    prjBuy($business, $owner, $warehouse, $product, $piece);

    $projectA = prjProject($business, $customer, $product, $piece);

    $projectB = Project::query()->where('business_id', $business->getKey())->where('id', '!=', $projectA->getKey())->first();
    if ($projectB === null) {
        post("/businesses/{$business->getKey()}/projects", [
            'customer_id' => (int) $customer->getKey(),
            'name' => 'Second job',
        ])->assertRedirect();
        $projectB = Project::query()->where('business_id', $business->getKey())->orderByDesc('id')->firstOrFail();
    }

    post("/businesses/{$business->getKey()}/projects/{$projectA->getKey()}/from-boq")->assertRedirect();
    $quotation = Quotation::query()->where('project_id', $projectA->getKey())->firstOrFail();
    $quotation->update(['status' => Quotation::STATUS_ACCEPTED]);

    $order = app(ConvertQuotationToOrderAction::class)($business, $quotation->fresh(), [
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    expect(fn () => app(CreateSalesInvoiceAction::class)($business, [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'sales_order_id' => (int) $order->getKey(),
        'project_id' => (int) $projectB->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ], $owner))->toThrow(ValidationException::class);
});

test('the statement reconciles and the receipt never enters the profit', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();
    prjBuy($business, $owner, $warehouse, $product, $piece);

    $project = prjProject($business, $customer, $product, $piece);
    $invoice = prjPostedInvoice($business, $customer, $warehouse, $product, $piece, (int) $project->getKey());

    // Billed 100.00, COGS 60.00 (10 x 6.00), expense 10.00 -> profit 30.00.
    app(CreateExpenseAction::class)($business, [
        'gl_account_id' => prjCategory($business, '5210')->getKey(),
        'total_amount' => '10.0000',
        'tax_amount' => '0.0000',
        'incurred_at' => '2026-12-05',
        'project_id' => (int) $project->getKey(),
    ], $owner);

    $statement = app(ProjectStatementService::class)->statement($project->fresh());

    expect($statement['billed'])->toBe('100.0000')
        ->and($statement['returns'])->toBe('0.0000')
        ->and($statement['cogs'])->toBe('60.0000')
        ->and($statement['expenses'])->toBe('10.0000')
        ->and($statement['received'])->toBe('0.0000')
        ->and($statement['profit'])->toBe('30.0000');

    prjReceive($business, $owner, $customer, $invoice, '40.0000', 'prj-rec-'.$invoice->getKey());

    $statement = app(ProjectStatementService::class)->statement($project->fresh());

    expect($statement['received'])->toBe('40.0000')
        ->and($statement['profit'])->toBe('30.0000');
});

test('closing a project blocks new invoices and new expenses', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();
    prjBuy($business, $owner, $warehouse, $product, $piece);

    $project = prjProject($business, $customer, $product, $piece);

    patch("/businesses/{$business->getKey()}/projects/{$project->getKey()}/close")->assertRedirect();
    expect($project->fresh()->status)->toBe(Project::STATUS_COMPLETED);

    // A new invoice on the closed project is refused (422).
    postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'project_id' => (int) $project->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ])->assertStatus(422);

    // A new expense on the closed project is refused.
    expect(fn () => app(CreateExpenseAction::class)($business, [
        'gl_account_id' => prjCategory($business, '5210')->getKey(),
        'total_amount' => '5.0000',
        'tax_amount' => '0.0000',
        'incurred_at' => '2026-12-05',
        'project_id' => (int) $project->getKey(),
    ], $owner))->toThrow(ValidationException::class);

    // Closing again is refused.
    patch("/businesses/{$business->getKey()}/projects/{$project->getKey()}/close")
        ->assertSessionHasErrors('project');
});

test('the projects gate allows the manager and refuses the cashier and other tenants', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/projects")->assertForbidden();
    post("/businesses/{$business->getKey()}/projects", [
        'customer_id' => (int) $customer->getKey(),
        'name' => 'Nope',
    ])->assertForbidden();

    actingAs($manager);
    post("/businesses/{$business->getKey()}/projects", [
        'customer_id' => (int) $customer->getKey(),
        'name' => 'Manager job',
    ])->assertRedirect();

    // Another business's owner gets a 404 on this business's project.
    $other = prjBusiness()[0];
    $project = Project::query()->where('business_id', $business->getKey())->firstOrFail();
    actingAs(auth()->user());
    get("/businesses/{$other->getKey()}/projects/{$project->getKey()}")->assertNotFound();
});

test('batch C: project data can be edited and foreign customer / bad dates are refused', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();
    $project = prjProject($business, $customer, $product, $piece);
    $otherCustomer = Customer::factory()->create(['business_id' => $business->getKey(), 'name' => 'عميل آخر']);

    patch("/businesses/{$business->getKey()}/projects/{$project->getKey()}", [
        'customer_id' => (int) $otherCustomer->getKey(),
        'name' => 'Villa wiring — renamed',
        'site_address' => 'New site 9',
        'start_date' => '2026-12-02',
        'expected_end_date' => '2027-03-01',
        'notes' => 'Updated notes',
    ])->assertRedirect();

    $fresh = $project->fresh();
    expect($fresh->name)->toBe('Villa wiring — renamed')
        ->and((int) $fresh->customer_id)->toBe((int) $otherCustomer->getKey())
        ->and($fresh->site_address)->toBe('New site 9')
        ->and($fresh->start_date?->toDateString())->toBe('2026-12-02')
        ->and($fresh->expected_end_date?->toDateString())->toBe('2027-03-01')
        ->and($fresh->notes)->toBe('Updated notes')
        ->and($fresh->code)->toBe('PRJ-0001');

    // End before start: 422 on expected_end_date (postJson-style refusal).
    \Pest\Laravel\patchJson("/businesses/{$business->getKey()}/projects/{$project->getKey()}", [
        'customer_id' => (int) $otherCustomer->getKey(),
        'name' => 'Bad dates',
        'start_date' => '2027-03-01',
        'expected_end_date' => '2026-12-02',
    ])->assertStatus(422)->assertJsonValidationErrors('expected_end_date');
    expect($project->fresh()->name)->toBe('Villa wiring — renamed');

    // A customer of another business is refused on customer_id.
    $foreign = prjBusiness()[7];
    actingAs($owner);
    \Pest\Laravel\patchJson("/businesses/{$business->getKey()}/projects/{$project->getKey()}", [
        'customer_id' => (int) $foreign->getKey(),
        'name' => 'Foreign customer',
    ])->assertStatus(422)->assertJsonValidationErrors('customer_id');

    // Cashier (no projects.manage) cannot edit.
    actingAs($cashier);
    patch("/businesses/{$business->getKey()}/projects/{$project->getKey()}", [
        'customer_id' => (int) $customer->getKey(),
        'name' => 'Nope',
    ])->assertForbidden();
});

test('batch C: BOQ line can be edited and deleted, delivered line cannot be deleted', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();
    prjBuy($business, $owner, $warehouse, $product, $piece);
    $project = prjProject($business, $customer, $product, $piece);
    $line = ProjectBoqLine::query()->where('project_id', $project->getKey())->firstOrFail();

    patch("/businesses/{$business->getKey()}/projects/{$project->getKey()}/boq-lines/{$line->getKey()}", [
        'product_id' => (int) $product->getKey(),
        'description' => 'Copper wire 4mm',
        'unit_id' => (int) $piece->getKey(),
        'quantity' => '12',
        'unit_price' => '11.5000',
    ])->assertRedirect();

    $fresh = $line->fresh();
    expect($fresh->description)->toBe('Copper wire 4mm')
        ->and((string) $fresh->quantity)->toBe('12.000')
        ->and((string) $fresh->unit_price)->toBe('11.5000');

    // Show page carries the edited line total and BOQ total (12 x 11.50).
    get("/businesses/{$business->getKey()}/projects/{$project->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('boq.0.line_total', '138.0000')
            ->where('boq_total', '138.0000')
            ->where('boq.0.quantity', '12.000'));

    // Foreign product / unit are refused with field errors.
    [$foreignBusiness, , , , $foreignProduct, $foreignPiece] = prjBusiness();
    actingAs($owner);
    \Pest\Laravel\patchJson("/businesses/{$business->getKey()}/projects/{$project->getKey()}/boq-lines/{$line->getKey()}", [
        'product_id' => (int) $foreignProduct->getKey(),
        'description' => 'Foreign product',
        'unit_id' => (int) $piece->getKey(),
        'quantity' => '1',
        'unit_price' => '1.0000',
    ])->assertStatus(422)->assertJsonValidationErrors('product_id');
    \Pest\Laravel\patchJson("/businesses/{$business->getKey()}/projects/{$project->getKey()}/boq-lines/{$line->getKey()}", [
        'product_id' => (int) $product->getKey(),
        'description' => 'Foreign unit',
        'unit_id' => (int) $foreignPiece->getKey(),
        'quantity' => '1',
        'unit_price' => '1.0000',
    ])->assertStatus(422)->assertJsonValidationErrors('unit_id');

    // Deliver the line, then deletion is refused.
    prjPostedInvoice($business, $customer, $warehouse, $product, $piece, (int) $project->getKey());
    \Pest\Laravel\deleteJson("/businesses/{$business->getKey()}/projects/{$project->getKey()}/boq-lines/{$line->getKey()}")
        ->assertStatus(422)->assertJsonValidationErrors('boq_line');
    expect(ProjectBoqLine::query()->whereKey($line->getKey())->exists())->toBeTrue();

    // A fresh undelivered line can be deleted.
    post("/businesses/{$business->getKey()}/projects/{$project->getKey()}/boq-lines", [
        'description' => 'Service item',
        'quantity' => '1',
        'unit_price' => '50.0000',
    ])->assertRedirect();
    $service = ProjectBoqLine::query()->where('project_id', $project->getKey())
        ->where('description', 'Service item')->firstOrFail();
    \Pest\Laravel\delete("/businesses/{$business->getKey()}/projects/{$project->getKey()}/boq-lines/{$service->getKey()}")
        ->assertRedirect();
    expect(ProjectBoqLine::query()->whereKey($service->getKey())->exists())->toBeFalse();
});

test('batch C: hold and resume transitions, invalid transitions refused', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();
    $project = prjProject($business, $customer, $product, $piece);

    patch("/businesses/{$business->getKey()}/projects/{$project->getKey()}/hold")->assertRedirect();
    expect($project->fresh()->status)->toBe(Project::STATUS_ON_HOLD);

    // Holding again is refused; BOQ lines may still be added on hold.
    patch("/businesses/{$business->getKey()}/projects/{$project->getKey()}/hold")
        ->assertSessionHasErrors('project');
    post("/businesses/{$business->getKey()}/projects/{$project->getKey()}/boq-lines", [
        'description' => 'On-hold line',
        'quantity' => '1',
        'unit_price' => '5.0000',
    ])->assertRedirect();

    patch("/businesses/{$business->getKey()}/projects/{$project->getKey()}/resume")->assertRedirect();
    expect($project->fresh()->status)->toBe(Project::STATUS_ACTIVE);

    patch("/businesses/{$business->getKey()}/projects/{$project->getKey()}/resume")
        ->assertSessionHasErrors('project');

    actingAs($cashier);
    patch("/businesses/{$business->getKey()}/projects/{$project->getKey()}/hold")->assertForbidden();
});

test('batch C: projects index search, status/customer filters and pagination', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();
    $otherCustomer = Customer::factory()->create(['business_id' => $business->getKey(), 'name' => 'عميل الفلتر']);

    for ($i = 1; $i <= 17; $i++) {
        Project::create([
            'business_id' => $business->getKey(),
            'customer_id' => $i === 17 ? $otherCustomer->getKey() : $customer->getKey(),
            'code' => sprintf('PRJ-%04d', $i),
            'name' => $i === 17 ? 'Unique filter job' : "Job {$i}",
            'status' => $i === 17 ? Project::STATUS_ON_HOLD : Project::STATUS_ACTIVE,
            'created_by' => $owner->getKey(),
        ]);
    }

    get("/businesses/{$business->getKey()}/projects")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('projects.data', 15)
            ->where('projects.total', 17)
            ->where('can_create', true));

    get("/businesses/{$business->getKey()}/projects?page=2")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('projects.data', 2));

    get("/businesses/{$business->getKey()}/projects?search=".urlencode('Unique filter'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('projects.data', 1)
            ->where('projects.data.0.name', 'Unique filter job')
            ->where('projects.data.0.status', 'on_hold'));

    get("/businesses/{$business->getKey()}/projects?status=on_hold&customer_id={$otherCustomer->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('projects.data', 1));

    get("/businesses/{$business->getKey()}/projects?status=active&customer_id={$otherCustomer->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('projects.data', 0));

    getJson("/businesses/{$business->getKey()}/projects?status=bogus")
        ->assertStatus(422)->assertJsonValidationErrors('status');
});

test('batch C: profit data absent without sales.view_profit, below-cost warning only with it', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = prjBusiness();
    prjBuy($business, $owner, $warehouse, $product, $piece); // avg cost 6.00
    $project = prjProject($business, $customer, $product, $piece);

    // Reprice the BOQ line below cost (5.00 < 6.00): saving is
    // NOT blocked (enforcement pending), only warned about.
    $line = ProjectBoqLine::query()->where('project_id', $project->getKey())->firstOrFail();
    patch("/businesses/{$business->getKey()}/projects/{$project->getKey()}/boq-lines/{$line->getKey()}", [
        'product_id' => (int) $product->getKey(),
        'description' => 'Below cost line',
        'unit_id' => (int) $piece->getKey(),
        'quantity' => '10',
        'unit_price' => '5.0000',
    ])->assertRedirect();
    expect((string) $line->fresh()->unit_price)->toBe('5.0000');

    get("/businesses/{$business->getKey()}/projects/{$project->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('can_view_profit', true)
            ->where('boq.0.below_cost', true)
            ->has('statement.profit')
            ->has('statement.cogs'));

    // A projects-only role: no profit/cogs keys, no below_cost key.
    $limited = createUser();
    $memberRow = addMemberWithRole($limited, $business, RoleTemplates::TEMPLATE_CASHIER);
    $memberRow->memberRoles()->delete();
    $role = $business->roles()->create([
        'name' => 'Projects only',
        'template' => RoleTemplates::TEMPLATE_CUSTOM,
    ]);
    $permission = Permission::query()
        ->where('name', 'projects.manage')->firstOrFail();
    $role->permissions()->attach($permission->getKey());
    $memberRow->memberRoles()->create(['role_id' => $role->getKey()]);

    actingAs($limited);
    get("/businesses/{$business->getKey()}/projects/{$project->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('can_view_profit', false)
            ->missing('statement.profit')
            ->missing('statement.cogs')
            ->missing('boq.0.below_cost')
            ->has('statement.billed'));
});
