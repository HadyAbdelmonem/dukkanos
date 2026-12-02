<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\CreateStockReservationAction;
use App\Modules\Inventory\Actions\CreateStockTransferAction;
use App\Modules\Inventory\Actions\DispatchStockTransferAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Actions\RebuildStockBalancesAction;
use App\Modules\Inventory\Actions\ReceiveStockTransferAction;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse} */
function reconciliationBusiness(): array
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

/**
 * Opens one product at 10 units / 25.0000 and returns its id.
 */
function reconciliationProduct(Business $business, Warehouse $warehouse, User $owner): int
{
    $product = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [[
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'quantity' => '10.000',
        'unit_cost' => '25.0000',
    ]], $owner);

    return (int) $product->getKey();
}

/** @return array<string, mixed> */
function reconcile(Business $business): array
{
    return app(StockReconciliationService::class)->reconcile($business);
}

it('reports no drift and valuation equal to the GL on a clean business', function (): void {
    [$business, $owner, $warehouse] = reconciliationBusiness();
    reconciliationProduct($business, $warehouse, $owner);

    $report = reconcile($business);

    expect($report['drifted_keys'])->toBe(0)
        ->and($report['valuation_total'])->toBe('250.0000')
        ->and($report['gl_inventory_balance'])->toBe('250.0000')
        ->and($report['valuation_difference'])->toBe('0.0000')
        ->and($report['in_transit'])->toBe([])
        ->and($report['short_quantities'])->toBe([])
        ->and($report['provisional'])->toBe([]);
});

it('reports a corrupted balance row with the exact difference', function (): void {
    [$business, $owner, $warehouse] = reconciliationBusiness();
    $productId = reconciliationProduct($business, $warehouse, $owner);

    // Simulate a bug: the balance table
    // drifts from the ledger.
    StockBalance::query()
        ->where('business_id', $business->getKey())
        ->where('product_id', $productId)
        ->update(['on_hand' => '7.000']);

    $report = reconcile($business);

    expect($report['drifted_keys'])->toBe(1)
        ->and($report['keys'][0]['ledger_quantity'])->toBe('10.000')
        ->and($report['keys'][0]['balance_quantity'])->toBe('7.000')
        ->and($report['keys'][0]['difference'])->toBe('3.000')
        ->and($report['keys'][0]['status'])->toBe('drift');
});

it('reports a corrupted reserved column', function (): void {
    [$business, $owner, $warehouse] = reconciliationBusiness();
    $productId = reconciliationProduct($business, $warehouse, $owner);

    app(CreateStockReservationAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'quantity' => '4.000',
    ], $owner);

    StockBalance::query()
        ->where('business_id', $business->getKey())
        ->where('product_id', $productId)
        ->update(['reserved' => '1.000']);

    $report = reconcile($business);

    expect($report['drifted_keys'])->toBe(1)
        ->and($report['keys'][0]['reserved_balance'])->toBe('1.000')
        ->and($report['keys'][0]['reserved_calculated'])->toBe('4.000')
        ->and($report['keys'][0]['reserved_difference'])->toBe('3.000');
});

it('drifts the valuation vs the GL when a movement posts without a journal', function (): void {
    [$business, $owner, $warehouse] = reconciliationBusiness();
    $productId = reconciliationProduct($business, $warehouse, $owner);

    // A raw receipt: it moves the valuation
    // but posts no journal.
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'TEST-1',
        'unit_quantity' => '2.000',
        'unit_cost' => '30.0000',
    ], $owner);

    $report = reconcile($business);

    // (10 × 25 + 2 × 30) / 12 = 25.8333;
    // valuation 12 × 25.8333 = 309.9996.
    expect($report['valuation_total'])->toBe('309.9996')
        ->and($report['gl_inventory_balance'])->toBe('250.0000')
        ->and($report['valuation_difference'])->toBe('59.9996');
});

it('lists the in-transit gap', function (): void {
    [$business, $owner, $source] = reconciliationBusiness();
    $destination = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $source->branch_id,
    ]);
    $productId = reconciliationProduct($business, $source, $owner);

    $transfer = app(CreateStockTransferAction::class)($business, [
        'from_warehouse_id' => (int) $source->getKey(),
        'to_warehouse_id' => (int) $destination->getKey(),
        'in_transit' => true,
        'lines' => [['product_id' => $productId, 'quantity' => '4.000']],
    ], $owner);

    app(DispatchStockTransferAction::class)($transfer, $owner);

    $report = reconcile($business);

    expect($report['in_transit'])->toHaveCount(1)
        ->and($report['in_transit'][0]['quantity'])->toBe('4.000')
        ->and($report['in_transit'][0]['transfer_number'])->toBe($transfer->transfer_number);
});

it('lists the short quantity of a partial receipt', function (): void {
    [$business, $owner, $source] = reconciliationBusiness();
    $destination = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $source->branch_id,
    ]);
    $productId = reconciliationProduct($business, $source, $owner);

    $transfer = app(CreateStockTransferAction::class)($business, [
        'from_warehouse_id' => (int) $source->getKey(),
        'to_warehouse_id' => (int) $destination->getKey(),
        'in_transit' => true,
        'lines' => [['product_id' => $productId, 'quantity' => '4.000']],
    ], $owner);

    app(DispatchStockTransferAction::class)($transfer, $owner);
    app(ReceiveStockTransferAction::class)($transfer->fresh(), [
        (int) $transfer->lines()->firstOrFail()->getKey() => [
            'received_quantity' => '3.000',
            'damaged_quantity' => '0.000',
            'quarantined_quantity' => '0.000',
        ],
    ], $owner);

    $report = reconcile($business);

    expect($report['short_quantities'])->toHaveCount(1)
        ->and($report['short_quantities'][0]['quantity'])->toBe('1.000')
        ->and($report['in_transit'])->toBe([]);
});

it('lists a provisional balance', function (): void {
    [$business, $owner, $warehouse] = reconciliationBusiness();

    BusinessSettings::query()->where('business_id', $business->getKey())->update([
        'negative_stock_allowed' => true,
    ]);
    $business = $business->fresh();

    $productId = reconciliationProduct($business, $warehouse, $owner);

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'movement_type' => StockMovement::TYPE_SALE_ISSUE,
        'source_type' => 'sale_issue',
        'source_number' => 'TEST-1',
        'unit_quantity' => '-12.000',
        'unit_cost' => '0.0000',
    ], $owner);

    $report = reconcile($business);

    expect($report['provisional'])->toHaveCount(1)
        ->and($report['provisional'][0]['provisional_quantity'])->toBe('2.000')
        ->and($report['provisional'][0]['provisional_cost'])->toBe('25.0000');
});

it('rebuilds the balance table and leaves the ledger untouched', function (): void {
    [$business, $owner, $warehouse] = reconciliationBusiness();
    $productId = reconciliationProduct($business, $warehouse, $owner);

    StockBalance::query()
        ->where('business_id', $business->getKey())
        ->where('product_id', $productId)
        ->update(['on_hand' => '7.000', 'reserved' => '9.000']);

    $movementsBefore = StockMovement::query()->where('business_id', $business->getKey())->count();
    $journalsBefore = JournalEntry::query()->where('business_id', $business->getKey())->count();

    $result = app(RebuildStockBalancesAction::class)($business, $owner);

    expect($result)->toBe(['rebuilt' => 1, 'changed' => 1])
        ->and(reconcile($business)['drifted_keys'])->toBe(0)
        ->and(StockMovement::query()->where('business_id', $business->getKey())->count())->toBe($movementsBefore)
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe($journalsBefore)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'stock.balances_rebuilt')->count())->toBe(1);
});

it('rebuilds a missing balance row', function (): void {
    [$business, $owner, $warehouse] = reconciliationBusiness();
    $productId = reconciliationProduct($business, $warehouse, $owner);

    StockBalance::query()
        ->where('business_id', $business->getKey())
        ->where('product_id', $productId)
        ->delete();

    expect(reconcile($business)['keys'][0]['balance_quantity'])->toBe('0.000');

    app(RebuildStockBalancesAction::class)($business, $owner);

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->on_hand)->toBe('10.000')
        ->and(reconcile($business)['drifted_keys'])->toBe(0);
});

it('renders the reconciliation page and refuses a user without stock.manage', function (): void {
    [$business, $owner, $warehouse] = reconciliationBusiness();
    reconciliationProduct($business, $warehouse, $owner);

    get("/businesses/{$business->getKey()}/inventory/reconciliation")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/Reconciliation'));

    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_WAREHOUSE, null, (int) $warehouse->getKey());

    actingAs($scoped);

    get("/businesses/{$business->getKey()}/inventory/reconciliation")->assertForbidden();

    actingAs($owner);
});
