<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ApplyStockCountAction;
use App\Modules\Inventory\Actions\CountStockCountAction;
use App\Modules\Inventory\Actions\CreateStockCountAction;
use App\Modules\Inventory\Actions\CreateStockReservationAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Actions\ReviewStockCountAction;
use App\Modules\Inventory\Actions\SnapshotStockCountAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryValuationService;
use App\Modules\Inventory\Services\StockReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse} */
function reportsBusiness(): array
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
function reportsProduct(Business $business, Warehouse $warehouse, User $owner, string $quantity, string $cost, array $overrides = []): int
{
    $product = createProduct(array_merge(['business_id' => $business->getKey()], $overrides));
    $productId = (int) $product->getKey();

    app(PostOpeningStockAction::class)($business, [[
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'quantity' => $quantity,
        'unit_cost' => $cost,
    ]], $owner);

    return $productId;
}

it('reports available as on-hand minus reserved', function (): void {
    [$business, $owner, $warehouse] = reportsBusiness();
    $productId = reportsProduct($business, $warehouse, $owner, '10.000', '25.0000');

    app(CreateStockReservationAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'quantity' => '4.000',
    ], $owner);

    $rows = app(StockReportService::class)->onHand($business);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['on_hand'])->toBe('10.000')
        ->and($rows[0]['reserved'])->toBe('4.000')
        ->and($rows[0]['available'])->toBe('6.000')
        ->and($rows[0]['value'])->toBe('250.0000');
});

it('lists a product below its minimum stock as low and one at zero as out', function (): void {
    [$business, $owner, $warehouse] = reportsBusiness();

    // One opening for the business (F6.3)
    // with three products at once.
    $low = createProduct(['business_id' => $business->getKey(), 'minimum_stock' => '5.000']);
    $out = createProduct(['business_id' => $business->getKey()]);
    $fine = createProduct(['business_id' => $business->getKey(), 'minimum_stock' => '5.000']);

    app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $low->getKey(), 'quantity' => '3.000', 'unit_cost' => '10.0000'],
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $out->getKey(), 'quantity' => '2.000', 'unit_cost' => '10.0000'],
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $fine->getKey(), 'quantity' => '10.000', 'unit_cost' => '10.0000'],
    ], $owner);

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $out->getKey(),
        'movement_type' => StockMovement::TYPE_SALE_ISSUE,
        'source_type' => 'sale_issue',
        'source_number' => 'TEST-1',
        'unit_quantity' => '-2.000',
        'unit_cost' => '0.0000',
    ], $owner);

    $rows = app(StockReportService::class)->lowStock($business);

    expect($rows)->toHaveCount(2)
        ->and(collect($rows)->firstWhere('product_id', (int) $low->getKey())['status'])->toBe('low')
        ->and(collect($rows)->firstWhere('product_id', (int) $out->getKey())['status'])->toBe('out')
        ->and(collect($rows)->firstWhere('product_id', (int) $fine->getKey()))->toBeNull();
});

it('totals the valuation from the on-hand rows', function (): void {
    [$business, $owner, $warehouse] = reportsBusiness();

    $first = createProduct(['business_id' => $business->getKey()]);
    $second = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $first->getKey(), 'quantity' => '10.000', 'unit_cost' => '25.0000'],
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $second->getKey(), 'quantity' => '5.000', 'unit_cost' => '40.0000'],
    ], $owner);

    $valuation = app(InventoryValuationService::class)->valuation($business);

    expect($valuation['total'])->toBe('450.0000')
        ->and($valuation['rows'])->toHaveCount(2);
});

it('lists only counts with a variance', function (): void {
    [$business, $owner, $warehouse] = reportsBusiness();

    $varied = createProduct(['business_id' => $business->getKey()]);
    $exact = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $varied->getKey(), 'quantity' => '10.000', 'unit_cost' => '25.0000'],
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $exact->getKey(), 'quantity' => '10.000', 'unit_cost' => '25.0000'],
    ], $owner);

    $applyCount = function (int $productId, string $counted) use ($business, $warehouse, $owner): void {
        $count = app(CreateStockCountAction::class)($business, [
            'warehouse_id' => (int) $warehouse->getKey(),
        ], $owner);

        $snapshotted = app(SnapshotStockCountAction::class)($count, [], $owner);
        $line = $snapshotted->lines()->where('product_id', $productId)->firstOrFail();

        app(CountStockCountAction::class)($snapshotted, [
            (int) $line->getKey() => $counted,
        ], $owner);

        // The other product stays uncounted —
        // a partial count. Review refuses
        // uncounted lines, so count the other
        // line at ITS snapshot (its balance
        // may have moved since the last count).
        $other = $snapshotted->lines()->where('product_id', '!=', $productId)->firstOrFail();

        app(CountStockCountAction::class)($snapshotted->fresh(), [
            (int) $other->getKey() => (string) $other->snapshot_quantity,
        ], $owner);

        app(ReviewStockCountAction::class)($snapshotted->fresh(), $owner);
        app(ApplyStockCountAction::class)($snapshotted->fresh(), $owner);
    };

    $applyCount((int) $varied->getKey(), '12.000');
    $applyCount((int) $exact->getKey(), '10.000');

    $rows = app(StockReportService::class)->countVariances($business);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['gain'])->toBe('2.000')
        ->and($rows[0]['loss'])->toBe('0.000')
        ->and($rows[0]['variance_lines'])->toBe(1);
});

it('renders the reports page, exports the on-hand CSV, and refuses a user without stock.view', function (): void {
    [$business, $owner, $warehouse] = reportsBusiness();
    reportsProduct($business, $warehouse, $owner, '10.000', '25.0000');

    get("/businesses/{$business->getKey()}/inventory/reports")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/Reports'));

    $export = get("/businesses/{$business->getKey()}/inventory/reports/on-hand/export");

    $export->assertOk();
    expect($export->streamedContent())->toContain('10.000');

    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_CASHIER, null, null, null);

    actingAs($scoped);

    get("/businesses/{$business->getKey()}/inventory/reports")->assertForbidden();
    get("/businesses/{$business->getKey()}/inventory/reports/on-hand/export")->assertForbidden();

    actingAs($owner);
});
