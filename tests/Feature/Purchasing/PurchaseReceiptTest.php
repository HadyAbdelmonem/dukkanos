<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Actions\CreatePurchaseOrderAction;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

/** @return array{0: Business, 1: User, 2: Warehouse} */
function prtReceiptBusiness(): array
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
function prtSupplier(Business $business, array $overrides = []): Supplier
{
    return Supplier::factory()->create(array_merge([
        'business_id' => $business->getKey(),
    ], $overrides));
}

/** @param array<string, mixed> $overrides */
function prtProduct(Business $business, array $overrides = []): Product
{
    return createProduct(array_merge([
        'business_id' => $business->getKey(),
    ], $overrides));
}

/** @return array{0: Unit, 1: Unit, 2: ProductUnit} */
function prtUnits(Business $business, Product $product, string $factor = '12'): array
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

/**
 * @param  list<array<string, mixed>>  $lines
 * @return array<string, mixed>
 */
function prtOrderPayload(int $supplierId, int $warehouseId, array $lines): array
{
    return [
        'supplier_id' => $supplierId,
        'warehouse_id' => $warehouseId,
        'branch_id' => null,
        'notes' => null,
        'lines' => $lines,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function prtOrderLine(int $productId, array $overrides = []): array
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
function prtCreateOrder(Business $business, User $owner, int $supplierId, int $warehouseId, array $lines): PurchaseOrder
{
    return app(CreatePurchaseOrderAction::class)(
        $business,
        prtOrderPayload($supplierId, $warehouseId, $lines),
        $owner,
    );
}

/**
 * @param  list<array<string, mixed>>  $lines
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function prtPayload(array $lines, array $overrides = []): array
{
    return array_merge([
        'notes' => null,
        'lines' => $lines,
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function prtLine(int $productId, array $overrides = []): array
{
    return array_merge([
        'product_id' => $productId,
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '4',
    ], $overrides);
}

/** @param array<string, mixed> $payload */
function prtCreate(Business $business, PurchaseOrder $order, array $payload): PurchaseReceipt
{
    post("/businesses/{$business->getKey()}/purchasing/orders/{$order->getKey()}/receipts", $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    return PurchaseReceipt::query()->latest('id')->firstOrFail();
}

function prtPost(Business $business, int $receiptId): void
{
    post("/businesses/{$business->getKey()}/purchasing/receipts/{$receiptId}/post")->assertRedirect();
}

/** Build a receipt (draft unless $post) and return it. */
function prtReceipt(bool $post = false): PurchaseReceipt
{
    [$business, $owner, $warehouse] = prtReceiptBusiness();
    $supplier = prtSupplier($business);
    $product = prtProduct($business);
    [, $carton] = prtUnits($business, $product);

    $order = prtCreateOrder($business, $owner, $supplier->getKey(), $warehouse->getKey(), [
        prtOrderLine($product->getKey(), [
            'unit_id' => $carton->getKey(),
            'unit_quantity' => '2',
            'unit_cost' => '120',
        ]),
    ]);

    $receipt = prtCreate($business, $order, prtPayload([
        prtLine($product->getKey(), [
            'unit_id' => $carton->getKey(),
            'unit_quantity' => '2',
        ]),
    ]));

    if ($post) {
        prtPost($business, $receipt->getKey());
    }

    return $receipt->fresh();
}

function prtEditUrl(PurchaseReceipt $receipt): string
{
    return "/businesses/{$receipt->business_id}/purchasing/receipts/{$receipt->getKey()}/edit";
}

it('still opens the edit form for a draft receipt', function (): void {
    $receipt = prtReceipt();

    expect($receipt->status)->toBe(PurchaseReceipt::STATUS_DRAFT);

    get(prtEditUrl($receipt))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Purchasing/ReceiptForm')
            ->where('receipt.document_number', $receipt->document_number)
            ->missing('editRefused'));
});

it('shows an in-app Arabic explanation with next-step links when editing a posted receipt, not a bare 403', function (): void {
    $receipt = prtReceipt(post: true);

    expect($receipt->status)->toBe(PurchaseReceipt::STATUS_POSTED);

    get(prtEditUrl($receipt))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Purchasing/ReceiptShow')
            ->where('receipt.document_number', $receipt->document_number)
            ->where('editRefused.message', __('purchasing.receipt_posted_cannot_edit'))
            ->where('editRefused.returnUrl', route('businesses.purchasing.returns.create', [
                'business' => $receipt->business_id,
            ]))
            ->where('editRefused.adjustmentUrl', route('businesses.inventory.adjustments.create', [
                'business' => $receipt->business_id,
            ])));

    // The explanation itself is Arabic (from lang/ar).
    expect(__('purchasing.receipt_posted_cannot_edit'))->toContain('مرحّل');
});

it('still returns 403 for a user who genuinely lacks the purchase permission', function (): void {
    $receipt = prtReceipt(post: true);
    $business = Business::query()->findOrFail($receipt->business_id);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    get(prtEditUrl($receipt))->assertForbidden();
});
