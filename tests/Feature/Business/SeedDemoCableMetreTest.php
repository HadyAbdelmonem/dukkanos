<?php

declare(strict_types=1);

use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\post;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('seeds a metre unit, cable by the metre, a roll, and metre purchase and sale', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner, ['is_sandbox' => true]);
    $businessId = (int) $business->getKey();

    post("/businesses/{$businessId}/demo-data")->assertStatus(302);

    $metre = Unit::query()
        ->where('business_id', $businessId)
        ->where('name_ar', 'متر')
        ->firstOrFail();

    expect($metre->precision)->toBe(3);

    $cable = Product::query()
        ->where('business_id', $businessId)
        ->where('sku', 'DEMO-001')
        ->firstOrFail();

    $baseUnit = $cable->productUnits()->with('unit')->get()
        ->first(fn ($productUnit) => $productUnit->isBase());

    expect($baseUnit)->not->toBeNull()
        ->and((int) $baseUnit->unit_id)->toBe((int) $metre->getKey());

    $roll = CableRoll::query()
        ->where('business_id', $businessId)
        ->where('product_id', $cable->getKey())
        ->firstOrFail();

    // 100 m roll; the seeded sale cuts 2.500 m from it.
    expect($roll->original_length_m)->toBe('100.000')
        ->and($roll->remaining_length_m)->toBe('97.500')
        ->and($roll->cost_per_meter)->toBe('27.0000');

    $purchase = PurchaseInvoice::query()
        ->where('business_id', $businessId)
        ->where('status', PurchaseInvoice::STATUS_POSTED)
        ->with('lines')
        ->firstOrFail();

    $purchaseLine = $purchase->lines->firstWhere('product_id', $cable->getKey());

    expect($purchaseLine)->not->toBeNull()
        ->and((int) $purchaseLine->unit_id)->toBe((int) $metre->getKey())
        ->and($purchaseLine->unit_quantity)->toBe('50.500');

    $sale = SalesInvoice::query()
        ->where('business_id', $businessId)
        ->where('status', SalesInvoice::STATUS_POSTED)
        ->with('lines')
        ->firstOrFail();

    $saleLine = $sale->lines->firstWhere('product_id', $cable->getKey());

    expect($saleLine)->not->toBeNull()
        ->and((int) $saleLine->unit_id)->toBe((int) $metre->getKey())
        ->and($saleLine->unit_quantity)->toBe('2.500')
        ->and((int) $saleLine->cable_roll_id)->toBe((int) $roll->getKey());
});
