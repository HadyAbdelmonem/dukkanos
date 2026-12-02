<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\CreateStockTransferAction;
use App\Modules\Inventory\Actions\DispatchStockTransferAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Actions\SetStockCostAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCostCorrection;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryValuationService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse} */
function costingBusiness(): array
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
 * Opens one product at the given quantity and cost and returns its id.
 */
function costingProduct(Business $business, Warehouse $warehouse, User $owner, string $quantity, string $cost): int
{
    $product = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [[
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'quantity' => $quantity,
        'unit_cost' => $cost,
    ]], $owner);

    return (int) $product->getKey();
}

function costingMovement(Business $business, Warehouse $warehouse, int $productId, string $type, string $quantity, string $cost, User $owner): StockMovement
{
    return app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'movement_type' => $type,
        'source_type' => $type,
        'source_number' => 'TEST-1',
        'unit_quantity' => $quantity,
        'unit_cost' => $cost,
    ], $owner);
}

function costingAverage(Business $business, Warehouse $warehouse, int $productId): string
{
    return StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->average_cost;
}

it('mixes receipts at different prices into the weighted average', function (): void {
    [$business, $owner, $warehouse] = costingBusiness();
    $productId = costingProduct($business, $warehouse, $owner, '10.000', '25.0000');

    costingMovement($business, $warehouse, $productId, StockMovement::TYPE_PURCHASE_RECEIPT, '10.000', '30.0000', $owner);

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->on_hand)->toBe('20.000')
        ->and(costingAverage($business, $warehouse, $productId))->toBe('27.5000');
});

it('issues a partial sale at the current average and leaves the average unchanged', function (): void {
    [$business, $owner, $warehouse] = costingBusiness();
    $productId = costingProduct($business, $warehouse, $owner, '10.000', '25.0000');
    costingMovement($business, $warehouse, $productId, StockMovement::TYPE_PURCHASE_RECEIPT, '10.000', '30.0000', $owner);

    $sale = costingMovement($business, $warehouse, $productId, StockMovement::TYPE_SALE_ISSUE, '-5.000', '0.0000', $owner);

    expect($sale->unit_cost)->toBe('27.5000')
        ->and($sale->is_provisional_cost)->toBeFalse()
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->on_hand)->toBe('15.000')
        ->and(costingAverage($business, $warehouse, $productId))->toBe('27.5000');
});

it('re-enters a linked return at the original sale-line cost', function (): void {
    [$business, $owner, $warehouse] = costingBusiness();
    $productId = costingProduct($business, $warehouse, $owner, '10.000', '25.0000');
    costingMovement($business, $warehouse, $productId, StockMovement::TYPE_SALE_ISSUE, '-5.000', '0.0000', $owner);
    costingMovement($business, $warehouse, $productId, StockMovement::TYPE_PURCHASE_RECEIPT, '10.000', '40.0000', $owner);

    expect(costingAverage($business, $warehouse, $productId))->toBe('35.0000');

    // The return carries the ORIGINAL sale-line cost (25), not
    // the current average (35): (15 × 35 + 2 × 25) / 17 = 33.8235.
    costingMovement($business, $warehouse, $productId, StockMovement::TYPE_SALES_RETURN, '2.000', '25.0000', $owner);

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->on_hand)->toBe('17.000')
        ->and(costingAverage($business, $warehouse, $productId))->toBe('33.8235');
});

it('re-enters a no-invoice return at the current average', function (): void {
    [$business, $owner, $warehouse] = costingBusiness();
    $productId = costingProduct($business, $warehouse, $owner, '10.000', '25.0000');
    costingMovement($business, $warehouse, $productId, StockMovement::TYPE_PURCHASE_RECEIPT, '10.000', '30.0000', $owner);

    costingMovement($business, $warehouse, $productId, StockMovement::TYPE_SALES_RETURN, '2.000', '27.5000', $owner);

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->on_hand)->toBe('22.000')
        ->and(costingAverage($business, $warehouse, $productId))->toBe('27.5000');
});

it('posts the documented correction when a late receipt follows a provisional issue', function (): void {
    [$business, $owner, $warehouse] = costingBusiness();

    BusinessSettings::query()->where('business_id', $business->getKey())->update([
        'negative_stock_allowed' => true,
    ]);
    $business = $business->fresh();

    $productId = costingProduct($business, $warehouse, $owner, '10.000', '25.0000');

    // 10 real units at 25, 2 provisional at 25.
    $sale = costingMovement($business, $warehouse, $productId, StockMovement::TYPE_SALE_ISSUE, '-12.000', '0.0000', $owner);

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null);

    expect($sale->unit_cost)->toBe('25.0000')
        ->and($sale->is_provisional_cost)->toBeTrue()
        ->and($balance->on_hand)->toBe('-2.000')
        ->and($balance->provisional_quantity)->toBe('2.000')
        ->and($balance->provisional_cost)->toBe('25.0000');

    // The late receipt at 30 corrects 2 × (30 − 25) = 10.
    $receipt = costingMovement($business, $warehouse, $productId, StockMovement::TYPE_PURCHASE_RECEIPT, '5.000', '30.0000', $owner);

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null);

    expect($balance->on_hand)->toBe('3.000')
        ->and($balance->provisional_quantity)->toBe('0.000')
        ->and(costingAverage($business, $warehouse, $productId))->toBe('30.0000');

    $correction = StockCostCorrection::query()->where('business_id', $business->getKey())->firstOrFail();

    expect($correction->quantity)->toBe('2.000')
        ->and($correction->provisional_cost)->toBe('25.0000')
        ->and($correction->actual_cost)->toBe('30.0000')
        ->and($correction->amount)->toBe('10.0000')
        ->and($correction->receipt_movement_id)->toBe((int) $receipt->getKey())
        ->and($correction->journal_entry_id)->not->toBeNull();

    $journalLines = JournalEntryLine::query()->where('journal_entry_id', $correction->journal_entry_id)->get();

    expect($journalLines->firstWhere('account.code', '5100')->debit)->toBe('10.0000')
        ->and($journalLines->firstWhere('account.code', '1310')->credit)->toBe('10.0000');

    // The original sale movement keeps its cost — never rewritten.
    expect($sale->fresh()->unit_cost)->toBe('25.0000');
});

it('flips the correction direction when the receipt is cheaper than the provisional cost', function (): void {
    [$business, $owner, $warehouse] = costingBusiness();

    BusinessSettings::query()->where('business_id', $business->getKey())->update([
        'negative_stock_allowed' => true,
    ]);
    $business = $business->fresh();

    $productId = costingProduct($business, $warehouse, $owner, '10.000', '25.0000');
    costingMovement($business, $warehouse, $productId, StockMovement::TYPE_SALE_ISSUE, '-12.000', '0.0000', $owner);

    costingMovement($business, $warehouse, $productId, StockMovement::TYPE_PURCHASE_RECEIPT, '5.000', '20.0000', $owner);

    $correction = StockCostCorrection::query()->where('business_id', $business->getKey())->firstOrFail();

    expect($correction->amount)->toBe('-10.0000');

    $journalLines = JournalEntryLine::query()->where('journal_entry_id', $correction->journal_entry_id)->get();

    expect($journalLines->firstWhere('account.code', '1310')->debit)->toBe('10.0000')
        ->and($journalLines->firstWhere('account.code', '5100')->credit)->toBe('10.0000');
});

it('posts no journal when the correction amount is zero', function (): void {
    [$business, $owner, $warehouse] = costingBusiness();

    BusinessSettings::query()->where('business_id', $business->getKey())->update([
        'negative_stock_allowed' => true,
    ]);
    $business = $business->fresh();

    $productId = costingProduct($business, $warehouse, $owner, '10.000', '25.0000');
    costingMovement($business, $warehouse, $productId, StockMovement::TYPE_SALE_ISSUE, '-12.000', '0.0000', $owner);

    // The receipt costs exactly the provisional cost — nothing to correct.
    costingMovement($business, $warehouse, $productId, StockMovement::TYPE_PURCHASE_RECEIPT, '5.000', '25.0000', $owner);

    expect(StockCostCorrection::query()->where('business_id', $business->getKey())->count())->toBe(0)
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'cost_correction')->count())->toBe(0)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->provisional_quantity)->toBe('0.000');
});

it('mixes the averages when a transfer lands in a non-fresh balance', function (): void {
    [$business, $owner, $source] = costingBusiness();
    $destination = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $source->branch_id,
    ]);

    $productId = costingProduct($business, $destination, $owner, '10.000', '20.0000');

    $sourceProduct = createProduct(['business_id' => $business->getKey()]);
    $sourceProductId = (int) $sourceProduct->getKey();

    // The source holds the same product at 30 — open it there
    // through a second opening line is impossible (one opening
    // per business), so record the source stock as a receipt.
    costingMovement($business, $source, $sourceProductId, StockMovement::TYPE_PURCHASE_RECEIPT, '10.000', '30.0000', $owner);

    // The destination needs the SAME product id — the opening
    // above created it in the destination, so transfer that one.
    $transfer = app(CreateStockTransferAction::class)($business, [
        'from_warehouse_id' => (int) $source->getKey(),
        'to_warehouse_id' => (int) $destination->getKey(),
        'in_transit' => false,
        'lines' => [['product_id' => $sourceProductId, 'quantity' => '10.000']],
    ], $owner);

    app(DispatchStockTransferAction::class)($transfer, $owner);

    // The destination had 10 @ 20 of a DIFFERENT product; the
    // transferred product lands fresh at 30 — so assert the
    // transfer-in cost on the fresh key instead.
    expect(costingAverage($business, $destination, $sourceProductId))->toBe('30.0000');

    // And the mixed-average case: transfer 10 @ 30 into the
    // destination's own 10 @ 20 key via a second transfer of
    // the destination product from the source — the source
    // must hold it first, so receive it there at 30.
    costingMovement($business, $source, $productId, StockMovement::TYPE_PURCHASE_RECEIPT, '10.000', '30.0000', $owner);

    $second = app(CreateStockTransferAction::class)($business, [
        'from_warehouse_id' => (int) $source->getKey(),
        'to_warehouse_id' => (int) $destination->getKey(),
        'in_transit' => false,
        'lines' => [['product_id' => $productId, 'quantity' => '10.000']],
    ], $owner);

    app(DispatchStockTransferAction::class)($second, $owner);

    // (10 × 20 + 10 × 30) / 20 = 25.
    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $destination->getKey(), $productId, null)->on_hand)->toBe('20.000')
        ->and(costingAverage($business, $destination, $productId))->toBe('25.0000');
});

it('posts the gain journal for an explicit cost adjustment', function (): void {
    [$business, $owner, $warehouse] = costingBusiness();
    $productId = costingProduct($business, $warehouse, $owner, '10.000', '25.0000');

    $adjustment = app(SetStockCostAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'new_average_cost' => '30.0000',
    ], $owner);

    expect($adjustment->value_delta)->toBe('50.0000')
        ->and($adjustment->journal_entry_id)->not->toBeNull()
        ->and(costingAverage($business, $warehouse, $productId))->toBe('30.0000');

    $journalLines = JournalEntryLine::query()->where('journal_entry_id', $adjustment->journal_entry_id)->get();

    expect($journalLines->firstWhere('account.code', '1310')->debit)->toBe('50.0000')
        ->and($journalLines->firstWhere('account.code', '5300')->credit)->toBe('50.0000');
});

it('posts the loss journal when the explicit adjustment lowers the cost', function (): void {
    [$business, $owner, $warehouse] = costingBusiness();
    $productId = costingProduct($business, $warehouse, $owner, '10.000', '30.0000');

    $adjustment = app(SetStockCostAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'new_average_cost' => '20.0000',
    ], $owner);

    expect($adjustment->value_delta)->toBe('-100.0000')
        ->and(costingAverage($business, $warehouse, $productId))->toBe('20.0000');

    $journalLines = JournalEntryLine::query()->where('journal_entry_id', $adjustment->journal_entry_id)->get();

    expect($journalLines->firstWhere('account.code', '5300')->debit)->toBe('100.0000')
        ->and($journalLines->firstWhere('account.code', '1310')->credit)->toBe('100.0000');
});

it('values the stock on hand at the moving average', function (): void {
    [$business, $owner, $warehouse] = costingBusiness();
    $second = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
    ]);

    // One opening for BOTH products (a business has a single
    // opening journal — a second opening with different lines
    // conflicts).
    $first = createProduct(['business_id' => $business->getKey()]);
    $secondProduct = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $first->getKey(), 'quantity' => '10.000', 'unit_cost' => '25.0000'],
        ['warehouse_id' => (int) $second->getKey(), 'product_id' => (int) $secondProduct->getKey(), 'quantity' => '5.000', 'unit_cost' => '40.0000'],
    ], $owner);

    $valuation = app(InventoryValuationService::class)->valuation($business);

    expect($valuation['total'])->toBe('450.0000')
        ->and(count($valuation['rows']))->toBe(2);
});

it('renders the cost-adjust page and refuses a user without stock.manage', function (): void {
    [$business, $owner, $warehouse] = costingBusiness();
    costingProduct($business, $warehouse, $owner, '10.000', '25.0000');

    get("/businesses/{$business->getKey()}/inventory/costs/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/CostAdjust'));

    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_WAREHOUSE, null, (int) $warehouse->getKey());

    actingAs($scoped);

    get("/businesses/{$business->getKey()}/inventory/costs/create")->assertForbidden();

    actingAs($owner);
});
