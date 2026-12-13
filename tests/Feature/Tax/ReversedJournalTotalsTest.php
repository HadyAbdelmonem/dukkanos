<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\CreateManualJournalAction;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\ReverseJournalEntryAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Tax\Services\StampDutyService;
use App\Modules\Tax\Services\VatReturnService;
use App\Modules\Tax\Services\WithholdingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User} */
function rjtBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    actingAs($owner);
    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner];
}

/**
 * Posts a manual journal against a system role and then reverses it, so
 * the account's true movement over the period is zero.
 */
function rjtPostAndReverse(Business $business, User $owner, string $role, string $side, string $amount): void
{
    $account = AccountMappingResolver::accountFor($business, $role);
    $cash = AccountMappingResolver::accountFor($business, 'cashbox');

    $lines = $side === 'credit'
        ? [
            ['gl_account_id' => (int) $cash->getKey(), 'debit' => $amount, 'credit' => '0'],
            ['gl_account_id' => (int) $account->getKey(), 'debit' => '0', 'credit' => $amount],
        ]
        : [
            ['gl_account_id' => (int) $account->getKey(), 'debit' => $amount, 'credit' => '0'],
            ['gl_account_id' => (int) $cash->getKey(), 'debit' => '0', 'credit' => $amount],
        ];

    $at = CarbonImmutable::parse('2026-12-02 12:00:00');
    $original = app(CreateManualJournalAction::class)(
        $business, $at, (string) $business->base_currency, '1', null, $lines, $owner,
    );

    CarbonImmutable::setTestNow('2026-12-05 12:00:00');
    app(ReverseJournalEntryAction::class)($original, CarbonImmutable::now(), $owner);
    CarbonImmutable::setTestNow('2026-12-06 12:00:00');
}

test('the VAT GL cross-check nets a reversed manual journal to zero', function (string $amount): void {
    [$business, $owner] = rjtBusiness();
    rjtPostAndReverse($business, $owner, 'vat_output', 'credit', $amount);

    $report = app(VatReturnService::class)->compute(
        $business,
        CarbonImmutable::parse('2026-12-01'),
        CarbonImmutable::parse('2027-01-01'),
    );

    expect($report['gl']['output'])->toBe('0.0000');
})->with(['50.00', '120.50', '7.25', '1000.00', '3.75']);

test('the withholding payable balance nets a reversed manual journal to zero', function (string $amount): void {
    [$business, $owner] = rjtBusiness();
    rjtPostAndReverse($business, $owner, 'withholding_tax_payable', 'credit', $amount);

    expect(app(WithholdingService::class)->payableBalance($business)->toScale(4)->__toString())->toBe('0.0000');
})->with(['30.00', '99.99', '1.50', '250.00', '12.34']);

test('the stamp duty payable balance nets a reversed manual journal to zero', function (string $amount): void {
    [$business, $owner] = rjtBusiness();
    rjtPostAndReverse($business, $owner, 'stamp_duty_payable', 'credit', $amount);

    expect(app(StampDutyService::class)->payableBalance($business)->toScale(4)->__toString())->toBe('0.0000');
})->with(['30.00', '99.99', '1.50', '250.00', '12.34']);
