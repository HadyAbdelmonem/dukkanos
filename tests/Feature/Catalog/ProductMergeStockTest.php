<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\CreateCableRollAction;
use App\Modules\Catalog\Actions\MergeProductAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\CreateStockReservationAction;
use App\Modules\Inventory\Actions\CutCableRollAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse, 3: Product, 4: Product} */
function mergeStockCatalogue(): array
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

    $survivor = createProduct(['business_id' => $business->getKey()]);
    $duplicate = createProduct(['business_id' => $business->getKey()]);

    return [$business, $owner, $warehouse, $survivor, $duplicate];
}

function mergeStock(Business $business, Warehouse $warehouse, User $owner, Product $survivor, Product $duplicate, string $survivorQty, string $duplicateQty, string $survivorCost, string $duplicateCost): void
{
    // One opening for the business (F6.3)
    // with both products at once.
    app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $survivor->getKey(), 'quantity' => $survivorQty, 'unit_cost' => $survivorCost],
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $duplicate->getKey(), 'quantity' => $duplicateQty, 'unit_cost' => $duplicateCost],
    ], $owner);
}

it('moves the duplicate stock to the survivor through explicit movements', function (): void {
    [$business, $owner, $warehouse, $survivor, $duplicate] = mergeStockCatalogue();
    mergeStock($business, $warehouse, $owner, $survivor, $duplicate, '10.000', '10.000', '20.0000', '30.0000');

    app(MergeProductAction::class)($survivor, $duplicate, $owner);

    // The duplicate is archived, its balance empty.
    expect($duplicate->fresh()->status)->toBe(Product::STATUS_ARCHIVED)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $duplicate->getKey(), null)->on_hand)->toBe('0.000')
        // The survivor holds both quantities at the
        // blended average: (10×20 + 10×30) / 20.
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $survivor->getKey(), null)->on_hand)->toBe('20.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $survivor->getKey(), null)->average_cost)->toBe('25.0000')
        // Two explicit movements, both sourced
        // at the merge, both carrying the
        // duplicate's SKU as the document.
        ->and(StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'product_merge')->count())->toBe(2)
        ->and(StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'product_merge')->where('movement_type', StockMovement::TYPE_TRANSFER_OUT)->firstOrFail()->base_quantity)->toBe('-10.000')
        ->and(StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'product_merge')->where('movement_type', StockMovement::TYPE_TRANSFER_IN)->firstOrFail()->base_quantity)->toBe('10.000')
        // The merge is audited with the moved
        // quantity; no journal was posted for
        // the move (both products share the
        // inventory account).
        ->and(AuditLog::query()->where('action', 'products.merged')->firstOrFail()->changes['moved_stock_quantity']['new'])->toBe('10.000')
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'product_merge')->count())->toBe(0);
});

it('moves the duplicate active reservations with the stock', function (): void {
    [$business, $owner, $warehouse, $survivor, $duplicate] = mergeStockCatalogue();
    mergeStock($business, $warehouse, $owner, $survivor, $duplicate, '10.000', '10.000', '25.0000', '25.0000');

    $reservation = app(CreateStockReservationAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $duplicate->getKey(),
        'quantity' => '4.000',
    ], $owner);

    app(MergeProductAction::class)($survivor, $duplicate, $owner);

    expect($reservation->fresh()->product_id)->toBe((int) $survivor->getKey())
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $duplicate->getKey(), null)->reserved)->toBe('0.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $survivor->getKey(), null)->reserved)->toBe('4.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $survivor->getKey(), null)->on_hand)->toBe('20.000');
});

it('moves live cable rolls to the survivor with the stock', function (): void {
    [$business, $owner, $warehouse, $survivor, $duplicate] = mergeStockCatalogue();
    mergeStock($business, $warehouse, $owner, $survivor, $duplicate, '10.000', '100.000', '25.0000', '10.0000');

    $roll = app(CreateCableRollAction::class)($business, $duplicate, [
        'original_length_m' => '100.000',
        'total_cost' => '1000.0000',
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    app(CutCableRollAction::class)($roll, ['length_m' => '15.000'], $owner);

    app(MergeProductAction::class)($survivor, $duplicate, $owner);

    expect($roll->fresh()->product_id)->toBe((int) $survivor->getKey())
        ->and($roll->fresh()->remaining_length_m)->toBe('85.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $survivor->getKey(), null)->on_hand)->toBe('95.000');
});

it('refuses a merge when the duplicate has variant-level stock', function (): void {
    [$business, $owner, $warehouse, $survivor, $duplicate] = mergeStockCatalogue();

    // Variants carry no business_id —
    // they are scoped via their product.
    $variant = ProductVariant::factory()->create([
        'product_id' => $duplicate->getKey(),
    ]);

    app(PostOpeningStockAction::class)($business, [[
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $duplicate->getKey(),
        'variant_id' => (int) $variant->getKey(),
        'quantity' => '5.000',
        'unit_cost' => '10.0000',
    ]], $owner);

    $refused = false;

    try {
        app(MergeProductAction::class)($survivor, $duplicate, $owner);
    } catch (ValidationException $e) {
        $refused = true;

        expect($e->errors())->toHaveKey('duplicate');
    }

    expect($refused)->toBeTrue()
        ->and($duplicate->fresh()->status)->toBe(Product::STATUS_ACTIVE)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $duplicate->getKey(), (int) $variant->getKey())->on_hand)->toBe('5.000');
});

it('posts no movements when the duplicate has no stock', function (): void {
    [$business, $owner, $warehouse, $survivor, $duplicate] = mergeStockCatalogue();

    app(MergeProductAction::class)($survivor, $duplicate, $owner);

    expect($duplicate->fresh()->status)->toBe(Product::STATUS_ARCHIVED)
        ->and(StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'product_merge')->count())->toBe(0)
        ->and(StockReservation::query()->where('business_id', $business->getKey())->count())->toBe(0);
});
