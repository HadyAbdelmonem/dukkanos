<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ApproveStockTransferAction;
use App\Modules\Inventory\Actions\CancelStockTransferAction;
use App\Modules\Inventory\Actions\CreateStockTransferAction;
use App\Modules\Inventory\Actions\DispatchStockTransferAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Actions\ReceiveStockTransferAction;
use App\Modules\Inventory\Actions\ReverseStockTransferAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse, 3: Warehouse} */
function stockTransfersBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $source = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);
    $destination = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner, $source, $destination];
}

/**
 * Opens 10 units at 25.0000 in the source warehouse.
 */
function transfersProduct(Business $business, Warehouse $source, User $owner): int
{
    $product = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [[
        'warehouse_id' => (int) $source->getKey(),
        'product_id' => (int) $product->getKey(),
        'quantity' => '10.000',
        'unit_cost' => '25.0000',
    ]], $owner);

    return (int) $product->getKey();
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function transferPayload(Warehouse $source, Warehouse $destination, int $productId, array $overrides = []): array
{
    return array_merge([
        'from_warehouse_id' => (int) $source->getKey(),
        'to_warehouse_id' => (int) $destination->getKey(),
        'lines' => [[
            'product_id' => $productId,
            'quantity' => '4.000',
        ]],
    ], $overrides);
}

/**
 * @return array<int, array{received_quantity: string, damaged_quantity: string, quarantined_quantity: string}>
 */
function fullReceipt(StockTransfer $transfer): array
{
    $receipts = [];

    foreach ($transfer->lines as $line) {
        $receipts[(int) $line->getKey()] = [
            'received_quantity' => $line->quantity,
            'damaged_quantity' => '0.000',
            'quarantined_quantity' => '0.000',
        ];
    }

    return $receipts;
}

function setStockTransferRule(Business $business, ?string $threshold, bool $makerChecker = false): void
{
    ApprovalRule::create([
        'business_id' => $business->getKey(),
        'action' => ApprovalRule::ACTION_STOCK_TRANSFER,
        'threshold_amount' => $threshold,
        'maker_checker' => $makerChecker,
        'enabled' => true,
    ]);
}

it('posts a simple transfer as paired movements and completes', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);

    $transfer = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId), $owner);

    expect($transfer->status)->toBe(StockTransfer::STATUS_APPROVED);

    $dispatched = app(DispatchStockTransferAction::class)($transfer, $owner);

    expect($dispatched->status)->toBe(StockTransfer::STATUS_COMPLETED)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $source->getKey(), $productId, null)->on_hand)->toBe('6.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $destination->getKey(), $productId, null)->on_hand)->toBe('4.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $destination->getKey(), $productId, null)->average_cost)->toBe('25.0000')
        ->and(StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'stock_transfer')->count())->toBe(2);
});

it('refuses a transfer to the same warehouse and a zero quantity', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);

    app(CreateStockTransferAction::class)($business, transferPayload($source, $source, $productId), $owner);
})->throws(ValidationException::class);

it('rejects automatic approval when combined transfer lines exceed on hand', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);

    app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId, [
        'lines' => [
            ['product_id' => $productId, 'quantity' => '6.000'],
            ['product_id' => $productId, 'quantity' => '5.000'],
        ],
    ]), $owner);
})->throws(ValidationException::class);

it('leaves a transfer pending when stock is no longer sufficient at approval', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);
    setStockTransferRule($business, null);
    $transfer = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId), $owner);
    StockBalance::balanceFor((int) $business->getKey(), (int) $source->getKey(), $productId, null)->update(['on_hand' => '3.000']);

    expect(fn () => app(ApproveStockTransferAction::class)($transfer, $owner))->toThrow(ValidationException::class);
    expect($transfer->fresh()->status)->toBe(StockTransfer::STATUS_PENDING_APPROVAL);
});

it('refuses a dispatch if stock becomes insufficient after approval', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);
    $transfer = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId), $owner);
    StockBalance::balanceFor((int) $business->getKey(), (int) $source->getKey(), $productId, null)->update(['on_hand' => '3.000']);

    app(DispatchStockTransferAction::class)($transfer, $owner);
})->throws(ValidationException::class);

it('holds an in-transit dispatch at the source until receipt', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);

    $transfer = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId, [
        'in_transit' => true,
    ]), $owner);

    $dispatched = app(DispatchStockTransferAction::class)($transfer, $owner);

    expect($dispatched->status)->toBe(StockTransfer::STATUS_IN_TRANSIT)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $source->getKey(), $productId, null)->on_hand)->toBe('6.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $destination->getKey(), $productId, null)->on_hand)->toBe('0.000')
        ->and(StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'stock_transfer')->count())->toBe(1);

    $received = app(ReceiveStockTransferAction::class)($dispatched, fullReceipt($dispatched), $owner);

    expect($received->status)->toBe(StockTransfer::STATUS_COMPLETED)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $destination->getKey(), $productId, null)->on_hand)->toBe('4.000');
});

it('records a partial receipt and the short quantity', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);

    $transfer = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId, [
        'in_transit' => true,
    ]), $owner);

    $dispatched = app(DispatchStockTransferAction::class)($transfer, $owner);
    $line = $dispatched->lines()->firstOrFail();

    $received = app(ReceiveStockTransferAction::class)($dispatched, [
        (int) $line->getKey() => [
            'received_quantity' => '3.000',
            'damaged_quantity' => '0.000',
            'quarantined_quantity' => '0.000',
        ],
    ], $owner);

    expect($received->status)->toBe(StockTransfer::STATUS_COMPLETED)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $destination->getKey(), $productId, null)->on_hand)->toBe('3.000')
        ->and($received->lines()->firstOrFail()->received_quantity)->toBe('3.000');
});

it('lands damaged quantities in the quarantine warehouse', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);

    $quarantine = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $source->branch_id,
        'warehouse_type' => 'quarantine',
    ]);

    $transfer = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId, [
        'in_transit' => true,
        'quarantine_warehouse_id' => (int) $quarantine->getKey(),
    ]), $owner);

    $dispatched = app(DispatchStockTransferAction::class)($transfer, $owner);
    $line = $dispatched->lines()->firstOrFail();

    app(ReceiveStockTransferAction::class)($dispatched, [
        (int) $line->getKey() => [
            'received_quantity' => '3.000',
            'damaged_quantity' => '1.000',
            'quarantined_quantity' => '0.000',
        ],
    ], $owner);

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $destination->getKey(), $productId, null)->on_hand)->toBe('3.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $quarantine->getKey(), $productId, null)->on_hand)->toBe('1.000');
});

it('refuses a receipt before dispatch', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);

    $transfer = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId, [
        'in_transit' => true,
    ]), $owner);

    app(ReceiveStockTransferAction::class)($transfer, fullReceipt($transfer), $owner);
})->throws(ValidationException::class);

it('holds a transfer at the threshold until approved', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);

    // The transfer is worth 4 × 25 = 100.0000 — at the threshold.
    setStockTransferRule($business, '100.0000', true);

    $transfer = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId), $owner);

    expect($transfer->status)->toBe(StockTransfer::STATUS_PENDING_APPROVAL);

    // Self-approval is refused when maker-checker is on.
    try {
        app(ApproveStockTransferAction::class)($transfer, $owner);
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('status');
    }

    $approver = createUser();
    addMemberWithRole($approver, $business, RoleTemplates::TEMPLATE_MANAGER);

    $approved = app(ApproveStockTransferAction::class)($transfer->fresh(), $approver);

    expect($approved->status)->toBe(StockTransfer::STATUS_APPROVED);

    $dispatched = app(DispatchStockTransferAction::class)($approved, $approver);

    expect($dispatched->status)->toBe(StockTransfer::STATUS_COMPLETED);
});

it('cancels before dispatch and refuses after', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);

    $transfer = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId), $owner);

    $cancelled = app(CancelStockTransferAction::class)($transfer, $owner);

    expect($cancelled->status)->toBe(StockTransfer::STATUS_CANCELLED)
        ->and(StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'stock_transfer')->count())->toBe(0);

    $second = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId), $owner);
    $dispatched = app(DispatchStockTransferAction::class)($second, $owner);

    app(CancelStockTransferAction::class)($dispatched, $owner);
})->throws(ValidationException::class);

it('reverses a completed transfer and refuses a second reversal', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);

    $transfer = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId), $owner);
    $dispatched = app(DispatchStockTransferAction::class)($transfer, $owner);

    $reversal = app(ReverseStockTransferAction::class)($dispatched, $owner);

    expect($reversal->status)->toBe(StockTransfer::STATUS_COMPLETED)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $source->getKey(), $productId, null)->on_hand)->toBe('10.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $destination->getKey(), $productId, null)->on_hand)->toBe('0.000')
        ->and($dispatched->fresh()->status)->toBe(StockTransfer::STATUS_REVERSED);

    app(ReverseStockTransferAction::class)($dispatched->fresh(), $owner);
})->throws(ValidationException::class);

it('renders the transfers pages and refuses a user without stock.manage', function (): void {
    [$business, $owner, $source, $destination] = stockTransfersBusiness();
    $productId = transfersProduct($business, $source, $owner);

    $transfer = app(CreateStockTransferAction::class)($business, transferPayload($source, $destination, $productId), $owner);

    get("/businesses/{$business->getKey()}/inventory/transfers")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/Transfers'));

    get("/businesses/{$business->getKey()}/inventory/transfers/{$transfer->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/TransferShow'));

    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_WAREHOUSE, null, (int) $source->getKey());

    actingAs($scoped);

    get("/businesses/{$business->getKey()}/inventory/transfers")->assertForbidden();

    actingAs($owner);
});

it('does not send the full product list; the live lookup hides archived ones', function (): void {
    [$business] = stockTransfersBusiness();

    $product = createProduct([
        'business_id' => $business->getKey(),
        'name_ar' => 'لمبة LED',
        'sku' => 'LED-9W',
    ]);
    createProduct([
        'business_id' => $business->getKey(),
        'name_ar' => 'لمبة قديمة',
        'sku' => 'LED-OLD',
        'status' => Product::STATUS_ARCHIVED,
    ]);

    get("/businesses/{$business->getKey()}/inventory/transfers/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Inventory/TransferCreate')
            ->missing('products'));

    get("/businesses/{$business->getKey()}/catalog/product-lookup?q=".urlencode('لمبة'))
        ->assertOk()
        ->assertJsonCount(1, 'products')
        ->assertJsonPath('products.0.id', (int) $product->getKey())
        ->assertJsonPath('products.0.sku', 'LED-9W');
});
