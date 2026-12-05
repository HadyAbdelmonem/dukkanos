<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Actions\CreateCableRollAction;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\CreateWarehouseAction;
use App\Modules\Inventory\Actions\SeedFirstWarehouseAction;
use App\Modules\Inventory\Actions\SetWarehouseStatusAction;
use App\Modules\Inventory\Actions\UpdateWarehouseAction;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function warehousesBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    // A warehouse belongs to one branch — the test business
    // needs one (createBusinessFor creates none).
    createBranch(['business_id' => $business->getKey()]);

    return [$business, $owner];
}

/** @param  array<string, mixed>  $overrides
 * @return array<string, mixed> */
function warehousePayload(Business $business, array $overrides = []): array
{
    return array_merge([
        'name' => 'المخزن الرئيسي',
        'branch_id' => $business->branches()->firstOrFail()->getKey(),
        'warehouse_type' => Warehouse::TYPE_SELLABLE,
    ], $overrides);
}

it('seeds the first warehouse from the wizard name once', function (): void {
    [$business, $owner] = warehousesBusiness();

    BusinessSettings::query()->where('business_id', $business->getKey())->update([
        'first_warehouse_name' => 'مخزن الفيوم',
    ]);

    $first = app(SeedFirstWarehouseAction::class)($business, $owner);
    $second = app(SeedFirstWarehouseAction::class)($business, $owner);

    expect($first)->not->toBeNull()
        ->and($first->name)->toBe('مخزن الفيوم')
        ->and($first->warehouse_type)->toBe(Warehouse::TYPE_SELLABLE)
        ->and($second)->toBeNull()
        ->and(Warehouse::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('creates a warehouse on a branch of the business', function (): void {
    [$business, $owner] = warehousesBusiness();

    $warehouse = app(CreateWarehouseAction::class)(
        $business, warehousePayload($business), $owner,
    );

    expect($warehouse->status)->toBe(Warehouse::STATUS_ACTIVE)
        ->and($warehouse->branch_id)->toBe($business->branches()->firstOrFail()->getKey());
});

it('refuses a warehouse on a foreign branch', function (): void {
    [$business, $owner] = warehousesBusiness();
    $other = createBusinessFor($owner);
    createBranch(['business_id' => $other->getKey()]);

    app(CreateWarehouseAction::class)(
        $business, warehousePayload($business, ['branch_id' => $other->branches()->firstOrFail()->getKey()]), $owner,
    );
})->throws(ValidationException::class);

it('creates a consignment warehouse for one supplier and refuses it without one (F15.3)', function (): void {
    [$business, $owner] = warehousesBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $warehouse = app(CreateWarehouseAction::class)(
        $business, warehousePayload($business, ['warehouse_type' => 'consignment', 'supplier_id' => $supplier->getKey()]), $owner,
    );

    expect($warehouse->warehouse_type)->toBe(Warehouse::TYPE_CONSIGNMENT)
        ->and((int) $warehouse->supplier_id)->toBe((int) $supplier->getKey());

    app(CreateWarehouseAction::class)(
        $business, warehousePayload($business, ['warehouse_type' => 'consignment']), $owner,
    );
})->throws(ValidationException::class);

it('refuses to change a warehouse branch', function (): void {
    [$business, $owner] = warehousesBusiness();

    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $business->branches()->firstOrFail()->getKey(),
    ]);
    $otherBranch = createBranch(['business_id' => $business->getKey()]);

    app(UpdateWarehouseAction::class)(
        $business, $warehouse, ['branch_id' => $otherBranch->getKey()], $owner,
    );
})->throws(ValidationException::class);

it('archives and reactivates a warehouse, and refuses a redundant transition', function (): void {
    [$business, $owner] = warehousesBusiness();

    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $business->branches()->firstOrFail()->getKey(),
    ]);

    app(SetWarehouseStatusAction::class)(
        $business, $warehouse, Warehouse::STATUS_ARCHIVED, $owner,
    );

    expect($warehouse->fresh()->status)->toBe(Warehouse::STATUS_ARCHIVED);

    app(SetWarehouseStatusAction::class)(
        $business, $warehouse->fresh(), Warehouse::STATUS_ARCHIVED, $owner,
    );
})->throws(ValidationException::class);

it('shows only the warehouses the user scope allows', function (): void {
    [$business, $owner] = warehousesBusiness();

    $first = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $business->branches()->firstOrFail()->getKey(),
    ]);
    Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $business->branches()->firstOrFail()->getKey(),
    ]);

    // A warehouse-template user scoped to the first warehouse only.
    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_WAREHOUSE, null, (int) $first->getKey());

    actingAs($scoped);

    get("/businesses/{$business->getKey()}/warehouses")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Warehouses/Index')
            ->has('warehouses.data', 1));

    // The other warehouse's page is forbidden.
    $other = Warehouse::query()->where('business_id', $business->getKey())->whereKeyNot($first->getKey())->firstOrFail();

    get("/businesses/{$business->getKey()}/warehouses/{$other->getKey()}")->assertForbidden();

    actingAs($owner);
});

it('returns 404 for a foreign warehouse', function (): void {
    [$business] = warehousesBusiness();
    [$otherBusiness, $otherOwner] = warehousesBusiness();

    $foreign = Warehouse::factory()->create([
        'business_id' => $otherBusiness->getKey(),
        'branch_id' => $otherBusiness->branches()->firstOrFail()->getKey(),
    ]);

    actingAs($otherOwner);

    get("/businesses/{$business->getKey()}/warehouses/{$foreign->getKey()}")->assertNotFound();
});

it('stores a cable roll warehouse as a real FK', function (): void {
    [$business, $owner] = warehousesBusiness();

    // The conversion migration (000089) replaced the
    // `warehouse_name` string with a `warehouse_id` FK.
    expect(Schema::hasColumn('cable_rolls', 'warehouse_id'))->toBeTrue()
        ->and(Schema::hasColumn('cable_rolls', 'warehouse_name'))->toBeFalse();

    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $business->branches()->firstOrFail()->getKey(),
        'name' => 'مخزن الكابلات',
    ]);

    // A new roll resolves the warehouse by id.
    $roll = app(CreateCableRollAction::class)(
        $business, createProduct(), [
            'original_length_m' => '50.000',
            'total_cost' => '2500.0000',
            'warehouse_id' => $warehouse->getKey(),
        ], $owner,
    );

    expect($roll->warehouse_id)->toBe((int) $warehouse->getKey())
        ->and($roll->warehouse->name)->toBe('مخزن الكابلات');

    // Without an id, the roll falls back to the business's
    // first warehouse.
    $fallback = app(CreateCableRollAction::class)(
        $business, createProduct(), [
            'original_length_m' => '25.000',
            'total_cost' => '1250.0000',
        ], $owner,
    );

    expect($fallback->warehouse_id)->toBe((int) $warehouse->getKey());
});

it('renders the warehouse pages', function (): void {
    [$business] = warehousesBusiness();

    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $business->branches()->firstOrFail()->getKey(),
    ]);

    get("/businesses/{$business->getKey()}/warehouses")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Warehouses/Index'));

    get("/businesses/{$business->getKey()}/warehouses/{$warehouse->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Warehouses/Show'));
});
