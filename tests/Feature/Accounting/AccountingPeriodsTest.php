<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Support\AccountingPeriodResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function periodsBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    return [$business, $owner];
}

function periodsUrl(int $businessId): string
{
    return "/businesses/{$businessId}/accounting/periods";
}

it('generates a calendar fiscal year with 12 monthly periods', function () {
    [$business, $owner] = periodsBusiness();
    actingAs($owner);

    post(periodsUrl($business->getKey()).'/generate', ['fiscal_year' => 2026])->assertRedirect();

    $periods = AccountingPeriod::query()->where('business_id', $business->getKey())->orderBy('period_start')->get();

    expect($periods)->toHaveCount(12)
        ->and($periods->first()->fiscal_year)->toBe('2026')
        ->and($periods->first()->period_start->toDateString())->toBe('2026-01-01')
        ->and($periods->first()->period_end->toDateString())->toBe('2026-01-31')
        ->and($periods->last()->period_start->toDateString())->toBe('2026-12-01')
        ->and($periods->last()->period_end->toDateString())->toBe('2026-12-31')
        ->and($periods->where('status', 'open'))->toHaveCount(12)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.periods_generated')->count())->toBe(1);
});

it('generates twice without duplicates', function () {
    [$business, $owner] = periodsBusiness();
    actingAs($owner);

    post(periodsUrl($business->getKey()).'/generate', ['fiscal_year' => 2026])->assertRedirect();
    post(periodsUrl($business->getKey()).'/generate', ['fiscal_year' => 2026])->assertRedirect();

    expect(AccountingPeriod::query()->where('business_id', $business->getKey())->count())->toBe(12)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.periods_generated')->count())->toBe(1);
});

it('generates a July-start fiscal year with the right label and boundaries', function () {
    [$business, $owner] = periodsBusiness();

    BusinessSettings::query()->where('business_id', $business->getKey())->update(['fiscal_year_start' => '07-01']);

    $created = app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    expect($created)->toHaveCount(12)
        ->and($created[0]->fiscal_year)->toBe('2026-2027')
        ->and($created[0]->period_start->toDateString())->toBe('2026-07-01')
        ->and($created[0]->period_end->toDateString())->toBe('2026-07-31')
        ->and($created[11]->period_start->toDateString())->toBe('2027-06-01')
        ->and($created[11]->period_end->toDateString())->toBe('2027-06-30');
});

it('refuses a generation that overlaps an existing period', function () {
    [$business, $owner] = periodsBusiness();

    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    // A July-start 2025 year would cover Jul–Dec
    // 2025... no — it covers Jul 2025 – Jun 2026,
    // overlapping Jan–Jun 2026.
    BusinessSettings::query()->where('business_id', $business->getKey())->update(['fiscal_year_start' => '07-01']);

    expect(fn () => app(GenerateFiscalYearPeriodsAction::class)($business, 2025, $owner))
        ->toThrow(ValidationException::class);

    expect(AccountingPeriod::query()->where('business_id', $business->getKey())->count())->toBe(12);
});

it('closes and reopens a period, refusing the redundant transitions', function () {
    [$business, $owner] = periodsBusiness();
    actingAs($owner);

    post(periodsUrl($business->getKey()).'/generate', ['fiscal_year' => 2026])->assertRedirect();
    $january = AccountingPeriod::query()->where('business_id', $business->getKey())->whereDate('period_start', '2026-01-01')->firstOrFail();

    patch(periodsUrl($business->getKey()).'/'.$january->getKey().'/close')->assertRedirect();

    expect($january->fresh()->status)->toBe('closed')
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.period_closed')->count())->toBe(1);

    patch(periodsUrl($business->getKey()).'/'.$january->getKey().'/close')
        ->assertSessionHasErrors('status');

    patch(periodsUrl($business->getKey()).'/'.$january->getKey().'/reopen', ['reason' => 'Closed by mistake'])
        ->assertRedirect();

    expect($january->fresh()->status)->toBe('open')
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.period_reopened')->count())->toBe(1);

    patch(periodsUrl($business->getKey()).'/'.$january->getKey().'/reopen', ['reason' => 'Again'])
        ->assertSessionHasErrors('status');
});

it('resolves the period by the local date, including the midnight boundary', function () {
    [$business, $owner] = periodsBusiness();

    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    // 2026-01-01 00:30 in Africa/Cairo is still
    // 2025-12-31 22:30 UTC — the local date
    // decides the period.
    $cairoMidnight = CarbonImmutable::create(2026, 1, 1, 0, 30, 0, 'Africa/Cairo');

    expect(AccountingPeriodResolver::periodFor($business, $cairoMidnight)?->period_start->toDateString())->toBe('2026-01-01')
        ->and(AccountingPeriodResolver::isOpen($business, $cairoMidnight))->toBeTrue();

    // 2025-12-31 23:30 UTC is 2026-01-01 01:30 in
    // Cairo — also the January period.
    $utcLate = CarbonImmutable::create(2025, 12, 31, 23, 30, 0, 'UTC');

    expect(AccountingPeriodResolver::periodFor($business, $utcLate)?->period_start->toDateString())->toBe('2026-01-01');

    // A date with no period returns null.
    expect(AccountingPeriodResolver::periodFor($business, CarbonImmutable::create(2030, 5, 15, 12, 0, 0, 'Africa/Cairo')))->toBeNull()
        ->and(AccountingPeriodResolver::isOpen($business, CarbonImmutable::create(2030, 5, 15, 12, 0, 0, 'Africa/Cairo')))->toBeFalse();
});

it('reports a closed period as not open', function () {
    [$business, $owner] = periodsBusiness();
    actingAs($owner);

    post(periodsUrl($business->getKey()).'/generate', ['fiscal_year' => 2026])->assertRedirect();
    $january = AccountingPeriod::query()->where('business_id', $business->getKey())->whereDate('period_start', '2026-01-01')->firstOrFail();

    patch(periodsUrl($business->getKey()).'/'.$january->getKey().'/close')->assertRedirect();

    expect(AccountingPeriodResolver::isOpen($business, CarbonImmutable::create(2026, 1, 15, 12, 0, 0, 'Africa/Cairo')))->toBeFalse()
        ->and(AccountingPeriodResolver::isOpen($business, CarbonImmutable::create(2026, 2, 15, 12, 0, 0, 'Africa/Cairo')))->toBeTrue();
});

it('forbids a cashier and 404s a foreign business', function () {
    [$business, $owner] = periodsBusiness();
    actingAs($owner);

    post(periodsUrl($business->getKey()).'/generate', ['fiscal_year' => 2026])->assertRedirect();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get(periodsUrl($business->getKey()))->assertForbidden();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get(periodsUrl($business->getKey()))->assertNotFound();
});

it('lists the periods on the page', function () {
    [$business, $owner] = periodsBusiness();
    actingAs($owner);

    post(periodsUrl($business->getKey()).'/generate', ['fiscal_year' => 2026])->assertRedirect();

    get(periodsUrl($business->getKey()))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('periods', 12)
            ->where('periods.0.period_start', '2026-01-01'));
});
