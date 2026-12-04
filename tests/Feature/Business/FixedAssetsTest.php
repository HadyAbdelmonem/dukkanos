<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\RunDepreciationAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Models\FixedAssetDepreciation;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-09 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * Fixture: a business with a bank (funded with a 5000 capital
 * injection on Dec 3, so paid acquisitions pass the
 * negative-balance policy) and a cashbox, plus a supplier and a
 * cashier scoped to the cashbox.
 *
 * @return array{0: Business, 1: User, 2: CashAccount, 3: CashAccount, 4: Supplier, 5: User}
 */
function fxaBusiness(): array
{
    CarbonImmutable::setTestNow('2026-12-03 12:00:00');

    [$p1] = conversionProduct();
    $business = $p1->business;
    $owner = auth()->user();

    $p1->update(['tax_class' => 'exempt']);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '0.0000',
    ]);
    $bank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'opening_balance' => '0.0000',
    ]);

    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'payment_terms_days' => 30,
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER, cashAccountId: (int) $cashbox->getKey());

    actingAs($owner);

    // Fund the bank so paid acquisitions pass the
    // negative-balance policy.
    $capital = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '3100')
        ->firstOrFail();
    post("/businesses/{$business->getKey()}/owner-transactions", [
        'kind' => 'capital_injection',
        'cash_account_id' => (int) $bank->getKey(),
        'gl_account_id' => (int) $capital->getKey(),
        'amount' => '5000.0000',
        'occurred_at' => '2026-12-03',
    ])->assertRedirect();

    CarbonImmutable::setTestNow('2026-12-09 12:00:00');

    return [$business, $owner, $bank, $cashbox, $supplier, $cashier];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function fxaRegisterPayload(CashAccount $bank, array $overrides = []): array
{
    return array_merge([
        'name' => 'معدة اختبار',
        'category' => 'equipment',
        'acquisition_date' => '2026-01-15',
        'cost' => '1200.0000',
        'salvage_value' => '0.0000',
        'useful_life_months' => 12,
        'payment' => 'cash',
        'cash_account_id' => (int) $bank->getKey(),
        'notes' => null,
    ], $overrides);
}

/** @param array<string, mixed> $overrides */
function fxaRegister(Business $business, CashAccount $bank, array $overrides = []): FixedAsset
{
    post("/businesses/{$business->getKey()}/accounting/fixed-assets", fxaRegisterPayload($bank, $overrides))
        ->assertRedirect();

    return FixedAsset::query()->latest('id')->firstOrFail();
}

function fxaRun(Business $business, string $period): void
{
    post("/businesses/{$business->getKey()}/accounting/fixed-assets/run-depreciation", [
        'period' => $period,
    ])->assertRedirect();
}

/**
 * One journal's lines as [code, debit, credit] triples, in
 * posting order.
 *
 * @return list<array{0: string, 1: string, 2: string}>
 */
function fxaLines(Business $business, string $sourceType, int $sourceId): array
{
    $entry = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', $sourceType)
        ->where('source_id', $sourceId)
        ->firstOrFail();

    /** @var Collection<int, JournalEntryLine> $lines */
    $lines = $entry->lines()->with('account')->orderBy('id')->get();

    return $lines->map(fn ($line): array => [
        (string) $line->account->code,
        (string) $line->base_debit,
        (string) $line->base_credit,
    ])->all();
}

/** @return array<string, mixed> */
function fxaReport(Business $business, string $report, string $from, string $to): array
{
    $query = http_build_query(['from' => $from, 'to' => $to]);

    return getJson("/businesses/{$business->getKey()}/reports/{$report}?{$query}")
        ->assertOk()
        ->json('report');
}

/**
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, mixed>
 */
function fxaRow(array $rows, string $code): array
{
    foreach ($rows as $row) {
        if (str_starts_with((string) ($row['name'] ?? ''), $code.' —')) {
            return $row;
        }
    }

    throw new RuntimeException("No row for account {$code}");
}

/**
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, mixed>
 */
function fxaTotalRow(array $rows, string $label): array
{
    foreach ($rows as $row) {
        if (($row['kind'] ?? '') === 'total' && ($row['name'] ?? '') === $label) {
            return $row;
        }
    }

    throw new RuntimeException("No total row for {$label}");
}

test('registers an asset paid from cash and shows it with book value = cost', function (): void {
    [$business, $owner, $bank] = fxaBusiness();

    $asset = fxaRegister($business, $bank);

    expect($asset->category)->toBe('equipment')
        ->and($asset->status)->toBe(FixedAsset::STATUS_ACTIVE);

    // Dr 1620 / Cr 1120.
    expect(fxaLines($business, 'fixed_asset_acquisition', (int) $asset->getKey()))
        ->toBe([
            ['1620', '1200.0000', '0.0000'],
            ['1120', '0.0000', '1200.0000'],
        ]);

    // The cash ledger sees the outflow.
    $movement = CashAccountMovement::query()->where('cash_account_id', $bank->getKey())->latest('id')->firstOrFail();
    expect($movement->movement_type)->toBe('asset_purchase')
        ->and($movement->signed_amount)->toBe('-1200.0000');

    get("/businesses/{$business->getKey()}/accounting/fixed-assets")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('assets.data', 1)
            ->where('assets.data.0.book_value', '1200.0000'));
});

test('registers an asset on credit against payables', function (): void {
    [$business, $owner, $bank, $cashbox, $supplier] = fxaBusiness();

    $asset = fxaRegister($business, $bank, [
        'payment' => 'credit',
        'supplier_id' => (int) $supplier->getKey(),
        'cash_account_id' => null,
    ]);

    // Dr 1620 / Cr 2110, and no cash movement.
    expect(fxaLines($business, 'fixed_asset_acquisition', (int) $asset->getKey()))
        ->toBe([
            ['1620', '1200.0000', '0.0000'],
            ['2110', '0.0000', '1200.0000'],
        ]);
    expect(CashAccountMovement::query()->where('cash_account_id', $bank->getKey())->where('movement_type', 'asset_purchase')->count())->toBe(0);
});

test('refuses an invalid registration', function (): void {
    [$business, $owner, $bank] = fxaBusiness();
    $url = "/businesses/{$business->getKey()}/accounting/fixed-assets";

    post($url, fxaRegisterPayload($bank, ['cost' => '0']))
        ->assertSessionHasErrors('cost');
    post($url, fxaRegisterPayload($bank, ['useful_life_months' => 0]))
        ->assertSessionHasErrors('useful_life_months');
    post($url, fxaRegisterPayload($bank, ['salvage_value' => '1200.0000']))
        ->assertSessionHasErrors('salvage_value');

    // A foreign cash account: another business's bank.
    [$other] = fxaBusiness();
    actingAs($owner); // fxaBusiness() signs in the other owner
    $foreignBank = CashAccount::query()
        ->where('business_id', $other->getKey())
        ->where('type', CashAccount::TYPE_BANK)
        ->firstOrFail();
    post($url, fxaRegisterPayload($bank, ['cash_account_id' => (int) $foreignBank->getKey()]))
        ->assertSessionHasErrors('cash_account_id');

    expect(FixedAsset::query()->count())->toBe(0);
});

test('depreciates straight-line, with the last month taking the remainder', function (): void {
    [$business, $owner, $bank] = fxaBusiness();

    $twelve = fxaRegister($business, $bank);
    fxaRun($business, '2026-02');
    fxaRun($business, '2026-03');

    expect(FixedAssetDepreciation::query()->where('fixed_asset_id', $twelve->getKey())->orderBy('period')->pluck('amount')->all())
        ->toBe(['100.0000', '100.0000']);

    // 1000 over 3 months: 333.3333 + 333.3333 + 333.3334.
    $three = fxaRegister($business, $bank, [
        'name' => 'أصل ثلاثي',
        'cost' => '1000.0000',
        'useful_life_months' => 3,
    ]);
    fxaRun($business, '2026-02');
    fxaRun($business, '2026-03');
    fxaRun($business, '2026-04');

    expect(FixedAssetDepreciation::query()->where('fixed_asset_id', $three->getKey())->orderBy('period')->pluck('amount')->all())
        ->toBe(['333.3333', '333.3333', '333.3334']);

    // The February journal: Dr 5310 / Cr 1690 (the 1200 asset).
    $feb = FixedAssetDepreciation::query()
        ->where('fixed_asset_id', $twelve->getKey())
        ->where('period', '2026-02')
        ->firstOrFail();
    expect(fxaLines($business, 'fixed_asset_depreciation', (int) $feb->getKey()))
        ->toBe([
            ['5310', '100.0000', '0.0000'],
            ['1690', '0.0000', '100.0000'],
        ]);

    // The three-month asset is fully depreciated after April.
    expect($three->fresh()->status)->toBe(FixedAsset::STATUS_FULLY_DEPRECIATED);
});

test('depreciation starts the month after acquisition', function (): void {
    [$business, $owner, $bank] = fxaBusiness();

    $asset = fxaRegister($business, $bank); // acquired 2026-01-15

    fxaRun($business, '2026-01');

    expect(FixedAssetDepreciation::query()->where('fixed_asset_id', $asset->getKey())->count())->toBe(0);

    fxaRun($business, '2026-02');

    expect(FixedAssetDepreciation::query()->where('fixed_asset_id', $asset->getKey())->count())->toBe(1);
});

test('a second run for the same month posts nothing', function (): void {
    [$business, $owner, $bank] = fxaBusiness();

    $asset = fxaRegister($business, $bank);
    fxaRun($business, '2026-02');
    fxaRun($business, '2026-02');

    expect(FixedAssetDepreciation::query()->where('fixed_asset_id', $asset->getKey())->count())->toBe(1)
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'fixed_asset_depreciation')->count())->toBe(1);
});

test('refuses a future or malformed depreciation period', function (): void {
    [$business] = fxaBusiness();
    $url = "/businesses/{$business->getKey()}/accounting/fixed-assets/run-depreciation";

    post($url, ['period' => '2027-01'])->assertSessionHasErrors('period');
    post($url, ['period' => '2026-13'])->assertSessionHasErrors('period');
    post($url, ['period' => '2026-2'])->assertSessionHasErrors('period');

    expect(FixedAssetDepreciation::query()->count())->toBe(0);
});

test('disposes of an asset at a loss', function (): void {
    [$business, $owner, $bank] = fxaBusiness();

    $asset = fxaRegister($business, $bank);
    fxaRun($business, '2026-02');
    fxaRun($business, '2026-03');
    fxaRun($business, '2026-04'); // depreciated 300, book 900

    post("/businesses/{$business->getKey()}/accounting/fixed-assets/{$asset->getKey()}/dispose", [
        'disposal_date' => '2026-05-10',
        'sale_amount' => '700.0000',
        'cash_account_id' => (int) $bank->getKey(),
    ])->assertRedirect();

    $asset = $asset->fresh();
    expect($asset->status)->toBe(FixedAsset::STATUS_DISPOSED)
        ->and($asset->disposal_sale_amount)->toBe('700.0000');

    // Dr 1690 300 + Dr 1120 700 + Dr 5320 200 / Cr 1620 1200.
    expect(fxaLines($business, 'fixed_asset_disposal', (int) $asset->getKey()))
        ->toBe([
            ['1690', '300.0000', '0.0000'],
            ['1120', '700.0000', '0.0000'],
            ['5320', '200.0000', '0.0000'],
            ['1620', '0.0000', '1200.0000'],
        ]);

    $movement = CashAccountMovement::query()->where('cash_account_id', $bank->getKey())->latest('id')->firstOrFail();
    expect($movement->movement_type)->toBe('asset_disposal')
        ->and($movement->signed_amount)->toBe('700.0000');
});

test('disposes of an asset at a gain', function (): void {
    [$business, $owner, $bank] = fxaBusiness();

    $asset = fxaRegister($business, $bank);
    foreach (['2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07'] as $period) {
        fxaRun($business, $period); // depreciated 600, book 600
    }

    post("/businesses/{$business->getKey()}/accounting/fixed-assets/{$asset->getKey()}/dispose", [
        'disposal_date' => '2026-08-05',
        'sale_amount' => '900.0000',
        'cash_account_id' => (int) $bank->getKey(),
    ])->assertRedirect();

    // Dr 1690 600 + Dr 1120 900 / Cr 1620 1200 + Cr 4500 300.
    expect(fxaLines($business, 'fixed_asset_disposal', (int) $asset->getKey()))
        ->toBe([
            ['1690', '600.0000', '0.0000'],
            ['1120', '900.0000', '0.0000'],
            ['1620', '0.0000', '1200.0000'],
            ['4500', '0.0000', '300.0000'],
        ]);
});

test('disposal refuses a disposed asset and a date before acquisition', function (): void {
    [$business, $owner, $bank] = fxaBusiness();

    $asset = fxaRegister($business, $bank);
    $url = "/businesses/{$business->getKey()}/accounting/fixed-assets/{$asset->getKey()}/dispose";

    post($url, [
        'disposal_date' => '2026-01-01',
        'sale_amount' => '0',
    ])->assertSessionHasErrors('disposal_date');

    post($url, [
        'disposal_date' => '2026-05-10',
        'sale_amount' => '0',
    ])->assertRedirect();

    post($url, [
        'disposal_date' => '2026-05-11',
        'sale_amount' => '0',
    ])->assertSessionHasErrors('asset');

    expect(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'fixed_asset_disposal')->count())->toBe(1);
});

test('the balance sheet shows the asset and its contra-asset', function (): void {
    [$business, $owner, $bank] = fxaBusiness();

    // Journals carry created_at = the posting time (nothing sets
    // it explicitly), so the acquisition is registered "on" Jan 15
    // and the February depreciation is run "on" Mar 1 — the BS
    // is then read as of Mar 31.
    CarbonImmutable::setTestNow('2026-01-15 12:00:00');
    fxaRegister($business, $bank);

    CarbonImmutable::setTestNow('2026-03-01 12:00:00');
    fxaRun($business, '2026-02');

    CarbonImmutable::setTestNow('2026-04-01 12:00:00');
    $rows = fxaReport($business, 'balance_sheet', '2026-01-01', '2026-03-31')['rows'];

    expect(fxaRow($rows, '1620')['amount'])->toBe('1200.0000')
        ->and(fxaRow($rows, '1690')['amount'])->toBe('-100.0000');
});

test('a cash-paid acquisition lands in investing cash flow', function (): void {
    [$business, $owner, $bank] = fxaBusiness();

    CarbonImmutable::setTestNow('2026-01-15 12:00:00');
    fxaRegister($business, $bank); // Jan 15, paid from the bank

    CarbonImmutable::setTestNow('2026-02-01 12:00:00');
    $rows = fxaReport($business, 'cash_flow', '2026-01-01', '2026-01-31')['rows'];

    expect(fxaTotalRow($rows, 'أنشطة الاستثمار')['amount'])->toBe('-1200.0000');
});

test('depreciation for a closed period is refused', function (): void {
    [$business, $owner, $bank] = fxaBusiness();

    fxaRegister($business, $bank);

    $period = AccountingPeriod::query()
        ->where('business_id', $business->getKey())
        ->whereDate('period_start', '2026-02-01')
        ->firstOrFail();

    patch("/businesses/{$business->getKey()}/accounting/periods/{$period->getKey()}/close")
        ->assertRedirect();

    expect(fn () => app(RunDepreciationAction::class)($business, '2026-02', $owner))
        ->toThrow(ValidationException::class);

    expect(FixedAssetDepreciation::query()->count())->toBe(0);
});

test('a cashier cannot view or manage fixed assets', function (): void {
    [$business, $owner, $bank, $cashbox, $supplier, $cashier] = fxaBusiness();

    actingAs($cashier);

    get("/businesses/{$business->getKey()}/accounting/fixed-assets")->assertForbidden();
    post("/businesses/{$business->getKey()}/accounting/fixed-assets", fxaRegisterPayload($bank))
        ->assertForbidden();
    post("/businesses/{$business->getKey()}/accounting/fixed-assets/run-depreciation", ['period' => '2026-02'])
        ->assertForbidden();

    $asset = FixedAsset::query()->latest('id')->first();
    expect($asset)->toBeNull();
});

test('the monthly command depreciates the previous month', function (): void {
    [$business, $owner, $bank] = fxaBusiness();

    fxaRegister($business, $bank); // acquired 2026-01-15

    CarbonImmutable::setTestNow('2026-03-01 12:00:00');

    artisan('assets:depreciate')->assertExitCode(0);

    expect(FixedAssetDepreciation::query()->where('period', '2026-02')->count())->toBe(1);
});
