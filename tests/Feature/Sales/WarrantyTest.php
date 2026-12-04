<?php

declare(strict_types=1);

use App\Models\AuditLog;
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
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\Warranty;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/**
 * Basic pilot warranty (F8.15, E8.19): a card is registered from a
 * posted invoice line, looked up by serial / customer / invoice,
 * and its claims move through the status flow. Full service tickets
 * (diagnosis, technician, parts/labor, repair costing) are Phase 16.
 */
beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with one product priced 10.00 a piece in the seeded
 * Retail list, 14% tax, 100 pieces of stock at 6.00, a funded
 * cashbox, a regular customer, a cashier, a manager, an accountant
 * and a warehouse user.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: User, 6: Product, 7: Unit, 8: Branch, 9: Warehouse, 10: Customer}
 */
function warBusiness(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['barcode' => '6221234567890', 'tax_class' => 'standard']);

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

    TaxRate::create([
        'business_id' => $business->getKey(),
        'name' => 'ضريبة 14%',
        'rate' => '14',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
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

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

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

/**
 * A posted invoice for $quantity pieces of the piece product
 * (10.00 each, 14% tax): 10 pieces = 114.00.
 */
function warPostedInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity = '10'): SalesInvoice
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

/** A draft invoice (never posted). */
function warDraftInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece): SalesInvoice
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

/** A second product in the same business, priced and stocked, for the serial tests. */
function warSecondProduct(Business $business, Unit $piece): Product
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
 * Registers a card on the invoice's first line; returns the created warranty id.
 *
 * @param  array<string, mixed>  $overrides
 */
function warCreateCard(Business $business, SalesInvoice $invoice, array $overrides = []): int
{
    $line = $invoice->lines()->firstOrFail();

    $response = postJson("/businesses/{$business->getKey()}/sales/warranties", array_merge([
        'sales_invoice_line_id' => (int) $line->getKey(),
        'serial_number' => 'SN-1001',
        'terms' => 'ضمان سنة ضد عيوب الصناعة',
    ], $overrides));
    $response->assertCreated();

    return (int) $response->json('warranty.id');
}

function warFileClaim(Business $business, int $warrantyId, string $description = 'الجهاز لا يعمل'): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/warranties/{$warrantyId}/claims", [
        'description' => $description,
    ]);
    $response->assertCreated();

    return (int) $response->json('claim.id');
}

/** @return TestResponse<JsonResponse> */
function warChangeStatus(Business $business, int $warrantyId, int $claimId, string $status): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/warranties/{$warrantyId}/claims/{$claimId}/status", [
        'status' => $status,
    ]);
}

it('registers a card from a posted invoice line with the linkage, serial, coverage and terms (E8.19)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = warBusiness();
    $invoice = warPostedInvoice($business, $customer, $warehouse, $product, $piece);

    actingAs($owner);

    $response = postJson("/businesses/{$business->getKey()}/sales/warranties", [
        'sales_invoice_line_id' => (int) $invoice->lines()->firstOrFail()->getKey(),
        'serial_number' => 'SN-1001',
        'lot_number' => 'LOT-7',
        'terms' => 'ضمان سنة ضد عيوب الصناعة',
    ]);

    $response->assertCreated()
        ->assertJsonPath('warranty.warranty_number', 'WRT-0001')
        ->assertJsonPath('warranty.status', 'active')
        ->assertJsonPath('warranty.serial_number', 'SN-1001')
        ->assertJsonPath('warranty.lot_number', 'LOT-7')
        ->assertJsonPath('warranty.terms', 'ضمان سنة ضد عيوب الصناعة');

    $warranty = Warranty::query()->findOrFail((int) $response->json('warranty.id'));

    expect($warranty->coverage_start_date->toDateString())->toBe('2026-12-02')
        ->and($warranty->coverage_end_date->toDateString())->toBe('2027-12-02');

    expect((int) $warranty->customer_id)->toBe((int) $customer->getKey())
        ->and((int) $warranty->sales_invoice_id)->toBe((int) $invoice->getKey())
        ->and((int) $warranty->product_id)->toBe((int) $product->getKey())
        ->and($warranty->isExpired())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'warranty.created')->where('auditable_id', (int) $warranty->getKey())->exists())->toBeTrue();
});

it('refuses a card from a draft invoice line and from a cancelled invoice (E8.19)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = warBusiness();

    actingAs($owner);

    $draft = warDraftInvoice($business, $customer, $warehouse, $product, $piece);

    postJson("/businesses/{$business->getKey()}/sales/warranties", [
        'sales_invoice_line_id' => (int) $draft->lines()->firstOrFail()->getKey(),
    ])->assertStatus(422);

    $invoice = warPostedInvoice($business, $customer, $warehouse, $product, $piece);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/cancel", [
        'cancel_reason' => 'Wrong customer',
    ])->assertOk();

    postJson("/businesses/{$business->getKey()}/sales/warranties", [
        'sales_invoice_line_id' => (int) $invoice->lines()->firstOrFail()->getKey(),
    ])->assertStatus(422);
});

it('refuses a duplicate serial for the same product but allows the same serial for another product and several no-serial cards (E8.19)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = warBusiness();
    $invoice = warPostedInvoice($business, $customer, $warehouse, $product, $piece);

    actingAs($owner);

    $lineId = (int) $invoice->lines()->firstOrFail()->getKey();

    postJson("/businesses/{$business->getKey()}/sales/warranties", [
        'sales_invoice_line_id' => $lineId,
        'serial_number' => 'SN-1001',
    ])->assertCreated();

    postJson("/businesses/{$business->getKey()}/sales/warranties", [
        'sales_invoice_line_id' => $lineId,
        'serial_number' => 'SN-1001',
    ])->assertStatus(422);

    // The same serial under a different product is a different unit.
    $otherProduct = warSecondProduct($business, $piece);
    $otherInvoice = warPostedInvoice($business, $customer, $warehouse, $otherProduct, $piece);

    postJson("/businesses/{$business->getKey()}/sales/warranties", [
        'sales_invoice_line_id' => (int) $otherInvoice->lines()->firstOrFail()->getKey(),
        'serial_number' => 'SN-1001',
    ])->assertCreated();

    // Several cards without a serial cover the same line.
    postJson("/businesses/{$business->getKey()}/sales/warranties", [
        'sales_invoice_line_id' => $lineId,
    ])->assertCreated();
    postJson("/businesses/{$business->getKey()}/sales/warranties", [
        'sales_invoice_line_id' => $lineId,
    ])->assertCreated();
});

it('finds a card by serial, customer and invoice number, and hides a foreign business card (E8.19)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = warBusiness();
    $invoice = warPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $warrantyId = warCreateCard($business, $invoice);

    // A second business with its own card (a full fixture: the second
    // conversionProduct re-authenticates as that business's owner).
    [$otherBusiness, $otherOwner, $otherCashier, $otherManager, $otherAccountant, $otherWarehouseUser, $otherProduct, $otherPiece, $otherBranch, $otherWarehouse, $otherCustomer] = warBusiness();
    $otherInvoice = warPostedInvoice($otherBusiness, $otherCustomer, $otherWarehouse, $otherProduct, $otherPiece);
    $otherCardId = warCreateCard($otherBusiness, $otherInvoice);

    actingAs($owner);

    get("/businesses/{$business->getKey()}/sales/warranties?q=SN-1001")
        ->assertInertia(fn ($page) => $page
            ->where('warranties.data', fn ($data) => count($data) === 1 && (int) $data[0]['id'] === $warrantyId));

    get("/businesses/{$business->getKey()}/sales/warranties?q=".urlencode((string) $customer->name))
        ->assertInertia(fn ($page) => $page
            ->where('warranties.data', fn ($data) => count($data) === 1));

    get("/businesses/{$business->getKey()}/sales/warranties?q={$invoice->document_number}")
        ->assertInertia(fn ($page) => $page
            ->where('warranties.data', fn ($data) => count($data) === 1));

    // The foreign card is not in this business's list…
    get("/businesses/{$business->getKey()}/sales/warranties")
        ->assertInertia(fn ($page) => $page
            ->where('warranties.data', fn ($data) => count($data) === 1));

    // …and its show page does not resolve here.
    get("/businesses/{$business->getKey()}/sales/warranties/{$otherCardId}")->assertNotFound();
});

it('lists only expired cards with the expired filter (E8.19)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = warBusiness();
    $invoice = warPostedInvoice($business, $customer, $warehouse, $product, $piece);

    actingAs($owner);

    $expiredId = warCreateCard($business, $invoice, [
        'serial_number' => 'SN-OLD',
        'coverage_start_date' => '2025-01-01',
        'coverage_end_date' => '2025-06-01',
    ]);
    $activeId = warCreateCard($business, $invoice, ['serial_number' => 'SN-NEW']);

    get("/businesses/{$business->getKey()}/sales/warranties?expired=1")
        ->assertInertia(fn ($page) => $page
            ->where('warranties.data', fn ($data) => count($data) === 1 && (int) $data[0]['id'] === $expiredId));

    get("/businesses/{$business->getKey()}/sales/warranties?expired=0")
        ->assertInertia(fn ($page) => $page
            ->where('warranties.data', fn ($data) => count($data) === 1 && (int) $data[0]['id'] === $activeId));
});

it('moves a claim through filed, in review, approved, resolved and closed, and rejects on the other path (E8.19)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = warBusiness();
    $invoice = warPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $warrantyId = warCreateCard($business, $invoice);

    actingAs($owner);

    $claimId = warFileClaim($business, $warrantyId);

    warChangeStatus($business, $warrantyId, $claimId, 'in_review')->assertOk();
    warChangeStatus($business, $warrantyId, $claimId, 'approved')->assertOk();
    warChangeStatus($business, $warrantyId, $claimId, 'resolved')->assertOk();
    warChangeStatus($business, $warrantyId, $claimId, 'closed')->assertOk();

    expect(Warranty::query()->findOrFail($warrantyId)->claims()->firstOrFail()->status)->toBe('closed')
        ->and(AuditLog::query()->where('action', 'warranty.claim_status_changed')->where('auditable_id', $claimId)->count())->toBe(4);

    // The reject path.
    $secondClaimId = warFileClaim($business, $warrantyId, 'الجهاز يسخن');

    warChangeStatus($business, $warrantyId, $secondClaimId, 'rejected')->assertOk();
    warChangeStatus($business, $warrantyId, $secondClaimId, 'closed')->assertOk();

    // An invalid transition is refused: filed cannot jump to resolved.
    $thirdClaimId = warFileClaim($business, $warrantyId, 'زر مكسور');

    warChangeStatus($business, $warrantyId, $thirdClaimId, 'resolved')->assertStatus(422);
});

it('refuses a claim on an expired warranty and on a voided warranty (E8.19)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = warBusiness();
    $invoice = warPostedInvoice($business, $customer, $warehouse, $product, $piece);

    actingAs($owner);

    $expiredId = warCreateCard($business, $invoice, [
        'serial_number' => 'SN-OLD',
        'coverage_start_date' => '2025-01-01',
        'coverage_end_date' => '2025-06-01',
    ]);

    postJson("/businesses/{$business->getKey()}/sales/warranties/{$expiredId}/claims", [
        'description' => 'الجهاز لا يعمل',
    ])->assertStatus(422);

    $voidedId = warCreateCard($business, $invoice, ['serial_number' => 'SN-VOID']);

    postJson("/businesses/{$business->getKey()}/sales/warranties/{$voidedId}/void", [
        'void_reason' => 'العميل أرجع الجهاز',
    ])->assertOk();

    postJson("/businesses/{$business->getKey()}/sales/warranties/{$voidedId}/claims", [
        'description' => 'الجهاز لا يعمل',
    ])->assertStatus(422);
});

it('lets the cashier view but not manage, and refuses the warehouse user everywhere (E8.19)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = warBusiness();
    $invoice = warPostedInvoice($business, $customer, $warehouse, $product, $piece);

    actingAs($owner);
    $warrantyId = warCreateCard($business, $invoice);

    actingAs($cashier);

    get("/businesses/{$business->getKey()}/sales/warranties")->assertOk();
    get("/businesses/{$business->getKey()}/sales/warranties/{$warrantyId}")->assertOk();
    get("/businesses/{$business->getKey()}/sales/warranties/{$warrantyId}/print")->assertOk();

    postJson("/businesses/{$business->getKey()}/sales/warranties", [
        'sales_invoice_line_id' => (int) $invoice->lines()->firstOrFail()->getKey(),
    ])->assertForbidden();
    postJson("/businesses/{$business->getKey()}/sales/warranties/{$warrantyId}/claims", [
        'description' => 'الجهاز لا يعمل',
    ])->assertForbidden();
    postJson("/businesses/{$business->getKey()}/sales/warranties/{$warrantyId}/void", [
        'void_reason' => 'test',
    ])->assertForbidden();

    actingAs($warehouseUser);

    get("/businesses/{$business->getKey()}/sales/warranties")->assertForbidden();
    get("/businesses/{$business->getKey()}/sales/warranties/{$warrantyId}")->assertForbidden();
    get("/businesses/{$business->getKey()}/sales/warranties/{$warrantyId}/print")->assertForbidden();

    actingAs($manager);

    postJson("/businesses/{$business->getKey()}/sales/warranties", [
        'sales_invoice_line_id' => (int) $invoice->lines()->firstOrFail()->getKey(),
        'serial_number' => 'SN-MGR',
    ])->assertCreated();
});

it('voids an active card with a reason and refuses a second void (E8.19)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = warBusiness();
    $invoice = warPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $warrantyId = warCreateCard($business, $invoice);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/sales/warranties/{$warrantyId}/void", [
        'void_reason' => 'العميل أرجع الجهاز',
    ])->assertOk()
        ->assertJsonPath('warranty.status', 'voided')
        ->assertJsonPath('warranty.void_reason', 'العميل أرجع الجهاز');

    expect(Warranty::query()->findOrFail($warrantyId)->isVoided())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'warranty.voided')->where('auditable_id', $warrantyId)->exists())->toBeTrue();

    postJson("/businesses/{$business->getKey()}/sales/warranties/{$warrantyId}/void", [
        'void_reason' => 'again',
    ])->assertStatus(422);
});

it('audits a correction and never lets the linkage change through the update endpoint (E8.19)', function () {
    [$business, $owner, $cashier, $manager, $accountant, $warehouseUser, $product, $piece, $branch, $warehouse, $customer] = warBusiness();
    $invoice = warPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $warrantyId = warCreateCard($business, $invoice);

    $otherCustomer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $otherProduct = createProduct(['business_id' => $business->getKey()]);

    actingAs($owner);

    putJson("/businesses/{$business->getKey()}/sales/warranties/{$warrantyId}", [
        'customer_id' => (int) $otherCustomer->getKey(),
        'product_id' => (int) $otherProduct->getKey(),
        'terms' => 'ضمان سنتين ضد عيوب الصناعة',
        'coverage_end_date' => '2028-12-02',
    ])->assertOk();

    $warranty = Warranty::query()->findOrFail($warrantyId);

    expect($warranty->terms)->toBe('ضمان سنتين ضد عيوب الصناعة')
        ->and($warranty->coverage_end_date->toDateString())->toBe('2028-12-02')
        ->and((int) $warranty->customer_id)->toBe((int) $customer->getKey())
        ->and((int) $warranty->product_id)->toBe((int) $product->getKey())
        ->and((int) $warranty->sales_invoice_id)->toBe((int) $invoice->getKey());

    $audit = AuditLog::query()
        ->where('action', 'warranty.updated')
        ->where('auditable_id', $warrantyId)
        ->firstOrFail();

    expect($audit->changes['terms']['old'])->toBe('ضمان سنة ضد عيوب الصناعة')
        ->and($audit->changes['terms']['new'])->toBe('ضمان سنتين ضد عيوب الصناعة');
});
