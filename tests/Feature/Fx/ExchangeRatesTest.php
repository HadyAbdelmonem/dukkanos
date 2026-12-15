<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Fx\Actions\RecordExchangeRateAction;
use App\Modules\Fx\Models\ExchangeRate;
use App\Modules\Fx\Support\CurrencyConverter;
use App\Modules\Fx\Support\ExchangeRateResolver;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-05 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User} */
function fxrBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    return [$business, $owner];
}

function fxrRecord(Business $business, User $actor, string $currency, string $rate, string $from): ExchangeRate
{
    return app(RecordExchangeRateAction::class)(
        $business,
        $currency,
        $rate,
        CarbonImmutable::parse($from),
        $actor,
    );
}

it('stores a rate and auto-closes the previous open-ended rate', function (): void {
    [$business, $owner] = fxrBusiness();

    fxrRecord($business, $owner, 'USD', '48.50000000', '2026-11-01');

    post("/businesses/{$business->getKey()}/exchange-rates", [
        'currency' => 'USD',
        'rate' => '50.25000000',
        'effective_from' => '2026-12-01',
    ])->assertRedirect();

    $old = ExchangeRate::query()
        ->where('business_id', $business->getKey())
        ->where('currency', 'USD')
        ->whereDate('effective_from', '2026-11-01')
        ->firstOrFail();
    expect($old->effective_to?->format('Y-m-d'))->toBe('2026-11-30');

    $new = ExchangeRate::query()
        ->where('business_id', $business->getKey())
        ->where('currency', 'USD')
        ->whereDate('effective_from', '2026-12-01')
        ->firstOrFail();
    expect((string) $new->rate)->toBe('50.25000000')
        ->and($new->effective_to)->toBeNull()
        ->and($new->is_active)->toBeTrue();
});

it('resolves the rate in force per date', function (): void {
    [$business, $owner] = fxrBusiness();

    fxrRecord($business, $owner, 'USD', '48.50000000', '2026-11-01');
    fxrRecord($business, $owner, 'USD', '50.25000000', '2026-12-01');
    fxrRecord($business, $owner, 'EUR', '52.00000000', '2026-11-15');

    $resolver = app(ExchangeRateResolver::class);

    expect((string) $resolver->rateFor($business, 'USD', CarbonImmutable::parse('2026-11-20'))->rate)
        ->toBe('48.50000000')
        ->and((string) $resolver->rateFor($business, 'USD', CarbonImmutable::parse('2026-12-05'))->rate)
        ->toBe('50.25000000')
        ->and($resolver->rateFor($business, 'USD', CarbonImmutable::parse('2026-10-31')))
        ->toBeNull()
        ->and((string) $resolver->rateFor($business, 'EUR', CarbonImmutable::parse('2026-12-05'))->rate)
        ->toBe('52.00000000')
        ->and($resolver->rateFor($business, 'EUR', CarbonImmutable::parse('2026-11-14')))
        ->toBeNull();
});

it('caps an earlier rate at the day before the next later rate', function (): void {
    [$business, $owner] = fxrBusiness();

    fxrRecord($business, $owner, 'USD', '50.25000000', '2026-12-01');
    $earlier = fxrRecord($business, $owner, 'USD', '48.50000000', '2026-11-01');

    expect($earlier->effective_to?->format('Y-m-d'))->toBe('2026-11-30');

    $resolver = app(ExchangeRateResolver::class);
    expect((string) $resolver->rateFor($business, 'USD', CarbonImmutable::parse('2026-11-20'))->rate)
        ->toBe('48.50000000')
        ->and((string) $resolver->rateFor($business, 'USD', CarbonImmutable::parse('2026-12-05'))->rate)
        ->toBe('50.25000000');
});

it('keeps a document’s stored rate after today’s rate changes', function (): void {
    [$business, $owner] = fxrBusiness();

    fxrRecord($business, $owner, 'USD', '48.50000000', '2026-11-01');

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $invoice = SalesInvoice::factory()->create([
        'business_id' => $business->getKey(),
        'customer_id' => $customer->getKey(),
        'currency' => 'USD',
        'exchange_rate' => '48.50000000',
        'document_number' => 'INV-0001',
    ]);

    fxrRecord($business, $owner, 'USD', '50.25000000', '2026-12-01');

    $invoice->refresh();

    expect((string) $invoice->exchange_rate)->toBe('48.50000000');
});

it('converts between foreign and base currency at the rate in force', function (): void {
    [$business, $owner] = fxrBusiness();

    fxrRecord($business, $owner, 'USD', '48.50000000', '2026-11-01');

    $converter = app(CurrencyConverter::class);
    $date = CarbonImmutable::parse('2026-11-20');

    expect($converter->toBase($business, 'USD', '100.0000', $date))->toBe('4850.0000')
        ->and($converter->fromBase($business, 'USD', '4850.0000', $date))->toBe('100.0000')
        ->and($converter->toBase($business, 'EGP', '100.0000', $date))->toBe('100.0000')
        ->and($converter->fromBase($business, 'EGP', '100.0000', $date))->toBe('100.0000');
});

it('refuses to convert an unknown currency instead of silently using 1', function (): void {
    [$business] = fxrBusiness();

    $converter = app(CurrencyConverter::class);

    expect(fn () => $converter->toBase($business, 'USD', '100.0000', CarbonImmutable::parse('2026-11-20')))
        ->toThrow(ValidationException::class);
});

it('refuses invalid rates through the form', function (): void {
    [$business] = fxrBusiness();

    // Non-positive rate.
    postJson("/businesses/{$business->getKey()}/exchange-rates", [
        'currency' => 'USD',
        'rate' => '0',
        'effective_from' => '2026-12-01',
    ])->assertStatus(422);

    // The base currency needs no rate.
    postJson("/businesses/{$business->getKey()}/exchange-rates", [
        'currency' => 'EGP',
        'rate' => '1',
        'effective_from' => '2026-12-01',
    ])->assertStatus(422);

    // Unsupported code.
    postJson("/businesses/{$business->getKey()}/exchange-rates", [
        'currency' => 'XXX',
        'rate' => '1',
        'effective_from' => '2026-12-01',
    ])->assertStatus(422);
});

it('refuses a duplicate effective_from for the same currency', function (): void {
    [$business, $owner] = fxrBusiness();

    fxrRecord($business, $owner, 'USD', '48.50000000', '2026-11-01');

    postJson("/businesses/{$business->getKey()}/exchange-rates", [
        'currency' => 'USD',
        'rate' => '49.00000000',
        'effective_from' => '2026-11-01',
    ])->assertStatus(422);

    expect(ExchangeRate::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('deactivating a rate hides it from the resolver', function (): void {
    [$business, $owner] = fxrBusiness();

    $rate = fxrRecord($business, $owner, 'USD', '48.50000000', '2026-11-01');

    patch("/businesses/{$business->getKey()}/exchange-rates/{$rate->getKey()}/deactivate")
        ->assertRedirect();

    $rate->refresh();

    expect($rate->is_active)->toBeFalse()
        ->and(app(ExchangeRateResolver::class)->rateFor($business, 'USD', CarbonImmutable::parse('2026-11-20')))
        ->toBeNull();
});

it('restricts the page to owner, manager and accountant', function (): void {
    [$business] = fxrBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);
    get("/businesses/{$business->getKey()}/exchange-rates")->assertForbidden();

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);
    actingAs($manager);
    get("/businesses/{$business->getKey()}/exchange-rates")->assertOk();

    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);
    actingAs($accountant);
    get("/businesses/{$business->getKey()}/exchange-rates")->assertOk();
});

it('isolates rates per business', function (): void {
    [$business, $owner] = fxrBusiness();

    fxrRecord($business, $owner, 'USD', '48.50000000', '2026-11-01');

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get("/businesses/{$other->getKey()}/exchange-rates")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('rates.data', 0));
});
