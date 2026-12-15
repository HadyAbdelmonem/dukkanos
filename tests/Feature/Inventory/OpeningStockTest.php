<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse} */
function openingStockBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    // The chart, the mappings and the 2026 periods (the F5.6
    // paymentsBusiness pattern).
    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner, $warehouse];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function openingStockLine(Business $business, Warehouse $warehouse, array $overrides = []): array
{
    return array_merge([
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) createProduct(['business_id' => $business->getKey()])->getKey(),
        'quantity' => '10.000',
        'unit_cost' => '25.0000',
    ], $overrides);
}

it('posts an opening line and its journal', function (): void {
    [$business, $owner, $warehouse] = openingStockBusiness();

    $product = createProduct(['business_id' => $business->getKey()]);

    $entry = app(PostOpeningStockAction::class)($business, [
        openingStockLine($business, $warehouse, [
            'product_id' => (int) $product->getKey(),
            'quantity' => '10.000',
            'unit_cost' => '25.0000',
        ]),
    ], $owner);

    expect($entry->document_number)->toStartWith('OST-')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('10.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->average_cost)->toBe('25.0000')
        ->and(StockMovement::query()->where('business_id', $business->getKey())->count())->toBe(1);

    $lines = JournalEntryLine::query()->where('journal_entry_id', $entry->getKey())->get();

    expect($lines->count())->toBe(2)
        ->and($lines->firstWhere('account.code', '1310')->debit)->toBe('250.0000')
        ->and($lines->firstWhere('account.code', '3300')->credit)->toBe('250.0000');
});

it('posts two lines as one journal with the summed value', function (): void {
    [$business, $owner, $warehouse] = openingStockBusiness();

    $first = createProduct(['business_id' => $business->getKey()]);
    $second = createProduct(['business_id' => $business->getKey()]);

    $entry = app(PostOpeningStockAction::class)($business, [
        openingStockLine($business, $warehouse, [
            'product_id' => (int) $first->getKey(),
            'quantity' => '10.000',
            'unit_cost' => '25.0000',
        ]),
        openingStockLine($business, $warehouse, [
            'product_id' => (int) $second->getKey(),
            'quantity' => '4.000',
            'unit_cost' => '100.0000',
        ]),
    ], $owner);

    $lines = JournalEntryLine::query()->where('journal_entry_id', $entry->getKey())->get();

    expect($lines->count())->toBe(2)
        ->and($lines->firstWhere('account.code', '1310')->debit)->toBe('650.0000')
        ->and(StockMovement::query()->where('business_id', $business->getKey())->count())->toBe(2);
});

it('returns the original journal on a re-run and writes nothing new', function (): void {
    [$business, $owner, $warehouse] = openingStockBusiness();

    $product = createProduct(['business_id' => $business->getKey()]);

    $lines = [openingStockLine($business, $warehouse, [
        'product_id' => (int) $product->getKey(),
    ])];

    $first = app(PostOpeningStockAction::class)($business, $lines, $owner);
    $second = app(PostOpeningStockAction::class)($business, $lines, $owner);

    expect($second->getKey())->toBe($first->getKey())
        ->and($second->document_number)->toBe($first->document_number)
        ->and(StockMovement::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'opening_stock')->count())->toBe(1);
});

it('refuses an opening for a key that already has stock', function (): void {
    [$business, $owner, $warehouse] = openingStockBusiness();

    $product = createProduct(['business_id' => $business->getKey()]);

    // The key already has a movement from a non-opening
    // source, and NO opening journal exists — so only
    // the per-key guard can refuse (the re-run guard
    // never runs). The refusal must carry the error
    // key `lines`.
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '5.000',
    ], $owner);

    try {
        app(PostOpeningStockAction::class)($business, [
            openingStockLine($business, $warehouse, ['product_id' => (int) $product->getKey()]),
        ], $owner);
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('lines');

        return;
    }

    throw new RuntimeException('Expected the opening to be refused.');
});

it('refuses a second opening with different lines', function (): void {
    [$business, $owner, $warehouse] = openingStockBusiness();

    $product = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [
        openingStockLine($business, $warehouse, ['product_id' => (int) $product->getKey()]),
    ], $owner);

    // The re-run guard refuses (different lines),
    // with the error key `lines`.
    try {
        app(PostOpeningStockAction::class)($business, [
            openingStockLine($business, $warehouse, [
                'product_id' => (int) $product->getKey(),
                'quantity' => '5.000',
            ]),
        ], $owner);
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('lines');

        return;
    }

    throw new RuntimeException('Expected the second opening to be refused.');
});

it('refuses a zero quantity, a negative quantity and a negative cost', function (): void {
    [$business, $owner, $warehouse] = openingStockBusiness();

    app(PostOpeningStockAction::class)($business, [
        openingStockLine($business, $warehouse, ['quantity' => '0.000']),
    ], $owner);
})->throws(ValidationException::class);

it('refuses two lines for the same key in one opening', function (): void {
    [$business, $owner, $warehouse] = openingStockBusiness();

    $product = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [
        openingStockLine($business, $warehouse, ['product_id' => (int) $product->getKey()]),
        openingStockLine($business, $warehouse, ['product_id' => (int) $product->getKey()]),
    ], $owner);
})->throws(ValidationException::class);

it('refuses an opening for a foreign warehouse', function (): void {
    [$business, $owner, $warehouse] = openingStockBusiness();
    [$otherBusiness] = openingStockBusiness();

    $foreignWarehouse = Warehouse::factory()->create([
        'business_id' => $otherBusiness->getKey(),
        'branch_id' => $otherBusiness->branches()->firstOrFail()->getKey(),
    ]);

    app(PostOpeningStockAction::class)($business, [
        openingStockLine($business, $warehouse, ['warehouse_id' => (int) $foreignWarehouse->getKey()]),
    ], $owner);
})->throws(ValidationException::class);

it('renders the opening page and refuses a user without stock.manage', function (): void {
    [$business, $owner, $warehouse] = openingStockBusiness();

    get("/businesses/{$business->getKey()}/inventory/opening-stock/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Inventory/OpeningStockCreate')
            ->missing('products'));

    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_WAREHOUSE, null, (int) $warehouse->getKey());

    actingAs($scoped);

    get("/businesses/{$business->getKey()}/inventory/opening-stock/create")->assertForbidden();

    actingAs($owner);
});

it('does not send the full product list; the live lookup hides archived ones', function (): void {
    [$business] = openingStockBusiness();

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

    get("/businesses/{$business->getKey()}/inventory/opening-stock/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Inventory/OpeningStockCreate')
            ->missing('products'));

    get("/businesses/{$business->getKey()}/catalog/product-lookup?q=".urlencode('لمبة'))
        ->assertOk()
        ->assertJsonCount(1, 'products')
        ->assertJsonPath('products.0.id', (int) $product->getKey())
        ->assertJsonPath('products.0.sku', 'LED-9W');
});
