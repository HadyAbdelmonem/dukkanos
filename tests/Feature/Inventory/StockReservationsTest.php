<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\CancelStockReservationAction;
use App\Modules\Inventory\Actions\ConsumeStockReservationAction;
use App\Modules\Inventory\Actions\CreateStockReservationAction;
use App\Modules\Inventory\Actions\ExpireStockReservationsAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Actions\ReleaseStockReservationAction;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockAvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse} */
function reservationsBusiness(): array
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
function reservationsProduct(Business $business, Warehouse $warehouse, User $owner): int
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

/** @return array{reserved: string, available: string} */
function reservationFigures(Business $business, Warehouse $warehouse, int $productId): array
{
    $service = app(StockAvailabilityService::class);

    return [
        'reserved' => $service->reservedFor($business, (int) $warehouse->getKey(), $productId, null),
        'available' => $service->availableFor($business, (int) $warehouse->getKey(), $productId, null),
    ];
}

/** @param array<string, mixed> $overrides */
function makeReservation(Business $business, Warehouse $warehouse, int $productId, string $quantity, User $owner, array $overrides = []): StockReservation
{
    return app(CreateStockReservationAction::class)($business, array_merge([
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => $productId,
        'quantity' => $quantity,
    ], $overrides), $owner);
}

it('raises reserved and lowers available by the same amount', function (): void {
    [$business, $owner, $warehouse] = reservationsBusiness();
    $productId = reservationsProduct($business, $warehouse, $owner);

    $reservation = makeReservation($business, $warehouse, $productId, '4.000', $owner);

    expect($reservation->status)->toBe(StockReservation::STATUS_ACTIVE)
        ->and($reservation->reservation_number)->toStartWith('RSV-')
        ->and(reservationFigures($business, $warehouse, $productId))->toBe([
            'reserved' => '4.000',
            'available' => '6.000',
        ]);
});

it('refuses a reservation beyond the available quantity', function (): void {
    [$business, $owner, $warehouse] = reservationsBusiness();
    $productId = reservationsProduct($business, $warehouse, $owner);

    makeReservation($business, $warehouse, $productId, '6.000', $owner);

    makeReservation($business, $warehouse, $productId, '5.000', $owner);
})->throws(ValidationException::class);

it('frees only the released part on a partial release', function (): void {
    [$business, $owner, $warehouse] = reservationsBusiness();
    $productId = reservationsProduct($business, $warehouse, $owner);

    $reservation = makeReservation($business, $warehouse, $productId, '4.000', $owner);

    $released = app(ReleaseStockReservationAction::class)($reservation, ['quantity' => '1.500'], $owner);

    expect($released->status)->toBe(StockReservation::STATUS_ACTIVE)
        ->and($released->released_quantity)->toBe('1.500')
        ->and(reservationFigures($business, $warehouse, $productId))->toBe([
            'reserved' => '2.500',
            'available' => '7.500',
        ]);
});

it('marks a fully released reservation released and frees everything', function (): void {
    [$business, $owner, $warehouse] = reservationsBusiness();
    $productId = reservationsProduct($business, $warehouse, $owner);

    $reservation = makeReservation($business, $warehouse, $productId, '4.000', $owner);

    $released = app(ReleaseStockReservationAction::class)($reservation, [], $owner);

    expect($released->status)->toBe(StockReservation::STATUS_RELEASED)
        ->and(reservationFigures($business, $warehouse, $productId))->toBe([
            'reserved' => '0.000',
            'available' => '10.000',
        ]);

    // Releasing again frees nothing twice.
    $again = app(ReleaseStockReservationAction::class)($released->fresh(), [], $owner);

    expect($again->status)->toBe(StockReservation::STATUS_RELEASED)
        ->and(reservationFigures($business, $warehouse, $productId)['reserved'])->toBe('0.000');
});

it('consumes the hold and marks it consumed when complete', function (): void {
    [$business, $owner, $warehouse] = reservationsBusiness();
    $productId = reservationsProduct($business, $warehouse, $owner);

    $reservation = makeReservation($business, $warehouse, $productId, '4.000', $owner);

    $consumed = app(ConsumeStockReservationAction::class)($reservation, ['quantity' => '3.000'], $owner);

    expect($consumed->status)->toBe(StockReservation::STATUS_ACTIVE)
        ->and(reservationFigures($business, $warehouse, $productId)['reserved'])->toBe('1.000');

    $done = app(ConsumeStockReservationAction::class)($consumed, ['quantity' => '1.000'], $owner);

    expect($done->status)->toBe(StockReservation::STATUS_CONSUMED)
        ->and(reservationFigures($business, $warehouse, $productId)['reserved'])->toBe('0.000');
});

it('refuses to consume more than the remainder', function (): void {
    [$business, $owner, $warehouse] = reservationsBusiness();
    $productId = reservationsProduct($business, $warehouse, $owner);

    $reservation = makeReservation($business, $warehouse, $productId, '4.000', $owner);

    app(ConsumeStockReservationAction::class)($reservation, ['quantity' => '5.000'], $owner);
})->throws(ValidationException::class);

it('expires a due reservation once and frees the remainder', function (): void {
    [$business, $owner, $warehouse] = reservationsBusiness();
    $productId = reservationsProduct($business, $warehouse, $owner);

    $reservation = makeReservation($business, $warehouse, $productId, '4.000', $owner, [
        'expires_at' => now()->subHour()->toDateTimeString(),
    ]);

    $expired = app(ExpireStockReservationsAction::class)($business, $owner);

    expect($expired)->toBe(1)
        ->and($reservation->fresh()->status)->toBe(StockReservation::STATUS_EXPIRED)
        ->and(reservationFigures($business, $warehouse, $productId)['reserved'])->toBe('0.000');

    // A second sweep frees nothing twice.
    expect(app(ExpireStockReservationsAction::class)($business, $owner))->toBe(0)
        ->and(reservationFigures($business, $warehouse, $productId)['reserved'])->toBe('0.000');

    // Releasing the expired reservation is a no-op.
    $again = app(ReleaseStockReservationAction::class)($reservation->fresh(), [], $owner);

    expect($again->status)->toBe(StockReservation::STATUS_EXPIRED)
        ->and(reservationFigures($business, $warehouse, $productId)['reserved'])->toBe('0.000');
});

it('cancels a reservation once and frees the remainder', function (): void {
    [$business, $owner, $warehouse] = reservationsBusiness();
    $productId = reservationsProduct($business, $warehouse, $owner);

    $reservation = makeReservation($business, $warehouse, $productId, '4.000', $owner);

    $cancelled = app(CancelStockReservationAction::class)($reservation, $owner);

    expect($cancelled->status)->toBe(StockReservation::STATUS_CANCELLED)
        ->and(reservationFigures($business, $warehouse, $productId)['reserved'])->toBe('0.000');

    $again = app(CancelStockReservationAction::class)($cancelled->fresh(), $owner);

    expect($again->status)->toBe(StockReservation::STATUS_CANCELLED)
        ->and(reservationFigures($business, $warehouse, $productId)['reserved'])->toBe('0.000');
});

it('does not let an expired-but-unswept reservation block a new one', function (): void {
    [$business, $owner, $warehouse] = reservationsBusiness();
    $productId = reservationsProduct($business, $warehouse, $owner);

    $old = makeReservation($business, $warehouse, $productId, '8.000', $owner, [
        'expires_at' => now()->subHour()->toDateTimeString(),
    ]);

    // 8 held (but expired) + 4 new = 12 > 10 on hand — yet the
    // create lazily expires the old one first, so this passes.
    $reservation = makeReservation($business, $warehouse, $productId, '4.000', $owner);

    expect($old->fresh()->status)->toBe(StockReservation::STATUS_EXPIRED)
        ->and($reservation->status)->toBe(StockReservation::STATUS_ACTIVE)
        ->and(reservationFigures($business, $warehouse, $productId)['reserved'])->toBe('4.000');
});

it('expires due reservations through the artisan command', function (): void {
    [$business, $owner, $warehouse] = reservationsBusiness();
    $productId = reservationsProduct($business, $warehouse, $owner);

    makeReservation($business, $warehouse, $productId, '4.000', $owner, [
        'expires_at' => now()->subHour()->toDateTimeString(),
    ]);

    artisan('stock:expire-reservations')->assertOk();

    expect(StockReservation::query()->where('business_id', $business->getKey())->firstOrFail()->status)
        ->toBe(StockReservation::STATUS_EXPIRED)
        ->and(reservationFigures($business, $warehouse, $productId)['reserved'])->toBe('0.000');
});

it('renders the reservation pages and refuses a user without stock.manage', function (): void {
    [$business, $owner, $warehouse] = reservationsBusiness();
    $productId = reservationsProduct($business, $warehouse, $owner);

    $reservation = makeReservation($business, $warehouse, $productId, '4.000', $owner);

    get("/businesses/{$business->getKey()}/inventory/reservations")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/Reservations'));

    get("/businesses/{$business->getKey()}/inventory/reservations/{$reservation->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Inventory/ReservationShow'));

    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_WAREHOUSE, null, (int) $warehouse->getKey());

    actingAs($scoped);

    get("/businesses/{$business->getKey()}/inventory/reservations")->assertForbidden();

    actingAs($owner);
});
