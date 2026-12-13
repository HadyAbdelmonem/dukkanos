<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\CreateStockTransferAction;
use App\Modules\Inventory\Actions\DispatchStockTransferAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\ItemCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse} */
function itemCardBusiness(): array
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
 * Opens 10 @ 25, issues 3, receives 2 @ 30.
 * Returns the product id.
 */
function itemCardProduct(Business $business, Warehouse $warehouse, User $owner): int
{
    $product = createProduct(['business_id' => $business->getKey()]);
    $productId = (int) $product->getKey();

    app(PostOpeningStockAction::class)($business, [[
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'quantity' => '10.000',
        'unit_cost' => '25.0000',
    ]], $owner);

    $move = function (string $type, string $quantity, string $cost) use ($business, $warehouse, $productId, $owner): StockMovement {
        return app(RecordStockMovementAction::class)($business, [
            'warehouse_id' => (int) $warehouse->getKey(),
            'product_id' => $productId,
            'movement_type' => $type,
            'source_type' => $type,
            'source_number' => 'TEST-1',
            'unit_quantity' => $quantity,
            'unit_cost' => $cost,
        ], $owner);
    };

    $move(StockMovement::TYPE_SALE_ISSUE, '-3.000', '0.0000');
    $move(StockMovement::TYPE_PURCHASE_RECEIPT, '2.000', '30.0000');

    return $productId;
}

/** @return array<string, mixed> */
function cardFor(Business $business, int $productId, ?int $warehouseId = null, ?string $from = null, ?string $to = null, ?string $movementType = null): array
{
    return app(ItemCardService::class)->card($business, $productId, $warehouseId, $from, $to, $movementType);
}

it('runs the balance and matches the ledger at every row', function (): void {
    [$business, $owner, $warehouse] = itemCardBusiness();
    $productId = itemCardProduct($business, $warehouse, $owner);

    $card = cardFor($business, $productId);

    expect($card['rows'])->toHaveCount(3)
        ->and($card['rows'][0]['running_balance'])->toBe('10.000')
        ->and($card['rows'][1]['running_balance'])->toBe('7.000')
        ->and($card['rows'][2]['running_balance'])->toBe('9.000')
        ->and($card['final_balance'])->toBe('9.000')
        ->and($card['rows'][0]['quantity_in'])->toBe('10.000')
        ->and($card['rows'][0]['quantity_out'])->toBeNull()
        ->and($card['rows'][1]['quantity_in'])->toBeNull()
        ->and($card['rows'][1]['quantity_out'])->toBe('3.000');
});

it('ends with the current valuation', function (): void {
    [$business, $owner, $warehouse] = itemCardBusiness();
    $productId = itemCardProduct($business, $warehouse, $owner);

    $card = cardFor($business, $productId);

    // (7 × 25 + 2 × 30) / 9 = 26.1111;
    // valuation 9 × 26.1111 = 234.9999.
    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null);

    expect($card['final_valuation'])->toBe('234.9999')
        ->and($card['rows'][2]['valuation'])->toBe('234.9999')
        ->and($balance->average_cost)->toBe('26.1111');
});

it('keeps the running balance from before a date filter', function (): void {
    [$business, $owner, $warehouse] = itemCardBusiness();
    $productId = itemCardProduct($business, $warehouse, $owner);

    // Every movement is today; a window
    // starting tomorrow shows no rows —
    // but the final balance still comes
    // from the full history.
    $card = cardFor($business, $productId, null, '2999-01-01', null, null);

    expect($card['rows'])->toBe([])
        ->and($card['final_balance'])->toBe('9.000');
});

it('filters by warehouse and by movement type', function (): void {
    [$business, $owner, $warehouse] = itemCardBusiness();
    $second = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
    ]);

    // One opening for the business (F6.3)
    // opens the product in BOTH warehouses.
    $product = createProduct(['business_id' => $business->getKey()]);
    $productId = (int) $product->getKey();

    app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => $productId, 'quantity' => '10.000', 'unit_cost' => '25.0000'],
        ['warehouse_id' => (int) $second->getKey(), 'product_id' => $productId, 'quantity' => '5.000', 'unit_cost' => '25.0000'],
    ], $owner);

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'movement_type' => StockMovement::TYPE_SALE_ISSUE,
        'source_type' => StockMovement::TYPE_SALE_ISSUE,
        'source_number' => 'TEST-1',
        'unit_quantity' => '-3.000',
        'unit_cost' => '0.0000',
    ], $owner);

    $byWarehouse = cardFor($business, $productId, (int) $second->getKey());
    $byType = cardFor($business, $productId, null, null, null, StockMovement::TYPE_SALE_ISSUE);

    expect($byWarehouse['rows'])->toHaveCount(1)
        ->and($byWarehouse['rows'][0]['running_balance'])->toBe('5.000')
        ->and($byType['rows'])->toHaveCount(1)
        ->and($byType['rows'][0]['movement_type'])->toBe(StockMovement::TYPE_SALE_ISSUE);
});

it('drills the opening row to the opening journal', function (): void {
    [$business, $owner, $warehouse] = itemCardBusiness();
    $productId = itemCardProduct($business, $warehouse, $owner);

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'opening_stock')
        ->firstOrFail();

    $card = cardFor($business, $productId);

    expect($card['rows'][0]['journal_entry_id'])->toBe((int) $journal->getKey())
        ->and($card['rows'][0]['source_url'])->toBe("/businesses/{$business->getKey()}/accounting/journals/{$journal->getKey()}")
        ->and($card['rows'][0]['source_number'])->toBe('OST-0001');
});

it('drills a transfer row to the transfer and has no journal', function (): void {
    [$business, $owner, $source] = itemCardBusiness();
    $destination = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $source->branch_id,
    ]);
    $productId = itemCardProduct($business, $source, $owner);

    $transfer = app(CreateStockTransferAction::class)($business, [
        'from_warehouse_id' => (int) $source->getKey(),
        'to_warehouse_id' => (int) $destination->getKey(),
        'in_transit' => false,
        'lines' => [['product_id' => $productId, 'quantity' => '4.000']],
    ], $owner);

    app(DispatchStockTransferAction::class)($transfer, $owner);

    $card = cardFor($business, $productId);

    $outRow = null;

    foreach ($card['rows'] as $row) {
        if ($row['movement_type'] === StockMovement::TYPE_TRANSFER_OUT) {
            $outRow = $row;

            break;
        }
    }

    expect($outRow)->not->toBeNull()
        ->and($outRow['source_url'])->toBe("/businesses/{$business->getKey()}/inventory/transfers/{$transfer->getKey()}")
        ->and($outRow['journal_entry_id'])->toBeNull()
        ->and($outRow['source_number'])->toBe($transfer->transfer_number);
});

it('renders the card page, exports the CSV, and refuses a user without stock.view', function (): void {
    [$business, $owner, $warehouse] = itemCardBusiness();
    $productId = itemCardProduct($business, $warehouse, $owner);

    get("/businesses/{$business->getKey()}/inventory/item-card/{$productId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/ItemCard'));

    $export = get("/businesses/{$business->getKey()}/inventory/item-card/{$productId}/export");

    $export->assertOk();
    $csv = $export->streamedContent();
    expect($csv)->toContain('OST-0001')
        ->and($csv)->toContain('9.000')
        // Displayed datetimes are dd/mm/yyyy + time, never ISO.
        ->and(preg_match('/\b\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\b/', $csv))->toBe(1)
        ->and(preg_match('/\b\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $csv))->toBe(0);

    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_CASHIER, null, null, null);

    actingAs($scoped);

    get("/businesses/{$business->getKey()}/inventory/item-card/{$productId}")->assertForbidden();
    get("/businesses/{$business->getKey()}/inventory/item-card/{$productId}/export")->assertForbidden();

    actingAs($owner);
});
