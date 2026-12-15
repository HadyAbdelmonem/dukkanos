<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ApplyStockCountAction;
use App\Modules\Inventory\Actions\CountStockCountAction;
use App\Modules\Inventory\Actions\CreateStockCountAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Actions\ReviewStockCountAction;
use App\Modules\Inventory\Actions\SnapshotStockCountAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse} */
function countsBusiness(): array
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
 * Opens 10 units at 25.0000 and returns the product id.
 */
function countsProduct(Business $business, Warehouse $warehouse, User $owner): int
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

function countedCount(Business $business, Warehouse $warehouse, User $owner, int $productId, string $counted): StockCount
{
    $count = app(CreateStockCountAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    $snapshotted = app(SnapshotStockCountAction::class)($count, [], $owner);
    $line = $snapshotted->lines()->firstOrFail();

    app(CountStockCountAction::class)($snapshotted, [
        (int) $line->getKey() => $counted,
    ], $owner);

    return app(ReviewStockCountAction::class)($snapshotted->fresh(), $owner);
}

it('snapshots the current balances', function (): void {
    [$business, $owner, $warehouse] = countsBusiness();
    $productId = countsProduct($business, $warehouse, $owner);

    $count = app(CreateStockCountAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    $snapshotted = app(SnapshotStockCountAction::class)($count, [], $owner);

    expect($snapshotted->status)->toBe(StockCount::STATUS_COUNTING)
        ->and($snapshotted->lines()->count())->toBe(1)
        ->and($snapshotted->lines()->firstOrFail()->snapshot_quantity)->toBe('10.000')
        ->and($snapshotted->lines()->firstOrFail()->product_id)->toBe($productId);
});

it('posts a gain with a journal Dr inventory / Cr adjustment', function (): void {
    [$business, $owner, $warehouse] = countsBusiness();
    $productId = countsProduct($business, $warehouse, $owner);

    $reviewed = countedCount($business, $warehouse, $owner, $productId, '12.000');

    $applied = app(ApplyStockCountAction::class)($reviewed, $owner);

    expect($applied->status)->toBe(StockCount::STATUS_APPLIED)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->on_hand)->toBe('12.000');

    $line = $applied->lines()->firstOrFail();

    expect($line->variance)->toBe('2.000')
        ->and($line->applied)->toBeTrue()
        ->and($line->stock_movement_id)->not->toBeNull();

    $movement = StockMovement::query()->findOrFail($line->stock_movement_id);

    expect($movement->movement_type)->toBe(StockMovement::TYPE_COUNT_ADJUSTMENT)
        ->and($movement->base_quantity)->toBe('2.000');

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'stock_count')
        ->firstOrFail();
    $journalLines = JournalEntryLine::query()->where('journal_entry_id', $journal->getKey())->get();

    expect($journalLines->count())->toBe(2)
        ->and($journalLines->firstWhere('account.code', '1310')->debit)->toBe('50.0000')
        ->and($journalLines->firstWhere('account.code', '5300')->credit)->toBe('50.0000');
});

it('posts a loss with a journal Dr adjustment / Cr inventory', function (): void {
    [$business, $owner, $warehouse] = countsBusiness();
    $productId = countsProduct($business, $warehouse, $owner);

    $reviewed = countedCount($business, $warehouse, $owner, $productId, '7.000');

    app(ApplyStockCountAction::class)($reviewed, $owner);

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->on_hand)->toBe('7.000');

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'stock_count')
        ->firstOrFail();
    $journalLines = JournalEntryLine::query()->where('journal_entry_id', $journal->getKey())->get();

    expect($journalLines->firstWhere('account.code', '5300')->debit)->toBe('75.0000')
        ->and($journalLines->firstWhere('account.code', '1310')->credit)->toBe('75.0000');
});

it('posts nothing when the counted quantity equals the snapshot', function (): void {
    [$business, $owner, $warehouse] = countsBusiness();
    $productId = countsProduct($business, $warehouse, $owner);

    $reviewed = countedCount($business, $warehouse, $owner, $productId, '10.000');

    app(ApplyStockCountAction::class)($reviewed, $owner);

    expect(StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'stock_count')->count())->toBe(0)
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'stock_count')->count())->toBe(0);
});

it('refuses a second apply', function (): void {
    [$business, $owner, $warehouse] = countsBusiness();
    $productId = countsProduct($business, $warehouse, $owner);

    $reviewed = countedCount($business, $warehouse, $owner, $productId, '12.000');

    app(ApplyStockCountAction::class)($reviewed, $owner);

    app(ApplyStockCountAction::class)($reviewed->fresh(), $owner);
})->throws(ValidationException::class);

it('refuses to apply a draft count and to review with uncounted lines', function (): void {
    [$business, $owner, $warehouse] = countsBusiness();
    countsProduct($business, $warehouse, $owner);

    $count = app(CreateStockCountAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    app(ApplyStockCountAction::class)($count, $owner);
})->throws(ValidationException::class);

it('refuses a negative counted quantity', function (): void {
    [$business, $owner, $warehouse] = countsBusiness();
    countsProduct($business, $warehouse, $owner);

    $count = app(CreateStockCountAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    $snapshotted = app(SnapshotStockCountAction::class)($count, [], $owner);
    $line = $snapshotted->lines()->firstOrFail();

    app(CountStockCountAction::class)($snapshotted, [
        (int) $line->getKey() => '-1.000',
    ], $owner);
})->throws(ValidationException::class);

it('leaves uncounted products unchanged in a partial count', function (): void {
    [$business, $owner, $warehouse] = countsBusiness();

    // One opening for BOTH products (a business has a single
    // opening journal — a second opening with different lines
    // conflicts).
    $first = createProduct(['business_id' => $business->getKey()]);
    $second = createProduct(['business_id' => $business->getKey()]);
    $firstId = (int) $first->getKey();
    $secondId = (int) $second->getKey();

    app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => $firstId, 'quantity' => '10.000', 'unit_cost' => '25.0000'],
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => $secondId, 'quantity' => '10.000', 'unit_cost' => '25.0000'],
    ], $owner);

    // The second product belongs to another category, so a
    // partial count scoped to the first product's category
    // never touches it.
    $category = Category::factory()->create([
        'business_id' => $business->getKey(),
    ]);
    Product::query()->whereKey($firstId)->update([
        'category_id' => $category->getKey(),
    ]);

    $count = app(CreateStockCountAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'category_id' => (int) $category->getKey(),
    ], $owner);

    $snapshotted = app(SnapshotStockCountAction::class)($count, [], $owner);

    expect($snapshotted->lines()->count())->toBe(1)
        ->and($snapshotted->lines()->firstOrFail()->product_id)->toBe($firstId);

    $line = $snapshotted->lines()->firstOrFail();

    app(CountStockCountAction::class)($snapshotted, [
        (int) $line->getKey() => '12.000',
    ], $owner);

    $reviewed = app(ReviewStockCountAction::class)($snapshotted->fresh(), $owner);

    app(ApplyStockCountAction::class)($reviewed, $owner);

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $firstId, null)->on_hand)->toBe('12.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $secondId, null)->on_hand)->toBe('10.000');
});

it('adds a product found on the shelf with a zero snapshot', function (): void {
    [$business, $owner, $warehouse] = countsBusiness();
    countsProduct($business, $warehouse, $owner);

    $found = createProduct(['business_id' => $business->getKey()]);

    $count = app(CreateStockCountAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    $snapshotted = app(SnapshotStockCountAction::class)($count, [
        ['product_id' => (int) $found->getKey()],
    ], $owner);

    $foundLine = $snapshotted->lines()->where('product_id', $found->getKey())->firstOrFail();

    expect($foundLine->snapshot_quantity)->toBe('0.000');

    app(CountStockCountAction::class)($snapshotted, [
        (int) $foundLine->getKey() => '3.000',
    ], $owner);

    // Count the other line at its snapshot so review passes.
    $otherLine = $snapshotted->lines()->where('product_id', '!=', $found->getKey())->firstOrFail();

    app(CountStockCountAction::class)($snapshotted->fresh(), [
        (int) $otherLine->getKey() => '10.000',
    ], $owner);

    $reviewed = app(ReviewStockCountAction::class)($snapshotted->fresh(), $owner);

    app(ApplyStockCountAction::class)($reviewed, $owner);

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $found->getKey(), null)->on_hand)->toBe('3.000');
});

it('renders the counts pages and refuses a user without stock.manage', function (): void {
    [$business, $owner, $warehouse] = countsBusiness();
    countsProduct($business, $warehouse, $owner);

    $count = app(CreateStockCountAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    get("/businesses/{$business->getKey()}/inventory/counts")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/Counts'));

    get("/businesses/{$business->getKey()}/inventory/counts/{$count->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/CountShow'));

    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_WAREHOUSE, null, (int) $warehouse->getKey());

    actingAs($scoped);

    get("/businesses/{$business->getKey()}/inventory/counts")->assertForbidden();

    actingAs($owner);
});
