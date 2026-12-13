<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Actions\CreateBusinessAction;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds the chart, mappings and current-year periods when a business is created', function () {
    $owner = actingAsOwner();

    $business = app(CreateBusinessAction::class)($owner, ['name' => 'New Shop', 'activity_preset' => 'electrical']);
    $businessId = $business->getKey();
    $year = (int) now()->format('Y');

    $accounts = ChartOfAccount::query()->where('business_id', $businessId)->get();

    expect($accounts)->toHaveCount(67)
        ->and($accounts->where('code', '2130')->first()->name_ar)->toBe('رواتب مستحقة')
        ->and($accounts->where('code', '1310')->first()->name_ar)->toBe('مخزون البضائع')
        ->and($accounts->where('code', '3300')->first()->name_ar)->toBe('حساب التسوية الافتتاحية');

    $mappings = AccountMapping::query()->where('business_id', $businessId)->get();

    expect($mappings)->toHaveCount(48)
        ->and($mappings->where('system_role', 'salaries_payable')->first()->gl_account_id)
        ->toBe($accounts->where('code', '2130')->first()->getKey())
        ->and($mappings->where('system_role', 'inventory')->first()->gl_account_id)
        ->toBe($accounts->where('code', '1310')->first()->getKey())
        ->and($mappings->where('system_role', 'opening_balance_equity')->first()->gl_account_id)
        ->toBe($accounts->where('code', '3300')->first()->getKey());

    $periods = AccountingPeriod::query()->where('business_id', $businessId)->orderBy('period_start')->get();

    expect($periods)->toHaveCount(12)
        ->and($periods->first()->fiscal_year)->toBe((string) $year)
        ->and($periods->first()->period_start->toDateString())->toBe($year.'-01-01')
        ->and($periods->last()->period_end->toDateString())->toBe($year.'-12-31')
        ->and($periods->where('status', 'open'))->toHaveCount(12);

    $today = AccountingPeriod::query()->where('business_id', $businessId)
        ->whereDate('period_start', '<=', now()->toDateString())
        ->whereDate('period_end', '>=', now()->toDateString())
        ->first();

    expect($today)->not->toBeNull()
        ->and($today->status)->toBe(AccountingPeriod::STATUS_OPEN);
});
