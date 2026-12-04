<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Accounting\Support\SystemAccountRole;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function mappingsBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    return [$business, $owner];
}

function mappingsUrl(int $businessId): string
{
    return "/businesses/{$businessId}/accounting/mappings";
}

function seedChart(int $businessId): void
{
    post("/businesses/{$businessId}/accounting/chart/seed")->assertRedirect();
}

it('seeds all 46 default mappings to the right template accounts', function () {
    [$business, $owner] = mappingsBusiness();
    actingAs($owner);

    seedChart($business->getKey());

    $mappings = AccountMapping::query()->where('business_id', $business->getKey())->get();

    expect($mappings)->toHaveCount(46)
        ->and($mappings->where('system_role', 'sales')->first()->gl_account_id)
        ->toBe(ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '4100')->value('id'))
        ->and($mappings->where('system_role', 'vat_input')->first()->gl_account_id)
        ->toBe(ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1510')->value('id'))
        ->and($mappings->where('system_role', 'cashbox')->first()->gl_account_id)
        ->toBe(ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1110')->value('id'))
        ->and($mappings->where('system_role', 'card_clearing')->first()->gl_account_id)
        ->toBe(ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1120')->value('id'))
        ->and($mappings->where('system_role', 'retained_earnings')->first()->gl_account_id)
        ->toBe(ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '3400')->value('id'))
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.mappings_seeded')->count())->toBe(1);
});

it('seeds the mappings twice without duplicates', function () {
    [$business, $owner] = mappingsBusiness();
    actingAs($owner);

    post(mappingsUrl($business->getKey()).'/seed')->assertRedirect();
    post(mappingsUrl($business->getKey()).'/seed')->assertRedirect();

    // The chart was never seeded, so the template
    // accounts do not exist and no mapping is
    // created — but the second seed still creates
    // nothing.
    expect(AccountMapping::query()->where('business_id', $business->getKey())->count())->toBe(0);

    seedChart($business->getKey());

    expect(AccountMapping::query()->where('business_id', $business->getKey())->count())->toBe(46);

    post(mappingsUrl($business->getKey()).'/seed')->assertRedirect();

    expect(AccountMapping::query()->where('business_id', $business->getKey())->count())->toBe(46)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.mappings_seeded')->count())->toBe(1);
});

it('sets a mapping to a valid account and removes it', function () {
    [$business, $owner] = mappingsBusiness();
    actingAs($owner);

    seedChart($business->getKey());

    $expenses = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '5200')->firstOrFail();
    $custom = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '6010')->first();
    if ($custom === null) {
        $custom = ChartOfAccount::create([
            'business_id' => $business->getKey(),
            'code' => '6010',
            'name_ar' => 'مصروفات نقل',
            'account_type' => 'expense',
            'normal_balance' => 'debit',
            'is_system' => false,
            'is_active' => true,
        ]);
    }

    patch(mappingsUrl($business->getKey()).'/expenses', ['gl_account_id' => $custom->getKey()])->assertRedirect();

    expect(AccountMapping::query()->where('business_id', $business->getKey())->where('system_role', 'expenses')->value('gl_account_id'))
        ->toBe($custom->getKey())
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.mapping_updated')->count())->toBe(1);

    patch(mappingsUrl($business->getKey()).'/expenses', ['gl_account_id' => null])->assertRedirect();

    expect(AccountMapping::query()->where('business_id', $business->getKey())->where('system_role', 'expenses')->exists())->toBeFalse()
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.mapping_removed')->count())->toBe(1);
});

it('refuses an inactive account', function () {
    [$business, $owner] = mappingsBusiness();
    actingAs($owner);

    seedChart($business->getKey());

    $expenses = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '5200')->firstOrFail();
    $expenses->update(['is_active' => false]);

    patch(mappingsUrl($business->getKey()).'/expenses', ['gl_account_id' => $expenses->getKey()])
        ->assertSessionHasErrors('gl_account_id');
});

it('refuses an incompatible account type', function () {
    [$business, $owner] = mappingsBusiness();
    actingAs($owner);

    seedChart($business->getKey());

    // Sales (revenue) may not map to an asset account.
    $cash = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1110')->firstOrFail();

    patch(mappingsUrl($business->getKey()).'/sales', ['gl_account_id' => $cash->getKey()])
        ->assertSessionHasErrors('gl_account_id');
});

it('returns 404 for a foreign business account', function () {
    [$business, $owner] = mappingsBusiness();
    actingAs($owner);

    seedChart($business->getKey());

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    post("/businesses/{$other->getKey()}/accounting/chart/seed")->assertRedirect();
    $foreign = ChartOfAccount::query()->where('business_id', $other->getKey())->where('code', '5200')->firstOrFail();

    actingAs($owner);

    patch(mappingsUrl($business->getKey()).'/expenses', ['gl_account_id' => $foreign->getKey()])
        ->assertNotFound();
});

it('refuses an unknown role', function () {
    [$business, $owner] = mappingsBusiness();
    actingAs($owner);

    seedChart($business->getKey());

    patch(mappingsUrl($business->getKey()).'/not_a_role', ['gl_account_id' => null])
        ->assertSessionHasErrors('system_role');
});

it('forbids a cashier and 404s a foreign business', function () {
    [$business, $owner] = mappingsBusiness();
    actingAs($owner);

    seedChart($business->getKey());

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get(mappingsUrl($business->getKey()))->assertForbidden();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get(mappingsUrl($business->getKey()))->assertNotFound();
});

it('resolves a mapped account and returns null when unmapped', function () {
    [$business, $owner] = mappingsBusiness();

    expect(AccountMappingResolver::accountFor($business, 'sales'))->toBeNull();

    $created = app(SeedDefaultAccountMappingsAction::class)($business, $owner);

    expect($created)->toBeEmpty();

    // Seed the chart first, then the mappings.
    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    $created = app(SeedDefaultAccountMappingsAction::class)($business, $owner);

    expect($created)->toHaveCount(46)
        ->and(AccountMappingResolver::accountFor($business, 'sales')?->code)->toBe('4100')
        ->and(AccountMappingResolver::accountFor($business, 'custody')?->code)->toBe('1421');
});

it('lists all 46 roles on the page', function () {
    [$business, $owner] = mappingsBusiness();
    actingAs($owner);

    seedChart($business->getKey());

    get(mappingsUrl($business->getKey()))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('roles', 46)
            ->where('roles.0.key', 'cash')
            ->has('accounts', 66));
});

it('has exactly the registry roles and no duplicates', function () {
    $keys = SystemAccountRole::keys();

    expect($keys)->toHaveCount(46)
        ->and(array_unique($keys))->toHaveCount(46)
        ->and(SystemAccountRole::find('sales')['default_code'])->toBe('4100')
        ->and(SystemAccountRole::find('nope'))->toBeNull();
});
