<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\ArchiveProductAction;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\CableRollEvent;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Product} */
function rollProduct(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'تأسيس']);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'كابل سويدي 3×2.5 مم',
        'sku' => 'CABLE-3X2.5',
    ]);

    return [$business, $owner, $product];
}

function rollsUrl(int $businessId): string
{
    return "/businesses/{$businessId}/catalog/cable-rolls";
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function rollPayload(int $productId, array $overrides = []): array
{
    return array_merge([
        'product_id' => $productId,
        'original_length_m' => '100.000',
        'total_cost' => '2500.0000',
        'supplier_id' => 7,
        'receipt_reference' => 'INV-2026-001',
    ], $overrides);
}

it('creates a roll with a sequential code, the remaining equal to the original, and an exact cost per meter', function () {
    [$business, $owner, $product] = rollProduct();
    actingAs($owner);

    post(rollsUrl($business->getKey()), rollPayload($product->getKey()))
        ->assertRedirect();
    post(rollsUrl($business->getKey()), rollPayload($product->getKey(), [
        'barcode' => '6221003333333',
    ]))->assertRedirect();

    $rolls = CableRoll::query()->where('business_id', $business->getKey())->orderBy('id')->get();

    expect($rolls)->toHaveCount(2)
        ->and($rolls[0]->roll_code)->toBe('ROLL-0001')
        ->and($rolls[1]->roll_code)->toBe('ROLL-0002')
        ->and($rolls[0]->remaining_length_m)->toBe('100.000')
        ->and($rolls[0]->cost_per_meter)->toBe('25.0000')
        ->and($rolls[0]->supplier_id)->toBe(7)
        ->and($rolls[0]->receipt_reference)->toBe('INV-2026-001')
        ->and($rolls[0]->status)->toBe(CableRoll::STATUS_AVAILABLE)
        ->and(CableRollEvent::query()->where('cable_roll_id', $rolls[0]->getKey())->count())->toBe(1)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'cable_rolls.created')->count())->toBe(2);
});

it('computes the cost per meter half-up to 4 decimals', function () {
    [$business, $owner, $product] = rollProduct();
    actingAs($owner);

    // 1000.0000 / 3 = 333.3333… → 333.3333; and
    // 100.0000 / 3 = 33.3333… → 33.3333.
    post(rollsUrl($business->getKey()), rollPayload($product->getKey(), [
        'original_length_m' => '3.000',
        'total_cost' => '1000.0000',
    ]))->assertRedirect();

    $roll = CableRoll::query()->firstOrFail();

    expect($roll->cost_per_meter)->toBe('333.3333');
});

it('refuses a duplicate barcode in the same business but allows it in another', function () {
    [$business, $owner, $product] = rollProduct();
    actingAs($owner);

    post(rollsUrl($business->getKey()), rollPayload($product->getKey(), [
        'barcode' => '6221004444444',
    ]))->assertRedirect();
    post(rollsUrl($business->getKey()), rollPayload($product->getKey(), [
        'barcode' => '6221004444444',
    ]))->assertSessionHasErrors('barcode');

    $otherOwner = createUser();
    $other = createBusinessFor($otherOwner);
    $category = createCategory(['business_id' => $other->getKey(), 'name_ar' => 'تأسيس']);
    $otherProduct = createProduct([
        'business_id' => $other->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'كابل آخر',
        'sku' => 'CABLE-OTHER',
    ]);
    actingAs($otherOwner);

    post(rollsUrl($other->getKey()), rollPayload($otherProduct->getKey(), [
        'barcode' => '6221004444444',
    ]))->assertRedirect();
});

it('refuses a zero or negative length and a roll on an archived product', function () {
    [$business, $owner, $product] = rollProduct();
    actingAs($owner);

    post(rollsUrl($business->getKey()), rollPayload($product->getKey(), [
        'original_length_m' => '0',
    ]))->assertSessionHasErrors('original_length_m');

    app(ArchiveProductAction::class)($product, $owner);

    post(rollsUrl($business->getKey()), rollPayload($product->getKey()))
        ->assertSessionHasErrors('product_id');
});

it('runs the guarded status transitions and appends an immutable event for each', function () {
    [$business, $owner, $product] = rollProduct();
    actingAs($owner);

    post(rollsUrl($business->getKey()), rollPayload($product->getKey()))
        ->assertRedirect();
    $roll = CableRoll::query()->firstOrFail();
    $url = rollsUrl($business->getKey()).'/'.$roll->getKey().'/status';

    // Same status is refused.
    patch($url, ['status' => 'available'])->assertSessionHasErrors('status');
    // available → depleted is refused while length remains.
    patch($url, ['status' => 'depleted'])->assertSessionHasErrors('status');
    // available → opened.
    patch($url, ['status' => 'opened'])->assertRedirect();
    // opened → depleted is refused while length remains.
    patch($url, ['status' => 'depleted'])->assertSessionHasErrors('status');
    // opened → damaged.
    patch($url, ['status' => 'damaged'])->assertRedirect();
    // damaged → available (restore).
    patch($url, ['status' => 'available'])->assertRedirect();
    // available → quarantined.
    patch($url, ['status' => 'quarantined'])->assertRedirect();
    // quarantined → available.
    patch($url, ['status' => 'available'])->assertRedirect();

    $roll->refresh();

    expect($roll->status)->toBe(CableRoll::STATUS_AVAILABLE)
        ->and(CableRollEvent::query()->where('cable_roll_id', $roll->getKey())->count())->toBe(6)
        ->and(CableRollEvent::query()->where('cable_roll_id', $roll->getKey())->where('type', 'opened')->count())->toBe(1)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'cable_rolls.status_changed')->count())->toBe(5);
});

it('depletes a roll only when nothing remains, and depletion is terminal', function () {
    [$business, $owner, $product] = rollProduct();
    actingAs($owner);

    post(rollsUrl($business->getKey()), rollPayload($product->getKey()))
        ->assertRedirect();
    $roll = CableRoll::query()->firstOrFail();

    // Simulate the post-cut state F6.12 will produce:
    // the roll is opened and nothing remains.
    $roll->update(['status' => CableRoll::STATUS_OPENED, 'remaining_length_m' => '0.000']);
    $url = rollsUrl($business->getKey()).'/'.$roll->getKey().'/status';

    patch($url, ['status' => 'depleted'])->assertRedirect();

    $roll->refresh();

    expect($roll->status)->toBe(CableRoll::STATUS_DEPLETED);

    // Terminal: no outgoing transition.
    patch($url, ['status' => 'available'])->assertSessionHasErrors('status');
});

it('keeps the event history append-only', function () {
    [$business, $owner, $product] = rollProduct();
    actingAs($owner);

    post(rollsUrl($business->getKey()), rollPayload($product->getKey()))
        ->assertRedirect();
    $roll = CableRoll::query()->firstOrFail();

    // The created event records exactly what happened
    // and nothing in the app rewrites it: the only
    // writers are the Actions (which only create),
    // and there is no route that touches
    // cable_roll_events.
    $event = CableRollEvent::query()->where('cable_roll_id', $roll->getKey())->firstOrFail();

    expect($event->type)->toBe('created')
        ->and($event->to_status)->toBe('available')
        ->and($event->length_m)->toBe('100.000');

    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->map(fn ($route) => $route->uri())
        ->filter(fn ($uri) => str_contains($uri, 'cable-roll-events'));

    expect($routes)->toBeEmpty();
});

it('forbids a cashier from the rolls page and 404s a foreign roll', function () {
    [$business, $owner, $product] = rollProduct();
    actingAs($owner);

    post(rollsUrl($business->getKey()), rollPayload($product->getKey()))
        ->assertRedirect();
    $roll = CableRoll::query()->firstOrFail();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get(rollsUrl($business->getKey()))->assertForbidden();

    $otherOwner = createUser();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    // A foreign business is not even resolvable for
    // this user: the business guard redirects away
    // before the roll is looked up.
    get(rollsUrl($business->getKey()).'/'.$roll->getKey())->assertRedirect();
});

it('shows the roll detail with its events', function () {
    [$business, $owner, $product] = rollProduct();
    actingAs($owner);

    post(rollsUrl($business->getKey()), rollPayload($product->getKey()))
        ->assertRedirect();
    $roll = CableRoll::query()->firstOrFail();

    patch(rollsUrl($business->getKey()).'/'.$roll->getKey().'/status', ['status' => 'opened'])
        ->assertRedirect();

    get(rollsUrl($business->getKey()).'/'.$roll->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('roll.roll_code', 'ROLL-0001')
            ->where('roll.status', 'opened')
            ->has('events', 2));
});

it('passes active suppliers to the cable roll create page', function () {
    [$business, $owner, $product] = rollProduct();
    actingAs($owner);

    Supplier::factory()->create(['business_id' => $business->getKey(), 'name' => 'Active Supplier']);
    Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'Blocked Supplier',
        'status' => Supplier::STATUS_BLOCKED,
    ]);

    get(rollsUrl($business->getKey()).'/create')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/CableRolls/Create')
            ->has('suppliers', 1)
            ->where('suppliers.0.name', 'Active Supplier'));
});
