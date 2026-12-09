<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Actions\ConvertPurchaseOrderAction;
use App\Modules\Purchasing\Actions\CreatePurchaseOrderAction;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

/** @return array{0: Business, 1: User, 2: Warehouse} */
function receiptBusiness(): array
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
function receiptSupplier(Business $business, array $overrides = []): Supplier
{
    return Supplier::factory()->create(array_merge([
        'business_id' => $business->getKey(),
    ], $overrides));
}

/** @param array<string, mixed> $overrides */
function receiptProduct(Business $business, array $overrides = []): Product
{
    return createProduct(array_merge([
        'business_id' => $business->getKey(),
    ], $overrides));
}

/** @return array{0: Unit, 1: Unit, 2: ProductUnit} */
function receiptUnits(Business $business, Product $product, string $factor = '12'): array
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
 * @return array<string, mixed> */
function receiptOrderPayload(int $supplierId, int $warehouseId, array $lines): array
{
    return [
        'supplier_id' => $supplierId,
        'warehouse_id' => $warehouseId,
        'branch_id' => null,
        'notes' => null,
        'lines' => $lines,
    ];
}

/** @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function receiptOrderLine(int $productId, array $overrides = []): array
{
    return array_merge([
        'product_id' => $productId,
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '10',
        'unit_cost' => '25',
    ], $overrides);
}

/** @param list<array<string, mixed>> $lines */
function receiptCreateOrder(Business $business, User $owner, int $supplierId, int $warehouseId, array $lines): PurchaseOrder
{
    return app(CreatePurchaseOrderAction::class)(
        $business,
        receiptOrderPayload($supplierId, $warehouseId, $lines),
        $owner,
    );
}

/** @param list<array<string, mixed>> $lines
 * @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function receiptPayload(array $lines, array $overrides = []): array
{
    return array_merge([
        'notes' => null,
        'lines' => $lines,
    ], $overrides);
}

/** @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function receiptLine(int $productId, array $overrides = []): array
{
    return array_merge([
        'product_id' => $productId,
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '4',
    ], $overrides);
}

/** @param array<string, mixed> $payload */
function receiptCreate(Business $business, PurchaseOrder $order, array $payload): PurchaseReceipt
{
    post("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}/receipts", $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    return PurchaseReceipt::query()->latest('id')->firstOrFail();
}

/** @return TestResponse<RedirectResponse> */
function receiptPost(Business $business, int $receiptId): TestResponse
{
    return post("/businesses/{$business->getKey()}/purchasing/receipts/{$receiptId}/post");
}

/** @return TestResponse<RedirectResponse> */
function receiptPostInvoice(Business $business, int $invoiceId, string $key = 'test-key-1'): TestResponse
{
    return post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoiceId}/post", [
        'idempotency_key' => $key,
    ]);
}

it('creates a draft receipt from an order with the cost per base unit', function (): void {
    [$business, $owner, $warehouse] = receiptBusiness();
    $supplier = receiptSupplier($business);
    $product = receiptProduct($business);
    [, $carton] = receiptUnits($business, $product);

    $order = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey(), [
            'unit_id' => $carton->getKey(),
            'unit_quantity' => '2',
            'unit_cost' => '120',
        ]),
    ]);

    $receipt = receiptCreate($business, $order, receiptPayload([
        receiptLine($product->getKey(), [
            'unit_id' => $carton->getKey(),
            'unit_quantity' => '2',
        ]),
    ]));

    expect($receipt->status)->toBe(PurchaseReceipt::STATUS_DRAFT)
        ->and($receipt->document_number)->toStartWith('PR-')
        ->and($receipt->purchase_order_id)->toBe($order->getKey())
        ->and($receipt->lines)->toHaveCount(1)
        ->and($receipt->lines->first()->base_quantity)->toBe('24.000')
        ->and($receipt->lines->first()->unit_cost)->toBe('10.0000');
});

it('receives less than ordered, then the remainder, and the order follows', function (): void {
    [$business, $owner, $warehouse] = receiptBusiness();
    $supplier = receiptSupplier($business);
    $product = receiptProduct($business);

    $order = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey()),
    ]);

    $first = receiptCreate($business, $order, receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '4']),
    ]));

    receiptPost($business, $first->getKey())->assertRedirect();

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('4.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->average_cost)->toBe('25.0000')
        ->and($order->fresh()->status)->toBe(PurchaseOrder::STATUS_PARTIALLY_RECEIVED);

    $second = receiptCreate($business, $order, receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '6']),
    ]));

    receiptPost($business, $second->getKey())->assertRedirect();

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('10.000')
        ->and($order->fresh()->status)->toBe(PurchaseOrder::STATUS_RECEIVED);
});

it('refuses re-posting and over-receiving', function (): void {
    [$business, $owner, $warehouse] = receiptBusiness();
    $supplier = receiptSupplier($business);
    $product = receiptProduct($business);

    $order = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey()),
    ]);

    // 11 of 10 ordered.
    post("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}/receipts", receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '11']),
    ]))->assertSessionHasErrors('lines');

    $receipt = receiptCreate($business, $order, receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '4']),
    ]));

    receiptPost($business, $receipt->getKey())->assertRedirect();

    // Re-posting the same receipt.
    receiptPost($business, $receipt->getKey())->assertSessionHasErrors('status');

    // 7 more when only 6 remain.
    post("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}/receipts", receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '7']),
    ]))->assertSessionHasErrors('lines');

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('4.000');
});

it('refuses a receipt for a product not on the order and for a closed order', function (): void {
    [$business, $owner, $warehouse] = receiptBusiness();
    $supplier = receiptSupplier($business);
    $product = receiptProduct($business);
    $other = receiptProduct($business);

    $order = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey()),
    ]);

    post("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}/receipts", receiptPayload([
        receiptLine($other->getKey()),
    ]))->assertSessionHasErrors('lines');

    $closed = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey()),
    ]);

    post("/businesses/{$business->getKey()}/purchasing/orders/{$closed->getKey()}/close")->assertRedirect();

    post("/businesses/{$business->getKey()}/purchasing/orders/{$closed->getKey()}/receipts", receiptPayload([
        receiptLine($product->getKey()),
    ]))->assertSessionHasErrors('status');
});

it('posts an invoice for already-received goods without moving stock twice', function (): void {
    [$business, $owner, $warehouse] = receiptBusiness();
    $supplier = receiptSupplier($business);
    $product = receiptProduct($business);

    $order = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey()),
    ]);

    $receipt = receiptCreate($business, $order, receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '10']),
    ]));

    receiptPost($business, $receipt->getKey())->assertRedirect();

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('10.000');

    $invoice = app(ConvertPurchaseOrderAction::class)($business, $order->fresh(), $owner);

    // The convert takes the remaining-to-invoice
    // (nothing invoiced yet) — the full 10.
    expect($invoice->lines->first()->unit_quantity)->toBe('10.000');

    receiptPostInvoice($business, $invoice->getKey())->assertRedirect();

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('10.000')
        ->and(StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'purchase_invoice')->count())->toBe(0)
        ->and($invoice->fresh()->total_amount)->toBe('250.0000')
        ->and($order->fresh()->status)->toBe(PurchaseOrder::STATUS_RECEIVED);
});

it('posts an invoice for partly-received goods and moves only the rest', function (): void {
    [$business, $owner, $warehouse] = receiptBusiness();
    $supplier = receiptSupplier($business);
    $product = receiptProduct($business);

    $order = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey()),
    ]);

    $receipt = receiptCreate($business, $order, receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '4']),
    ]));

    receiptPost($business, $receipt->getKey())->assertRedirect();

    $invoice = app(ConvertPurchaseOrderAction::class)($business, $order->fresh(), $owner);

    receiptPostInvoice($business, $invoice->getKey())->assertRedirect();

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('10.000')
        ->and(StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'purchase_invoice')->count())->toBe(1)
        ->and((string) StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'purchase_invoice')->firstOrFail()->base_quantity)->toBe('6.000')
        ->and($order->fresh()->status)->toBe(PurchaseOrder::STATUS_RECEIVED);
});

it('edits and deletes a draft receipt', function (): void {
    [$business, $owner, $warehouse] = receiptBusiness();
    $supplier = receiptSupplier($business);
    $product = receiptProduct($business);

    $order = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey()),
    ]);

    $receipt = receiptCreate($business, $order, receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '4']),
    ]));

    put("/businesses/{$business->getKey()}/purchasing/receipts/{$receipt->getKey()}", [
        'lines' => [receiptLine($product->getKey(), ['unit_quantity' => '5'])],
    ])->assertRedirect();

    expect($receipt->fresh()->lines->first()->unit_quantity)->toBe('5.000');

    delete("/businesses/{$business->getKey()}/purchasing/receipts/{$receipt->getKey()}")->assertRedirect();

    expect(PurchaseReceipt::query()->whereKey($receipt->getKey())->exists())->toBeFalse();
});

it('forbids posting a receipt without purchase.manage', function (): void {
    [$business, $owner, $warehouse] = receiptBusiness();
    $supplier = receiptSupplier($business);
    $product = receiptProduct($business);

    $order = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey()),
    ]);

    $receipt = receiptCreate($business, $order, receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '4']),
    ]));

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    receiptPost($business, $receipt->getKey())->assertForbidden();
});

it('prints labels from a posted receipt', function (): void {
    [$business, $owner, $warehouse] = receiptBusiness();
    $supplier = receiptSupplier($business);
    $product = receiptProduct($business);

    $order = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey()),
    ]);

    $receipt = receiptCreate($business, $order, receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '4']),
    ]));

    receiptPost($business, $receipt->getKey())->assertRedirect();

    get("/businesses/{$business->getKey()}/purchasing/receipts/{$receipt->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Purchasing/ReceiptShow')
            ->where('receipt.document_number', $receipt->document_number));

    get("/businesses/{$business->getKey()}/catalog/labels/print?items[0][product_id]={$product->getKey()}&items[0][copies]=4")
        ->assertOk();
});

it('stores the receipt date and supplier delivery note, and edits them on the draft', function (): void {
    [$business, $owner, $warehouse] = receiptBusiness();
    $supplier = receiptSupplier($business);
    $product = receiptProduct($business);

    $order = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey()),
    ]);

    // The create form carries the order's supplier/warehouse and
    // the remaining quantity beside the entered one.
    get("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}/receipts/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/ReceiptForm')
            ->where('order.supplier.name', $supplier->name)
            ->where('order.warehouse.name', $warehouse->name)
            ->where('remaining.'.$product->getKey().':0', '10.000'));

    $receipt = receiptCreate($business, $order, receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '4']),
    ], [
        'receipt_date' => '2026-12-08',
        'supplier_delivery_note_number' => 'DN-778',
    ]));

    expect($receipt->receipt_date?->toDateString())->toBe('2026-12-08')
        ->and($receipt->supplier_delivery_note_number)->toBe('DN-778');

    put("/businesses/{$business->getKey()}/purchasing/receipts/{$receipt->getKey()}", [
        'receipt_date' => '2026-12-09',
        'supplier_delivery_note_number' => null,
        'lines' => [receiptLine($product->getKey(), ['unit_quantity' => '4'])],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($receipt->fresh()->receipt_date?->toDateString())->toBe('2026-12-09')
        ->and($receipt->fresh()->supplier_delivery_note_number)->toBeNull();

    // An invalid receipt date is refused with a field error.
    post("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}/receipts", receiptPayload([
        receiptLine($product->getKey(), ['unit_quantity' => '1']),
    ], ['receipt_date' => 'not-a-date']))
        ->assertSessionHasErrors('receipt_date');
});

it('shows the variant name on the receipt form (variant column is name, not name_ar)', function (): void {
    [$business, $owner, $warehouse] = receiptBusiness();
    $supplier = receiptSupplier($business);
    $product = receiptProduct($business);
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->getKey(),
        'name' => 'أحمر',
        'sku' => 'V-RED',
    ]);

    $order = receiptCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        receiptOrderLine($product->getKey(), ['variant_id' => $variant->getKey()]),
    ]);

    get("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}/receipts/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Purchasing/ReceiptForm')
            ->where('order.lines.0.variant.name', 'أحمر'));
});
