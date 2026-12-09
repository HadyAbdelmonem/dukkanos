<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\StockTransferLine;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse, 3: Warehouse, 4: Product} */
function inventoryListBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name' => 'المخزن الرئيسي',
    ]);
    $otherWarehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name' => 'مخزن فرعي',
    ]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'name_ar' => 'قاطع كهربائي',
        'sku' => 'INV-LIST-1',
    ]);
    $unit = Unit::factory()->create([
        'business_id' => $business->getKey(),
        'name_ar' => 'قطعة',
    ]);
    ProductUnit::factory()->create([
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'unit_role' => ProductUnit::ROLE_BASE,
    ]);

    return [$business, $owner, $warehouse, $otherWarehouse, $product];
}

test('warehouse show carries summary and stock links props', function (): void {
    [$business, , $warehouse, , $product] = inventoryListBusiness();

    StockBalance::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'on_hand' => '10.000',
        'reserved' => '4.000',
        'average_cost' => '25.0000',
    ]);
    StockMovement::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'created_at' => '2026-12-01 10:00:00',
    ]);

    get("/businesses/{$business->getKey()}/warehouses/{$warehouse->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.product_count', 1)
            ->where('summary.stock_value', '250.0000')
            ->where('canViewStock', true)
            ->where('canManageStock', true));
});

test('balances show product name, available and value, and search/filter', function (): void {
    [$business, , $warehouse, , $product] = inventoryListBusiness();
    $empty = createProduct(['business_id' => $business->getKey(), 'name_ar' => 'صنف آخر', 'sku' => 'INV-LIST-2']);

    StockBalance::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'on_hand' => '10.000',
        'reserved' => '4.000',
        'average_cost' => '25.0000',
    ]);
    StockBalance::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $empty->getKey(),
        'on_hand' => '2.000',
        'reserved' => '2.000',
        'average_cost' => '5.0000',
    ]);

    $url = "/businesses/{$business->getKey()}/warehouses/{$warehouse->getKey()}/balances";

    get($url)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('balances.data', 2)
            ->has('balances.links')
            ->where('balances.data.0.product.name_ar', 'قاطع كهربائي')
            ->where('balances.data.0.product.sku', 'INV-LIST-1')
            ->where('balances.data.0.available', '6.000')
            ->where('balances.data.0.value', '250.0000'));

    get($url.'?search=INV-LIST-1')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('balances.data', 1));

    get($url.'?availability=out')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('balances.data', 1)
            ->where('balances.data.0.product.sku', 'INV-LIST-2'));
});

test('movements show product and source, and search/filter by type', function (): void {
    [$business, , $warehouse, , $product] = inventoryListBusiness();

    StockMovement::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'movement_type' => StockMovement::TYPE_OPENING,
        'source_number' => 'OST-0001',
        'unit_cost' => '25.0000',
        'created_at' => '2026-12-01 10:00:00',
    ]);
    StockMovement::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'movement_type' => StockMovement::TYPE_SALE_ISSUE,
        'source_number' => 'INV-0009',
        'created_at' => '2026-12-02 10:00:00',
    ]);

    $url = "/businesses/{$business->getKey()}/warehouses/{$warehouse->getKey()}/movements";

    get($url)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('movements.data', 2)
            ->has('movements.links')
            ->where('movements.data.0.product.name_ar', 'قاطع كهربائي')
            ->where('movements.data.0.source_number', 'INV-0009'));

    get($url.'?search=OST-0001')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('movements.data', 1));

    get($url.'?movement_type=sale_issue')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('movements.data', 1));
});

test('document lists carry names and search/status/warehouse filters', function (): void {
    [$business, , $warehouse, $otherWarehouse, $product] = inventoryListBusiness();

    StockAdjustment::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'status' => StockAdjustment::STATUS_PENDING_APPROVAL,
        'value' => '50.0000',
    ]);
    StockAdjustment::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $otherWarehouse->getKey(),
        'product_id' => $product->getKey(),
        'status' => StockAdjustment::STATUS_POSTED,
    ]);

    get("/businesses/{$business->getKey()}/inventory/adjustments?status=pending_approval&warehouse_id={$warehouse->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('adjustments.data', 1)
            ->has('adjustments.links')
            ->where('adjustments.data.0.product.name_ar', 'قاطع كهربائي')
            ->where('adjustments.data.0.warehouse.name', 'المخزن الرئيسي')
            ->where('adjustments.data.0.value', '50.0000')
            ->where('canManage', true));

    $count = StockCount::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'count_number' => 'CNT-LIST-1',
    ]);
    StockCountLine::create([
        'stock_count_id' => $count->getKey(),
        'product_id' => $product->getKey(),
        'snapshot_quantity' => '10.000',
        'counted_quantity' => '9.000',
        'variance' => '-1.000',
    ]);

    get("/businesses/{$business->getKey()}/inventory/counts?search=CNT-LIST")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('counts.data', 1)
            ->where('counts.data.0.warehouse.name', 'المخزن الرئيسي')
            ->where('counts.data.0.lines_count', 1));

    get("/businesses/{$business->getKey()}/inventory/counts/{$count->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('count.warehouse.name', 'المخزن الرئيسي')
            ->where('count.variance_total', '-1.000')
            ->where('count.lines.0.product.name_ar', 'قاطع كهربائي')
            ->where('count.lines.0.product.sku', 'INV-LIST-1')
            ->where('count.lines.0.product.unit', 'قطعة'));

    $transfer = StockTransfer::factory()->create([
        'business_id' => $business->getKey(),
        'from_warehouse_id' => $warehouse->getKey(),
        'to_warehouse_id' => $otherWarehouse->getKey(),
        'transfer_number' => 'TRF-LIST-1',
    ]);
    StockTransferLine::create([
        'stock_transfer_id' => $transfer->getKey(),
        'product_id' => $product->getKey(),
        'quantity' => '3.000',
        'unit_cost' => '25.0000',
    ]);

    get("/businesses/{$business->getKey()}/inventory/transfers?search=TRF-LIST&warehouse_id={$otherWarehouse->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('transfers.data', 1)
            ->where('transfers.data.0.from_warehouse.name', 'المخزن الرئيسي')
            ->where('transfers.data.0.to_warehouse.name', 'مخزن فرعي')
            ->where('transfers.data.0.total_quantity', '3.000')
            ->where('transfers.data.0.total_value', '75.0000'));

    get("/businesses/{$business->getKey()}/inventory/transfers/{$transfer->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('transfer.from_warehouse.name', 'المخزن الرئيسي')
            ->where('transfer.total_value', '75.0000')
            ->where('transfer.lines.0.product.name_ar', 'قاطع كهربائي')
            ->where('transfer.lines.0.product.unit', 'قطعة'));

    StockReservation::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'reservation_number' => 'RSV-LIST-1',
        'quantity' => '4.000',
        'expires_at' => '2026-12-20 00:00:00',
    ]);

    get("/businesses/{$business->getKey()}/inventory/reservations?search=INV-LIST-1&status=active")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('reservations.data', 1)
            ->where('reservations.data.0.product.name_ar', 'قاطع كهربائي')
            ->where('reservations.data.0.warehouse.name', 'المخزن الرئيسي')
            ->where('reservations.data.0.outstanding_quantity', '4.000')
            ->where('reservations.data.0.expires_at', '2026-12-20'));
});

test('reconciliation and reports carry names and warehouse filter props', function (): void {
    [$business, , $warehouse, , $product] = inventoryListBusiness();

    StockBalance::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'on_hand' => '1.000',
        'reserved' => '0.000',
        'average_cost' => '25.0000',
        'provisional_quantity' => '1.000',
        'provisional_cost' => '20.0000',
    ]);

    get("/businesses/{$business->getKey()}/inventory/reconciliation?warehouse_id={$warehouse->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('warehouseId', (int) $warehouse->getKey())
            ->where('report.keys.0.product', 'قاطع كهربائي')
            ->where('report.keys.0.sku', 'INV-LIST-1')
            ->where('report.keys.0.warehouse', 'المخزن الرئيسي')
            ->where('report.provisional.0.product', 'قاطع كهربائي'));

    get("/businesses/{$business->getKey()}/inventory/reports?warehouse_id={$warehouse->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('warehouseId', (int) $warehouse->getKey())
            ->where('onHand.0.product', 'قاطع كهربائي'));

    get("/businesses/{$business->getKey()}/inventory/item-card/{$product->getKey()}?warehouse_id={$warehouse->getKey()}&movement_type=opening")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('warehouseId', (int) $warehouse->getKey())
            ->where('movementType', 'opening')
            ->has('movementTypes'));
});
