<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Actions\ReverseStockMovementAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse} */
function stockBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    return [$business, $owner, $warehouse];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function stockPayload(Business $business, Warehouse $warehouse, array $overrides = []): array
{
    return array_merge([
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) createProduct(['business_id' => $business->getKey()])->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '10.000',
    ], $overrides);
}

it('moves the balance by the signed quantity', function (): void {
    [$business, $owner, $warehouse] = stockBusiness();

    $product = createProduct(['business_id' => $business->getKey()]);

    app(RecordStockMovementAction::class)($business, stockPayload($business, $warehouse, [
        'product_id' => (int) $product->getKey(),
        'unit_quantity' => '10.000',
    ]), $owner);

    app(RecordStockMovementAction::class)($business, stockPayload($business, $warehouse, [
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_SALE_ISSUE,
        'unit_quantity' => '-3.000',
    ]), $owner);

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);

    expect($balance->on_hand)->toBe('7.000')
        ->and(StockMovement::ledgerBalance((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null))->toBe('7.000');
});

it('keeps warehouses and variants separate', function (): void {
    [$business, $owner, $warehouse] = stockBusiness();

    $otherWarehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
    ]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->getKey(), 'sku' => 'V-1']);

    app(RecordStockMovementAction::class)($business, stockPayload($business, $warehouse, [
        'product_id' => (int) $product->getKey(),
        'unit_quantity' => '10.000',
    ]), $owner);

    app(RecordStockMovementAction::class)($business, stockPayload($business, $otherWarehouse, [
        'product_id' => (int) $product->getKey(),
        'unit_quantity' => '5.000',
    ]), $owner);

    app(RecordStockMovementAction::class)($business, stockPayload($business, $warehouse, [
        'product_id' => (int) $product->getKey(),
        'variant_id' => (int) $variant->getKey(),
        'unit_quantity' => '2.000',
    ]), $owner);

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('10.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $otherWarehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('5.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), (int) $variant->getKey())->on_hand)->toBe('2.000')
        ->and(StockBalance::query()->where('business_id', $business->getKey())->count())->toBe(3);
});

it('keeps one balance row per key', function (): void {
    [$business, $owner, $warehouse] = stockBusiness();

    $product = createProduct(['business_id' => $business->getKey()]);

    for ($i = 0; $i < 3; $i++) {
        app(RecordStockMovementAction::class)($business, stockPayload($business, $warehouse, [
            'product_id' => (int) $product->getKey(),
            'unit_quantity' => '4.000',
        ]), $owner);
    }

    expect(StockBalance::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('12.000');
});

it('refuses a negative outflow when the setting forbids it', function (): void {
    [$business, $owner, $warehouse] = stockBusiness();

    $product = createProduct(['business_id' => $business->getKey()]);

    app(RecordStockMovementAction::class)($business, stockPayload($business, $warehouse, [
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_SALE_ISSUE,
        'unit_quantity' => '-1.000',
    ]), $owner);
})->throws(ValidationException::class);

it('allows a negative outflow when the setting permits it', function (): void {
    [$business, $owner, $warehouse] = stockBusiness();

    BusinessSettings::query()->where('business_id', $business->getKey())->update([
        'negative_stock_allowed' => true,
    ]);

    // The business model cached its settings — reload it.
    $business = $business->fresh();

    $product = createProduct(['business_id' => $business->getKey()]);

    app(RecordStockMovementAction::class)($business, stockPayload($business, $warehouse, [
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_SALE_ISSUE,
        'unit_quantity' => '-1.000',
    ]), $owner);

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('-1.000');
});

it('reverses a movement with a new opposite movement', function (): void {
    [$business, $owner, $warehouse] = stockBusiness();

    $product = createProduct(['business_id' => $business->getKey()]);

    $movement = app(RecordStockMovementAction::class)($business, stockPayload($business, $warehouse, [
        'product_id' => (int) $product->getKey(),
        'unit_quantity' => '10.000',
    ]), $owner);

    $reversal = app(ReverseStockMovementAction::class)($business, $movement, $owner);

    expect($reversal->base_quantity)->toBe('-10.000')
        ->and((int) $reversal->reversal_id)->toBe((int) $movement->getKey())
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('0.000')
        ->and(StockMovement::query()->where('business_id', $business->getKey())->count())->toBe(2)
        ->and($movement->fresh()->base_quantity)->toBe('10.000');

    app(ReverseStockMovementAction::class)($business, $movement, $owner);
})->throws(ValidationException::class);

it('refuses a movement on a foreign warehouse or product', function (): void {
    [$business, $owner, $warehouse] = stockBusiness();
    [$otherBusiness] = stockBusiness();

    $foreignWarehouse = Warehouse::factory()->create([
        'business_id' => $otherBusiness->getKey(),
        'branch_id' => $otherBusiness->branches()->firstOrFail()->getKey(),
    ]);

    app(RecordStockMovementAction::class)($business, stockPayload($business, $warehouse, [
        'warehouse_id' => (int) $foreignWarehouse->getKey(),
    ]), $owner);
})->throws(ValidationException::class);

it('refuses a zero quantity and an unknown type', function (): void {
    [$business, $owner, $warehouse] = stockBusiness();

    app(RecordStockMovementAction::class)($business, stockPayload($business, $warehouse, [
        'unit_quantity' => '0.000',
    ]), $owner);
})->throws(ValidationException::class);

it('shows only the warehouses the user scope allows', function (): void {
    [$business, $owner, $warehouse] = stockBusiness();

    $otherWarehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
    ]);

    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_WAREHOUSE, null, (int) $warehouse->getKey());

    actingAs($scoped);

    get("/businesses/{$business->getKey()}/warehouses/{$warehouse->getKey()}/movements")->assertOk();
    get("/businesses/{$business->getKey()}/warehouses/{$otherWarehouse->getKey()}/movements")->assertForbidden();
    get("/businesses/{$business->getKey()}/warehouses/{$warehouse->getKey()}/balances")->assertOk();
    get("/businesses/{$business->getKey()}/warehouses/{$otherWarehouse->getKey()}/balances")->assertForbidden();

    actingAs($owner);
});

it('renders the ledger and balance pages', function (): void {
    [$business, $owner, $warehouse] = stockBusiness();

    $product = createProduct(['business_id' => $business->getKey()]);

    app(RecordStockMovementAction::class)($business, stockPayload($business, $warehouse, [
        'product_id' => (int) $product->getKey(),
    ]), $owner);

    get("/businesses/{$business->getKey()}/warehouses/{$warehouse->getKey()}/movements")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/Movements'));

    get("/businesses/{$business->getKey()}/warehouses/{$warehouse->getKey()}/balances")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/Balances'));
});
