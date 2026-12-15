<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use App\Modules\Business\Models\Business;
use App\Modules\Consignment\Models\ConsignmentReceipt;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\LandedCost\Models\LandedCostDocument;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\SupplierRma;

use function Pest\Laravel\get;

/** @return array{0: Business, 1: User, 2: Supplier, 3: Warehouse} */
function purchasingListBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);
    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'مورد القائمة',
    ]);

    return [$business, $owner, $supplier, $warehouse];
}

test('purchase invoices list paginates, searches and filters', function (): void {
    [$business, , $supplier] = purchasingListBusiness();

    foreach (range(1, 17) as $i) {
        PurchaseInvoice::factory()->create([
            'business_id' => $business->getKey(),
            'supplier_id' => $supplier->getKey(),
            'document_number' => 'PI-LIST-'.$i,
            'status' => $i === 17 ? PurchaseInvoice::STATUS_POSTED : PurchaseInvoice::STATUS_DRAFT,
            'total_amount' => '100.0000',
        ]);
    }

    get("/businesses/{$business->getKey()}/purchasing/invoices")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('invoices.data', 15)
            ->has('invoices.links')
            ->where('invoices.data.0.outstanding_amount', '100.0000'));

    get("/businesses/{$business->getKey()}/purchasing/invoices?search=PI-LIST-17")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices.data', 1));

    get("/businesses/{$business->getKey()}/purchasing/invoices?status=posted")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices.data', 1));
});

test('purchase orders, receipts and returns lists search and filter', function (): void {
    [$business, , $supplier, $warehouse] = purchasingListBusiness();

    $order = PurchaseOrder::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'document_number' => 'PO-LIST-1',
    ]);
    PurchaseOrder::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'document_number' => 'PO-OTHER-2',
    ]);

    get("/businesses/{$business->getKey()}/purchasing/orders?search=PO-LIST")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('orders.data', 1)
            ->has('orders.links')
            ->where('orders.data.0.document_number', 'PO-LIST-1'));

    PurchaseReceipt::factory()->create([
        'business_id' => $business->getKey(),
        'purchase_order_id' => $order->getKey(),
        'purchase_invoice_id' => null,
        'warehouse_id' => $warehouse->getKey(),
        'document_number' => 'PR-LIST-1',
    ]);

    get("/businesses/{$business->getKey()}/purchasing/receipts?supplier_id={$supplier->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('receipts.data', 1)
            ->where('receipts.data.0.supplier.name', 'مورد القائمة'));

    PurchaseReturn::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'document_number' => 'PRET-LIST-1',
    ]);

    get("/businesses/{$business->getKey()}/purchasing/returns?search=PRET-LIST")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('returns.data', 1));
});

test('rma, consignment and landed cost lists paginate and filter', function (): void {
    [$business, $owner, $supplier, $warehouse] = purchasingListBusiness();

    foreach (range(1, 16) as $i) {
        SupplierRma::factory()->create([
            'business_id' => $business->getKey(),
            'supplier_id' => $supplier->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'document_number' => 'RMA-LIST-'.$i,
        ]);
    }

    get("/businesses/{$business->getKey()}/purchasing/rmas")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('rmas.data', 15)
            ->has('rmas.links'));

    get("/businesses/{$business->getKey()}/purchasing/rmas?search=RMA-LIST-16")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('rmas.data', 1));

    ConsignmentReceipt::query()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'document_number' => 'CON-LIST-1',
        'status' => ConsignmentReceipt::STATUS_RECEIVED,
        'created_by' => $owner->getKey(),
    ]);

    get("/businesses/{$business->getKey()}/consignment?search=CON-LIST")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('receipts.data', 1)
            ->has('receipts.links')
            ->has('returns.data', 0));

    LandedCostDocument::query()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'document_number' => 'LC-LIST-1',
        'allocation_method' => LandedCostDocument::METHOD_VALUE,
        'total_amount' => '50.0000',
        'status' => LandedCostDocument::STATUS_DRAFT,
        'created_by' => $owner->getKey(),
    ]);

    get("/businesses/{$business->getKey()}/landed-cost?search=LC-LIST")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('documents.data', 1)
            ->has('documents.links'));
});
