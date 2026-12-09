<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ApproveStockAdjustmentAction;
use App\Modules\Inventory\Actions\CreateStockAdjustmentAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\StockAdjustmentReason;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse} */
function adjustmentsBusiness(): array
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
 * Opens 10 units at 25.0000, so the balance
 * row's average cost is 25.0000.
 */
function adjustmentsProduct(Business $business, Warehouse $warehouse, User $owner): int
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

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function adjustmentPayload(Warehouse $warehouse, int $productId, array $overrides = []): array
{
    return array_merge([
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'quantity' => '2.000',
        'reason' => StockAdjustmentReason::FOUND,
    ], $overrides);
}

function setAdjustmentRule(Business $business, ?string $threshold, bool $makerChecker = false): void
{
    ApprovalRule::create([
        'business_id' => $business->getKey(),
        'action' => ApprovalRule::ACTION_ADJUSTMENT,
        'threshold_amount' => $threshold,
        'maker_checker' => $makerChecker,
        'enabled' => true,
    ]);
}

it('posts a gain with a journal Dr inventory / Cr adjustment', function (): void {
    [$business, $owner, $warehouse] = adjustmentsBusiness();
    $productId = adjustmentsProduct($business, $warehouse, $owner);

    $adjustment = app(CreateStockAdjustmentAction::class)($business, adjustmentPayload($warehouse, $productId, [
        'quantity' => '2.000',
        'reason' => StockAdjustmentReason::FOUND,
    ]), $owner);

    expect($adjustment->status)->toBe(StockAdjustment::STATUS_POSTED)
        ->and($adjustment->value)->toBe('50.0000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->on_hand)->toBe('12.000');

    $lines = JournalEntryLine::query()->where('journal_entry_id', $adjustment->journal_entry_id)->get();

    expect($lines->count())->toBe(2)
        ->and($lines->firstWhere('account.code', '1310')->debit)->toBe('50.0000')
        ->and($lines->firstWhere('account.code', '5300')->credit)->toBe('50.0000');

    $movement = StockMovement::query()->findOrFail($adjustment->stock_movement_id);

    expect($movement->movement_type)->toBe(StockMovement::TYPE_ADJUSTMENT_IN)
        ->and($movement->source_number)->toStartWith('ADJ-');
});

it('posts a loss to business loss by default', function (): void {
    [$business, $owner, $warehouse] = adjustmentsBusiness();
    $productId = adjustmentsProduct($business, $warehouse, $owner);

    $adjustment = app(CreateStockAdjustmentAction::class)($business, adjustmentPayload($warehouse, $productId, [
        'quantity' => '-3.000',
        'reason' => StockAdjustmentReason::DAMAGE,
    ]), $owner);

    expect($adjustment->value)->toBe('-75.0000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->on_hand)->toBe('7.000');

    $lines = JournalEntryLine::query()->where('journal_entry_id', $adjustment->journal_entry_id)->get();

    expect($lines->firstWhere('account.code', '5300')->debit)->toBe('75.0000')
        ->and($lines->firstWhere('account.code', '1310')->credit)->toBe('75.0000');

    $movement = StockMovement::query()->findOrFail($adjustment->stock_movement_id);

    expect($movement->movement_type)->toBe(StockMovement::TYPE_ADJUSTMENT_OUT);
});

it('posts a loss to employee receivables when the policy says so', function (): void {
    [$business, $owner, $warehouse] = adjustmentsBusiness();
    $productId = adjustmentsProduct($business, $warehouse, $owner);

    BusinessSettings::query()->where('business_id', $business->getKey())->update([
        'shortage_policy' => BusinessSettings::SHORTAGE_EMPLOYEE_RECEIVABLE,
    ]);

    $adjustment = app(CreateStockAdjustmentAction::class)($business, adjustmentPayload($warehouse, $productId, [
        'quantity' => '-3.000',
        'reason' => StockAdjustmentReason::THEFT,
    ]), $owner);

    $lines = JournalEntryLine::query()->where('journal_entry_id', $adjustment->journal_entry_id)->get();

    expect($lines->firstWhere('account.code', '1422')->debit)->toBe('75.0000')
        ->and($lines->firstWhere('account.code', '1310')->credit)->toBe('75.0000');
});

it('refuses a zero quantity', function (): void {
    [$business, $owner, $warehouse] = adjustmentsBusiness();
    $productId = adjustmentsProduct($business, $warehouse, $owner);

    app(CreateStockAdjustmentAction::class)($business, adjustmentPayload($warehouse, $productId, [
        'quantity' => '0.000',
    ]), $owner);
})->throws(ValidationException::class);

it('refuses an unknown reason', function (): void {
    [$business, $owner, $warehouse] = adjustmentsBusiness();
    $productId = adjustmentsProduct($business, $warehouse, $owner);

    app(CreateStockAdjustmentAction::class)($business, adjustmentPayload($warehouse, $productId, [
        'reason' => 'bogus',
    ]), $owner);
})->throws(ValidationException::class);

it('refuses a loss that would take the balance negative', function (): void {
    [$business, $owner, $warehouse] = adjustmentsBusiness();
    $productId = adjustmentsProduct($business, $warehouse, $owner);

    app(CreateStockAdjustmentAction::class)($business, adjustmentPayload($warehouse, $productId, [
        'quantity' => '-11.000',
        'reason' => StockAdjustmentReason::DAMAGE,
    ]), $owner);
})->throws(ValidationException::class);

it('holds an adjustment at the threshold until approved', function (): void {
    [$business, $owner, $warehouse] = adjustmentsBusiness();
    $productId = adjustmentsProduct($business, $warehouse, $owner);

    // The gain is worth 50.0000 — at the threshold.
    setAdjustmentRule($business, '50.0000', true);

    $adjustment = app(CreateStockAdjustmentAction::class)($business, adjustmentPayload($warehouse, $productId, [
        'quantity' => '2.000',
    ]), $owner);

    expect($adjustment->status)->toBe(StockAdjustment::STATUS_PENDING_APPROVAL)
        ->and($adjustment->stock_movement_id)->toBeNull()
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->on_hand)->toBe('10.000');

    // Self-approval is refused when maker-checker is on.
    try {
        app(ApproveStockAdjustmentAction::class)($adjustment, $owner);
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('status');
    }

    $approver = createUser();
    addMemberWithRole($approver, $business, RoleTemplates::TEMPLATE_MANAGER);

    $approved = app(ApproveStockAdjustmentAction::class)($adjustment->fresh(), $approver);

    expect($approved->status)->toBe(StockAdjustment::STATUS_POSTED)
        ->and($approved->stock_movement_id)->not->toBeNull()
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), $productId, null)->on_hand)->toBe('12.000');
});

it('posts immediately below the threshold', function (): void {
    [$business, $owner, $warehouse] = adjustmentsBusiness();
    $productId = adjustmentsProduct($business, $warehouse, $owner);

    setAdjustmentRule($business, '100.0000');

    $adjustment = app(CreateStockAdjustmentAction::class)($business, adjustmentPayload($warehouse, $productId, [
        'quantity' => '2.000',
    ]), $owner);

    expect($adjustment->status)->toBe(StockAdjustment::STATUS_POSTED)
        ->and($adjustment->stock_movement_id)->not->toBeNull();
});

it('renders the adjustments pages and refuses a user without stock.manage', function (): void {
    [$business, $owner, $warehouse] = adjustmentsBusiness();
    $productId = adjustmentsProduct($business, $warehouse, $owner);

    get("/businesses/{$business->getKey()}/inventory/adjustments")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/Adjustments'));

    get("/businesses/{$business->getKey()}/inventory/adjustments/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/AdjustmentCreate'));

    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_WAREHOUSE, null, (int) $warehouse->getKey());

    actingAs($scoped);

    get("/businesses/{$business->getKey()}/inventory/adjustments")->assertForbidden();

    actingAs($owner);
});

it('does not send the full product list; the live lookup hides archived ones', function (): void {
    [$business] = adjustmentsBusiness();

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

    get("/businesses/{$business->getKey()}/inventory/adjustments/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Inventory/AdjustmentCreate')
            ->missing('products'));

    get("/businesses/{$business->getKey()}/catalog/product-lookup?q=".urlencode('لمبة'))
        ->assertOk()
        ->assertJsonCount(1, 'products')
        ->assertJsonPath('products.0.id', (int) $product->getKey())
        ->assertJsonPath('products.0.sku', 'LED-9W');
});
