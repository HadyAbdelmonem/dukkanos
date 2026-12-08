<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function chartBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    return [$business, $owner];
}

function chartUrl(int $businessId): string
{
    return "/businesses/{$businessId}/accounting/chart";
}

it('seeds the default template twice without duplicates', function () {
    [$business, $owner] = chartBusiness();
    actingAs($owner);

    post(chartUrl($business->getKey()).'/seed')->assertRedirect();
    post(chartUrl($business->getKey()).'/seed')->assertRedirect();

    $accounts = ChartOfAccount::query()->where('business_id', $business->getKey())->get();

    expect($accounts)->toHaveCount(66)
        ->and($accounts->where('code', '1000')->first()->account_type)->toBe('asset')
        ->and($accounts->where('code', '3400')->first()->account_type)->toBe('equity')
        ->and($accounts->where('code', '3400')->first()->normal_balance)->toBe('credit')
        ->and($accounts->where('code', '4200')->first()->normal_balance)->toBe('debit')
        ->and($accounts->where('code', '3200')->first()->normal_balance)->toBe('debit')
        ->and($accounts->where('code', '4400')->first()->normal_balance)->toBe('credit')
        ->and($accounts->where('code', '5400')->first()->account_type)->toBe('expense')
        ->and($accounts->where('is_system', true))->toHaveCount(66)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.chart_seeded')->count())->toBe(1);
});

it('seeds only the missing accounts when some already exist', function () {
    [$business, $owner] = chartBusiness();

    $created = app(SeedDefaultChartOfAccountsAction::class)($business, $owner);

    expect($created)->toHaveCount(66);

    // Delete one template row and seed again: only
    // that row comes back.
    ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '5400')->delete();

    $created = app(SeedDefaultChartOfAccountsAction::class)($business, $owner);

    expect($created)->toHaveCount(1)
        ->and($created[0]->code)->toBe('5400')
        ->and(ChartOfAccount::query()->where('business_id', $business->getKey())->count())->toBe(66);
});

it('creates a custom account and refuses a duplicate code in the same business', function () {
    [$business, $owner] = chartBusiness();
    actingAs($owner);

    post(chartUrl($business->getKey()), [
        'code' => '6010',
        'name_ar' => 'مصروفات نقل',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
    ])->assertRedirect();

    post(chartUrl($business->getKey()), [
        'code' => '6010',
        'name_ar' => 'مصروفات أخرى',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
    ])->assertSessionHasErrors('code');

    $otherOwner = createUser();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    post(chartUrl($other->getKey()), [
        'code' => '6010',
        'name_ar' => 'مصروفات نقل',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
    ])->assertRedirect();
});

it('refuses a child whose type differs from its parent', function () {
    [$business, $owner] = chartBusiness();
    actingAs($owner);

    post(chartUrl($business->getKey()).'/seed')->assertRedirect();
    $assets = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1000')->firstOrFail();

    post(chartUrl($business->getKey()), [
        'code' => '6020',
        'name_ar' => 'حساب خاطئ',
        'account_type' => 'expense',
        'normal_balance' => 'debit',
        'parent_id' => $assets->getKey(),
    ])->assertSessionHasErrors('parent_id');
});

it('edits names and parent but not the code or the type', function () {
    [$business, $owner] = chartBusiness();
    actingAs($owner);

    post(chartUrl($business->getKey()).'/seed')->assertRedirect();
    $sales = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '4100')->firstOrFail();
    $revenue = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '4000')->firstOrFail();

    // The code and the type are not accepted fields:
    // sending them changes nothing.
    patch(chartUrl($business->getKey()).'/'.$sales->getKey(), [
        'name_ar' => 'مبيعات التجزئة',
        'parent_id' => $revenue->getKey(),
        'code' => '9999',
        'account_type' => 'expense',
    ])->assertRedirect();

    $sales->refresh();

    expect($sales->name_ar)->toBe('مبيعات التجزئة')
        ->and($sales->code)->toBe('4100')
        ->and($sales->account_type)->toBe('revenue');
});

it('refuses to make an account its own parent or a descendant its parent', function () {
    [$business, $owner] = chartBusiness();
    actingAs($owner);

    post(chartUrl($business->getKey()).'/seed')->assertRedirect();
    $assets = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1000')->firstOrFail();
    $cash = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1100')->firstOrFail();

    patch(chartUrl($business->getKey()).'/'.$assets->getKey(), [
        'name_ar' => 'الأصول',
        'parent_id' => $assets->getKey(),
    ])->assertSessionHasErrors('parent_id');

    patch(chartUrl($business->getKey()).'/'.$assets->getKey(), [
        'name_ar' => 'الأصول',
        'parent_id' => $cash->getKey(),
    ])->assertSessionHasErrors('parent_id');
});

it('refuses to deactivate a parent with an active child, then allows it once the child is inactive', function () {
    [$business, $owner] = chartBusiness();
    actingAs($owner);

    post(chartUrl($business->getKey()).'/seed')->assertRedirect();
    $assets = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1000')->firstOrFail();
    $cash = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1100')->firstOrFail();

    patch(chartUrl($business->getKey()).'/'.$assets->getKey().'/active', ['is_active' => false])
        ->assertSessionHasErrors('is_active');

    // Deactivate the whole tree bottom-up, one
    // layer at a time: an account is deactivatable
    // only once all its children are inactive.
    for ($round = 0; $round < 5; $round++) {
        $deactivatable = ChartOfAccount::query()->where('business_id', $business->getKey())
            ->where('is_active', true)
            ->whereDoesntHave('children', fn ($query) => $query->where('is_active', true))
            ->get();

        if ($deactivatable->isEmpty()) {
            break;
        }

        foreach ($deactivatable as $account) {
            patch(chartUrl($business->getKey()).'/'.$account->getKey().'/active', ['is_active' => false])->assertRedirect();
        }
    }

    expect(ChartOfAccount::query()->where('business_id', $business->getKey())->where('is_active', true)->count())->toBe(0)
        ->and($assets->fresh()->is_active)->toBeFalse()
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.chart_deactivated')->count())->toBe(66);

    // Reactivate.
    patch(chartUrl($business->getKey()).'/'.$assets->getKey().'/active', ['is_active' => true])->assertRedirect();

    expect($assets->fresh()->is_active)->toBeTrue();
});

it('forbids a cashier from the chart page and redirects a foreign business', function () {
    [$business, $owner] = chartBusiness();
    actingAs($owner);

    post(chartUrl($business->getKey()).'/seed')->assertRedirect();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get(chartUrl($business->getKey()))->assertForbidden();

    // A 2FA-satisfied owner of another business gets
    // a 404 — the tenant middleware refuses a foreign
    // business id without leaking whether it exists.
    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get(chartUrl($business->getKey()))->assertNotFound();
});

it('shows the chart with parents before children', function () {
    [$business, $owner] = chartBusiness();
    actingAs($owner);

    post(chartUrl($business->getKey()).'/seed')->assertRedirect();

    get(chartUrl($business->getKey()))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('accounts', 66)
            ->where('accounts.0.code', '1000')
            ->where('accounts.1.code', '1100'));
});

it('seeds the chart from the console command, idempotently', function () {
    // Regression test: the command used to look up the owner member with
    // where('role_id', ...) on business_members — a column that does not
    // exist (roles live in the member_roles pivot) — so it always failed
    // with "Unknown column 'role_id'".
    [$business] = chartBusiness();

    artisan('accounting:seed-chart', ['business' => (string) $business->getKey()])
        ->expectsOutput('Created 66 accounts.')
        ->assertExitCode(0);

    expect(ChartOfAccount::query()->where('business_id', $business->getKey())->count())->toBe(66);

    artisan('accounting:seed-chart', ['business' => (string) $business->getKey()])
        ->expectsOutput('Created 0 accounts.')
        ->assertExitCode(0);

    expect(ChartOfAccount::query()->where('business_id', $business->getKey())->count())->toBe(66);
});
