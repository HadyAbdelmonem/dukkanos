<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Fx\Models\ExchangeRate;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

/** @return array{0: Business, 1: User, 2: Warehouse} */
function orderBusiness(): array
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

/** @param array<string, mixed> $overrides */
function orderSupplier(Business $business, array $overrides = []): Supplier
{
    return Supplier::factory()->create(array_merge([
        'business_id' => $business->getKey(),
    ], $overrides));
}

/** @param array<string, mixed> $overrides */
function orderProduct(Business $business, array $overrides = []): Product
{
    return createProduct(array_merge([
        'business_id' => $business->getKey(),
    ], $overrides));
}

/** @return array{0: Unit, 1: Unit, 2: ProductUnit} */
function orderUnits(Business $business, Product $product, string $factor = '12'): array
{
    $base = Unit::factory()->create(['business_id' => $business->getKey(), 'name_ar' => 'قطعة']);
    $carton = Unit::factory()->create(['business_id' => $business->getKey(), 'name_ar' => 'كرتونة']);

    ProductUnit::factory()->create([
        'product_id' => $product->getKey(),
        'unit_id' => $base->getKey(),
        'unit_role' => ProductUnit::ROLE_BASE,
        'conversion_factor' => '1',
    ]);
    $cartonRow = ProductUnit::factory()->create([
        'product_id' => $product->getKey(),
        'unit_id' => $carton->getKey(),
        'unit_role' => ProductUnit::ROLE_PURCHASING,
        'conversion_factor' => $factor,
    ]);

    return [$base, $carton, $cartonRow];
}

/** @param list<array<string, mixed>> $lines
 * @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function orderPayload(int $supplierId, ?int $warehouseId, array $lines, array $overrides = []): array
{
    return array_merge([
        'supplier_id' => $supplierId,
        'warehouse_id' => $warehouseId,
        'branch_id' => null,
        'notes' => null,
        'lines' => $lines,
    ], $overrides);
}

/** @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function orderLine(int $productId, array $overrides = []): array
{
    return array_merge([
        'product_id' => $productId,
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '10',
        'unit_cost' => '25',
    ], $overrides);
}

/** @param array<string, mixed> $payload */
function createOrder(Business $business, array $payload): PurchaseOrder
{
    post("/businesses/{$business->getKey()}/purchasing/orders", $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    return PurchaseOrder::query()->latest('id')->firstOrFail();
}

/** @return TestResponse<RedirectResponse> */
function orderPost(Business $business, int $orderId, string $action): TestResponse
{
    return post("/businesses/{$business->getKey()}/purchasing/orders/{$orderId}/{$action}");
}

/** @return TestResponse<RedirectResponse> */
function orderPostInvoice(Business $business, int $invoiceId, string $key = 'test-key-1'): TestResponse
{
    return post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoiceId}/post", [
        'idempotency_key' => $key,
    ]);
}

function setOrderRule(Business $business, ?string $threshold, bool $makerChecker = false): void
{
    ApprovalRule::create([
        'business_id' => $business->getKey(),
        'action' => ApprovalRule::ACTION_PURCHASE_ORDER,
        'threshold_amount' => $threshold,
        'maker_checker' => $makerChecker,
        'enabled' => true,
    ]);
}

it('creates an approved order with lines and a PO- number', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    $order = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]));

    expect($order->status)->toBe(PurchaseOrder::STATUS_APPROVED)
        ->and($order->document_number)->toStartWith('PO-')
        ->and($order->lines)->toHaveCount(1)
        ->and((string) $order->totalAmount())->toBe('250.0000')
        ->and($order->lines->first()->base_quantity)->toBe('10.000');
});

it('auto-approves below the threshold and holds above it', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    setOrderRule($business, '1000');

    // 10 × 25 = 250, below the threshold.
    $small = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]));

    expect($small->status)->toBe(PurchaseOrder::STATUS_APPROVED);

    // 50 × 25 = 1250, at/above the threshold.
    $big = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey(), ['unit_quantity' => '50']),
    ]));

    expect($big->status)->toBe(PurchaseOrder::STATUS_PENDING_APPROVAL);
});

it('refuses self-approval and lets another manager approve', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    setOrderRule($business, '100', true);

    $order = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]));

    expect($order->status)->toBe(PurchaseOrder::STATUS_PENDING_APPROVAL);

    orderPost($business, $order->getKey(), 'approve')->assertSessionHasErrors('status');

    $approver = createUser();
    addMemberWithRole($approver, $business, RoleTemplates::TEMPLATE_MANAGER);
    actingAs($approver);

    orderPost($business, $order->getKey(), 'approve')->assertRedirect();

    expect($order->fresh()->status)->toBe(PurchaseOrder::STATUS_APPROVED);
});

it('refuses a duplicate line key and a foreign supplier', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    post("/businesses/{$business->getKey()}/purchasing/orders", orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
        orderLine($product->getKey()),
    ]))->assertSessionHasErrors('lines');

    $foreign = Supplier::factory()->create(['business_id' => createBusinessFor(createUser())->getKey()]);

    post("/businesses/{$business->getKey()}/purchasing/orders", orderPayload($foreign->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]))->assertSessionHasErrors('supplier_id');
});

it('converts an approved order into a draft invoice with the same lines', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    $order = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]));

    orderPost($business, $order->getKey(), 'convert')->assertRedirect();

    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();

    expect($invoice->status)->toBe(PurchaseInvoice::STATUS_DRAFT)
        ->and($invoice->purchase_order_id)->toBe($order->getKey())
        ->and($invoice->total_amount)->toBe('250.0000')
        ->and($invoice->lines)->toHaveCount(1)
        ->and($invoice->lines->first()->unit_quantity)->toBe('10.000');
});

it('refuses conversion from draft and without a warehouse', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    $draft = PurchaseOrder::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'document_number' => 'PO-FACTORY-1',
        'status' => PurchaseOrder::STATUS_DRAFT,
        'created_by' => $owner->getKey(),
    ]);
    PurchaseOrderLine::factory()->create([
        'purchase_order_id' => $draft->getKey(),
        'product_id' => $product->getKey(),
    ]);

    orderPost($business, $draft->getKey(), 'convert')->assertSessionHasErrors('status');

    $noWarehouse = createOrder($business, orderPayload($supplier->getKey(), null, [
        orderLine($product->getKey()),
    ]));

    orderPost($business, $noWarehouse->getKey(), 'convert')->assertSessionHasErrors('warehouse_id');
});

it('moves the order to partially_received then received as its invoices post', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    $order = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]));

    orderPost($business, $order->getKey(), 'convert')->assertRedirect();

    $first = PurchaseInvoice::query()->latest('id')->firstOrFail();

    // Receive only 4 of the 10 pieces: edit the
    // draft invoice down, then post it.
    put("/businesses/{$business->getKey()}/purchasing/invoices/{$first->getKey()}", [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '4',
            'unit_cost' => '25',
            'discount_amount' => '0',
        ]],
    ])->assertRedirect();

    orderPostInvoice($business, $first->getKey())->assertRedirect();

    expect($order->fresh()->status)->toBe(PurchaseOrder::STATUS_PARTIALLY_RECEIVED);

    // Convert the remaining 6 and post.
    orderPost($business, $order->getKey(), 'convert')->assertRedirect();

    $second = PurchaseInvoice::query()->latest('id')->firstOrFail();

    expect($second->lines->first()->unit_quantity)->toBe('6.000');

    orderPostInvoice($business, $second->getKey(), 'test-key-2')->assertRedirect();

    expect($order->fresh()->status)->toBe(PurchaseOrder::STATUS_RECEIVED);
});

it('refuses converting a fully invoiced order', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    $order = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]));

    orderPost($business, $order->getKey(), 'convert')->assertRedirect();

    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();

    orderPostInvoice($business, $invoice->getKey())->assertRedirect();

    expect($order->fresh()->status)->toBe(PurchaseOrder::STATUS_RECEIVED);

    orderPost($business, $order->getKey(), 'convert')->assertSessionHasErrors('status');
});

it('closes an approved order and blocks conversion; cancelling after receiving refuses', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    $order = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]));

    orderPost($business, $order->getKey(), 'close')->assertRedirect();

    expect($order->fresh()->status)->toBe(PurchaseOrder::STATUS_CLOSED);

    orderPost($business, $order->getKey(), 'convert')->assertSessionHasErrors('status');

    $received = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]));

    orderPost($business, $received->getKey(), 'convert')->assertRedirect();

    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();

    orderPostInvoice($business, $invoice->getKey())->assertRedirect();

    expect($received->fresh()->status)->toBe(PurchaseOrder::STATUS_RECEIVED);

    orderPost($business, $received->getKey(), 'cancel')->assertSessionHasErrors('status');

    $open = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]));

    orderPost($business, $open->getKey(), 'cancel')->assertRedirect();

    expect($open->fresh()->status)->toBe(PurchaseOrder::STATUS_CANCELLED);
});

it('edits and deletes a draft order', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);
    $other = orderProduct($business);

    $order = PurchaseOrder::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'document_number' => 'PO-FACTORY-1',
        'status' => PurchaseOrder::STATUS_DRAFT,
        'created_by' => $owner->getKey(),
    ]);
    PurchaseOrderLine::factory()->create([
        'purchase_order_id' => $order->getKey(),
        'product_id' => $product->getKey(),
    ]);

    put("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}", [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'lines' => [orderLine($other->getKey(), ['unit_quantity' => '3'])],
    ])->assertRedirect();

    expect($order->fresh()->lines)->toHaveCount(1)
        ->and($order->fresh()->lines->first()->product_id)->toBe($other->getKey());

    delete("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}")->assertRedirect();

    expect(PurchaseOrder::query()->whereKey($order->getKey())->exists())->toBeFalse();
});

it('converts a carton order and posts its cost per base unit', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);
    [, $carton] = orderUnits($business, $product);

    $order = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey(), [
            'unit_id' => $carton->getKey(),
            'unit_quantity' => '2',
            'unit_cost' => '120',
        ]),
    ]));

    orderPost($business, $order->getKey(), 'convert')->assertRedirect()->assertSessionHasNoErrors();

    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();

    expect($invoice->lines->first()->unit_quantity)->toBe('2.000')
        ->and($invoice->lines->first()->base_quantity)->toBe('24.000')
        ->and($invoice->lines->first()->cost_snapshot)->toBe('10.0000');

    orderPostInvoice($business, $invoice->getKey())->assertRedirect();

    expect($order->fresh()->status)->toBe(PurchaseOrder::STATUS_RECEIVED);
});

it('forbids approve and convert without purchase.manage', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    $order = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]));

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    orderPost($business, $order->getKey(), 'approve')->assertForbidden();
    orderPost($business, $order->getKey(), 'convert')->assertForbidden();
});

it('stores expected delivery date, payment terms and currency, defaulting currency to EGP', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    $order = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ], [
        'expected_delivery_date' => '2026-12-20',
        'payment_terms' => '30 يوم من تاريخ الفاتورة',
        'currency' => 'USD',
    ]));

    expect(substr((string) $order->expected_delivery_date, 0, 10))->toBe('2026-12-20')
        ->and($order->payment_terms)->toBe('30 يوم من تاريخ الفاتورة')
        ->and($order->currency)->toBe('USD');

    $defaulted = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ]));

    expect($defaulted->currency)->toBe('EGP')
        ->and($defaulted->expected_delivery_date)->toBeNull()
        ->and($defaulted->payment_terms)->toBeNull();
});

it('refuses an unsupported currency and an invalid expected delivery date', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    post("/businesses/{$business->getKey()}/purchasing/orders", orderPayload(
        $supplier->getKey(),
        $warehouse->getKey(),
        [orderLine($product->getKey())],
        ['currency' => 'XXX', 'expected_delivery_date' => 'not-a-date'],
    ))->assertSessionHasErrors(['currency', 'expected_delivery_date']);
});

it('updates the delivery terms on a draft order and carries currency into the converted invoice', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    ExchangeRate::create([
        'business_id' => $business->getKey(),
        'currency' => 'USD',
        'rate' => '50',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => true,
    ]);

    $draft = PurchaseOrder::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'document_number' => 'PO-BATCH-B-1',
        'status' => PurchaseOrder::STATUS_DRAFT,
        'created_by' => $owner->getKey(),
    ]);
    PurchaseOrderLine::factory()->create([
        'purchase_order_id' => $draft->getKey(),
        'product_id' => $product->getKey(),
    ]);

    put("/businesses/{$business->getKey()}/purchasing/orders/{$draft->getKey()}", [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'expected_delivery_date' => '2026-12-25',
        'payment_terms' => 'عند الاستلام',
        'currency' => 'USD',
        'lines' => [orderLine($product->getKey())],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(substr((string) $draft->fresh()->expected_delivery_date, 0, 10))->toBe('2026-12-25')
        ->and($draft->fresh()->payment_terms)->toBe('عند الاستلام')
        ->and($draft->fresh()->currency)->toBe('USD');

    $order = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey()),
    ], ['currency' => 'USD']));

    orderPost($business, $order->getKey(), 'convert')->assertRedirect()->assertSessionHasNoErrors();

    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();

    expect($invoice->currency)->toBe('USD');
});

it('shows received and remaining per line and renders the print view', function (): void {
    [$business, $owner, $warehouse] = orderBusiness();
    $supplier = orderSupplier($business);
    $product = orderProduct($business);

    $order = createOrder($business, orderPayload($supplier->getKey(), $warehouse->getKey(), [
        orderLine($product->getKey(), ['unit_quantity' => '10']),
    ], [
        'expected_delivery_date' => '2026-12-20',
        'payment_terms' => '30 يوم',
    ]));
    $lineId = $order->lines->firstOrFail()->getKey();

    \Pest\Laravel\get("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('order.expected_delivery_date', '2026-12-20')
            ->where('order.payment_terms', '30 يوم')
            ->where('order.currency', 'EGP')
            ->where("lineProgress.{$lineId}.received_quantity", '0.000')
            ->where("lineProgress.{$lineId}.remaining_quantity", '10.000'));

    \Pest\Laravel\get("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}/print")
        ->assertOk()
        ->assertSee($order->document_number)
        ->assertSee('30 يوم');
});
