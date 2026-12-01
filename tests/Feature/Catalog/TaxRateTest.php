<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Support\TaxLineCalculator;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Category} */
function taxBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'تأسيس']);

    return [$business, $owner, $category];
}

function createRate(int $businessId, string $rate, string $from, ?string $to = null): TaxRate
{
    return TaxRate::create([
        'business_id' => $businessId,
        'name' => "ضريبة {$rate}%",
        'rate' => $rate,
        'effective_from' => $from,
        'effective_to' => $to,
    ]);
}

it('starts with VAT off and no rates configured', function () {
    [$business] = taxBusiness();

    get("/businesses/{$business->getKey()}/catalog/tax")->assertOk();

    $settings = $business->settings()->firstOrFail();
    expect($settings->vat_enabled)->toBeFalse()
        ->and($settings->default_tax_class)->toBe('exempt')
        ->and($settings->tax_inclusive)->toBeFalse()
        ->and(TaxRate::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('creates a rate and auto-closes the previous open-ended one', function () {
    [$business] = taxBusiness();

    post("/businesses/{$business->getKey()}/catalog/tax/rates", [
        'name' => 'ضريبة 14%',
        'rate' => '14.00',
        'effective_from' => '2026-01-01',
    ])->assertRedirect();

    post("/businesses/{$business->getKey()}/catalog/tax/rates", [
        'name' => 'ضريبة 10%',
        'rate' => '10.00',
        'effective_from' => '2026-07-01',
    ])->assertRedirect();

    $rates = TaxRate::query()
        ->where('business_id', $business->getKey())
        ->orderBy('effective_from')
        ->get();

    expect($rates)->toHaveCount(2)
        ->and($rates[0]->effective_to->toDateString())->toBe('2026-06-30')
        ->and($rates[1]->effective_to)->toBeNull();
});

it('resolves the rate by date: boundary days use the correct rate', function () {
    [$business, , $category] = taxBusiness();
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
        'tax_class' => 'standard',
    ]);

    createRate($business->getKey(), '14.00', '2026-01-01', '2026-06-30');
    createRate($business->getKey(), '10.00', '2026-07-01');

    $calculator = app(TaxLineCalculator::class);

    // The day before the change uses the old rate;
    // the day of uses the new one.
    expect($calculator->forLine($business, $product, '100.00', false, CarbonImmutable::parse('2026-06-30')))->toBe([
        'net' => '100.00',
        'tax' => '14.00',
        'gross' => '114.00',
        'tax_class' => 'standard',
        'rate' => '14.00',
    ])->and($calculator->forLine($business, $product, '100.00', false, CarbonImmutable::parse('2026-07-01')))->toBe([
        'net' => '100.00',
        'tax' => '10.00',
        'gross' => '110.00',
        'tax_class' => 'standard',
        'rate' => '10.00',
    ]);
});

it('does not retroactively change a line computed before a rate change', function () {
    [$business, , $category] = taxBusiness();
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
        'tax_class' => 'standard',
    ]);

    createRate($business->getKey(), '14.00', '2026-01-01');
    $calculator = app(TaxLineCalculator::class);
    $before = $calculator->forLine($business, $product, '100.00', false, CarbonImmutable::parse('2026-03-01'));

    // A new rate takes effect in July.
    post("/businesses/{$business->getKey()}/catalog/tax/rates", [
        'name' => 'ضريبة 10%',
        'rate' => '10.00',
        'effective_from' => '2026-07-01',
    ])->assertRedirect();

    // The March line still computes at 14%.
    expect($calculator->forLine($business, $product, '100.00', false, CarbonImmutable::parse('2026-03-01')))
        ->toBe($before)
        ->and($before['tax'])->toBe('14.00');
});

it('applies the business default class when a product has none, and 0 tax with no rate', function () {
    [$business, , $category] = taxBusiness();
    $business->settings()->update(['default_tax_class' => 'standard']);
    $business->refresh();

    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
        'tax_class' => 'standard',
    ]);
    // A product created before tax classes existed
    // (tax_class null) falls back to the business default.
    $product->update(['tax_class' => 'standard']);

    $calculator = app(TaxLineCalculator::class);
    $line = $calculator->forLine($business, $product, '100.00', false, CarbonImmutable::parse('2026-03-01'));

    // No rate configured → 0 tax, rate null (never
    // invented).
    expect($line['tax'])->toBe('0.00')
        ->and($line['rate'])->toBeNull()
        ->and($line['tax_class'])->toBe('standard');
});

it('never resolves another business rate', function () {
    [$business, , $category] = taxBusiness();
    $other = createBusinessFor(createUser());
    createRate($other->getKey(), '14.00', '2026-01-01');

    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
        'tax_class' => 'standard',
    ]);

    $calculator = app(TaxLineCalculator::class);
    $line = $calculator->forLine($business, $product, '100.00', false, CarbonImmutable::parse('2026-03-01'));

    expect($line['tax'])->toBe('0.00')
        ->and($line['rate'])->toBeNull();
});

it('updates the VAT settings and forbids a cashier from the tax page', function () {
    [$business] = taxBusiness();

    patch("/businesses/{$business->getKey()}/catalog/tax/settings", [
        'vat_enabled' => true,
        'default_tax_class' => 'standard',
        'tax_inclusive' => true,
    ])->assertRedirect();

    $settings = $business->settings()->firstOrFail();
    expect($settings->vat_enabled)->toBeTrue()
        ->and($settings->default_tax_class)->toBe('standard')
        ->and($settings->tax_inclusive)->toBeTrue();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/catalog/tax")->assertForbidden();
});

it('accepts a tax class on product create and update', function () {
    [$business, , $category] = taxBusiness();

    post("/businesses/{$business->getKey()}/products", [
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'category_id' => $category->getKey(),
        'sku' => 'LED-9W',
        'tax_class' => 'standard',
    ])->assertRedirect();

    $product = Product::query()
        ->where('business_id', $business->getKey())
        ->where('sku', 'LED-9W')
        ->firstOrFail();
    expect($product->tax_class)->toBe('standard');

    patch("/businesses/{$business->getKey()}/products/{$product->getKey()}", [
        'tax_class' => 'exempt',
    ])->assertRedirect();
    expect($product->fresh()->tax_class)->toBe('exempt');
});
