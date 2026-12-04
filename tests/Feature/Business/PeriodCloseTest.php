<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\CloseAccountingPeriodAction;
use App\Modules\Accounting\Actions\CloseFiscalYearAction;
use App\Modules\Accounting\Actions\CreateManualJournalAction;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\ReverseJournalEntryAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Expense;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-31 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * Fixture: fiscal year 2026 (12 monthly periods),
 * a June cash sale (Dr 1110 / Cr 4100, 1000) and
 * a June rent accrual (Dr 5210 / Cr 2120, 400) —
 * net income 600. Test-now is pinned to Dec 31,
 * so every journal lands inside December's
 * created_at window (D9).
 *
 * @return array{0: Business, 1: User, 2: User, 3: JournalEntry, 4: JournalEntry}
 */
function pclSetup(bool $withRevenue = true): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $cashbox = pclAccount($business, '1110');
    $sales = pclAccount($business, '4100');
    $rent = pclAccount($business, '5210');
    $payables = pclAccount($business, '2120');

    $sale = null;
    if ($withRevenue) {
        $sale = app(CreateManualJournalAction::class)(
            $business,
            CarbonImmutable::create(2026, 6, 15, 12, 0, 0, 'Africa/Cairo'),
            (string) $business->base_currency,
            '1',
            null,
            [
                ['gl_account_id' => (int) $cashbox->getKey(), 'debit' => '1000.0000', 'credit' => '0.0000'],
                ['gl_account_id' => (int) $sales->getKey(), 'debit' => '0.0000', 'credit' => '1000.0000'],
            ],
            $owner,
        );
    }

    $expense = app(CreateManualJournalAction::class)(
        $business,
        CarbonImmutable::create(2026, 6, 20, 12, 0, 0, 'Africa/Cairo'),
        (string) $business->base_currency,
        '1',
        null,
        [
            ['gl_account_id' => (int) $rent->getKey(), 'debit' => '400.0000', 'credit' => '0.0000'],
            ['gl_account_id' => (int) $payables->getKey(), 'debit' => '0.0000', 'credit' => '400.0000'],
        ],
        $owner,
    );

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');

    return [$business, $owner, $cashier, $sale, $expense];
}

function pclAccount(Business $business, string $code): ChartOfAccount
{
    return ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

function pclPeriod(Business $business, string $start): AccountingPeriod
{
    return AccountingPeriod::query()
        ->where('business_id', $business->getKey())
        ->whereDate('period_start', $start)
        ->firstOrFail();
}

/** Close January through November, leaving December open. */
function pclCloseJanToNov(Business $business, User $owner): void
{
    foreach (AccountingPeriod::query()->where('business_id', $business->getKey())->orderBy('period_start')->get() as $period) {
        if ($period->period_start->toDateString() === '2026-12-01') {
            continue;
        }
        app(CloseAccountingPeriodAction::class)($period, $owner);
    }
}

function pclPeriodsUrl(int $businessId): string
{
    return "/businesses/{$businessId}/accounting/periods";
}

/** Type-signed closing net of one account (F11.1 D9), exact. */
function pclClosingNet(Business $business, string $code): string
{
    $account = pclAccount($business, $code);

    $debit = BigDecimal::of((string) JournalEntryLine::query()
        ->where('gl_account_id', $account->getKey())
        ->whereHas('entry', fn ($q) => $q->where('business_id', $business->getKey())->where('status', JournalEntry::STATUS_POSTED))
        ->sum('base_debit'));
    $credit = BigDecimal::of((string) JournalEntryLine::query()
        ->where('gl_account_id', $account->getKey())
        ->whereHas('entry', fn ($q) => $q->where('business_id', $business->getKey())->where('status', JournalEntry::STATUS_POSTED))
        ->sum('base_credit'));

    // Revenue, liabilities and equity are
    // credit-positive; assets and expenses are
    // debit-positive (F11.1 D9).
    $net = in_array($account->account_type, [ChartOfAccount::TYPE_REVENUE, ChartOfAccount::TYPE_LIABILITY, ChartOfAccount::TYPE_EQUITY], true)
        ? $credit->minus($debit)
        : $debit->minus($credit);

    return (string) $net->toScale(4);
}

/**
 * Find a balance-sheet row by its exact label.
 *
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, mixed>
 */
function pclBsRow(array $rows, string $name): array
{
    foreach ($rows as $row) {
        if (($row['name'] ?? null) === $name) {
            return $row;
        }
    }

    throw new RuntimeException("Balance-sheet row '{$name}' not found.");
}

/**
 * Find a balance-sheet account row by its GL code
 * prefix (`3400 — …`).
 *
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, mixed>
 */
function pclBsRowByCode(array $rows, string $code): array
{
    foreach ($rows as $row) {
        if (str_starts_with((string) ($row['name'] ?? ''), $code.' —')) {
            return $row;
        }
    }

    throw new RuntimeException("Balance-sheet row for code '{$code}' not found.");
}

test('closes a period and refuses postings dated in it, while open months still post', function (): void {
    [$business, $owner] = pclSetup();
    actingAs($owner);

    $june = pclPeriod($business, '2026-06-01');
    patch(pclPeriodsUrl($business->getKey()).'/'.$june->getKey().'/close')->assertRedirect();
    expect($june->fresh()->status)->toBe('closed');

    $cashbox = pclAccount($business, '1110');
    $sales = pclAccount($business, '4100');

    expect(fn () => app(CreateManualJournalAction::class)(
        $business,
        CarbonImmutable::create(2026, 6, 15, 12, 0, 0, 'Africa/Cairo'),
        'EGP', '1', null,
        [
            ['gl_account_id' => (int) $cashbox->getKey(), 'debit' => '10.0000', 'credit' => '0.0000'],
            ['gl_account_id' => (int) $sales->getKey(), 'debit' => '0.0000', 'credit' => '10.0000'],
        ],
        $owner,
    ))->toThrow(ValidationException::class);

    // The same journal dated in open July posts.
    $july = app(CreateManualJournalAction::class)(
        $business,
        CarbonImmutable::create(2026, 7, 15, 12, 0, 0, 'Africa/Cairo'),
        'EGP', '1', null,
        [
            ['gl_account_id' => (int) $cashbox->getKey(), 'debit' => '10.0000', 'credit' => '0.0000'],
            ['gl_account_id' => (int) $sales->getKey(), 'debit' => '0.0000', 'credit' => '10.0000'],
        ],
        $owner,
    );

    expect($july->period_id)->toBe(pclPeriod($business, '2026-07-01')->getKey());
});

test('refuses a backdated expense into a closed month', function (): void {
    [$business, $owner] = pclSetup();
    actingAs($owner);

    $june = pclPeriod($business, '2026-06-01');
    patch(pclPeriodsUrl($business->getKey()).'/'.$june->getKey().'/close')->assertRedirect();

    post("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => pclAccount($business, '5210')->getKey(),
        'total_amount' => '50.0000',
        'incurred_at' => '2026-06-10',
    ])->assertSessionHasErrors('period');

    expect(Expense::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

test('reversal of a closed-period entry dated today is allowed, dated in the closed month is refused', function (): void {
    [$business, $owner, $cashier, $sale, $expense] = pclSetup();
    actingAs($owner);

    $june = pclPeriod($business, '2026-06-01');
    patch(pclPeriodsUrl($business->getKey()).'/'.$june->getKey().'/close')->assertRedirect();

    // Dated today (open December): allowed — the
    // reversal is a new posting in an open period.
    $reversal = app(ReverseJournalEntryAction::class)(
        $sale,
        CarbonImmutable::create(2026, 12, 31, 12, 0, 0, 'Africa/Cairo'),
        $owner,
    );

    expect($reversal->status)->toBe(JournalEntry::STATUS_POSTED)
        ->and($sale->fresh()->status)->toBe(JournalEntry::STATUS_REVERSED);

    // Dated inside the closed month: refused.
    expect(fn () => app(ReverseJournalEntryAction::class)(
        $expense,
        CarbonImmutable::create(2026, 6, 25, 12, 0, 0, 'Africa/Cairo'),
        $owner,
    ))->toThrow(ValidationException::class);
});

test('reopen requires a reason, audits it, and forbids a cashier', function (): void {
    [$business, $owner, $cashier] = pclSetup();
    actingAs($owner);

    $june = pclPeriod($business, '2026-06-01');
    patch(pclPeriodsUrl($business->getKey()).'/'.$june->getKey().'/close')->assertRedirect();

    patch(pclPeriodsUrl($business->getKey()).'/'.$june->getKey().'/reopen')
        ->assertSessionHasErrors('reason');
    expect($june->fresh()->status)->toBe('closed');

    patch(pclPeriodsUrl($business->getKey()).'/'.$june->getKey().'/reopen', ['reason' => 'June close was a mistake'])
        ->assertRedirect();
    expect($june->fresh()->status)->toBe('open');

    $audit = AuditLog::query()
        ->where('business_id', $business->getKey())
        ->where('action', 'accounting.period_reopened')
        ->firstOrFail();

    expect($audit->changes['reason'] ?? null)->toBe('June close was a mistake');

    actingAs($cashier);
    patch(pclPeriodsUrl($business->getKey()).'/'.$june->getKey().'/close')->assertForbidden();
    patch(pclPeriodsUrl($business->getKey()).'/'.$june->getKey().'/reopen', ['reason' => 'needs review'])->assertForbidden();
});

test('posts year-end closing entries and closes December', function (): void {
    [$business, $owner] = pclSetup();
    actingAs($owner);

    pclCloseJanToNov($business, $owner);
    $december = pclPeriod($business, '2026-12-01');

    post(pclPeriodsUrl($business->getKey()).'/'.$december->getKey().'/year-end-close')
        ->assertRedirect();

    $entries = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'year_end_closing')
        ->get();

    expect($entries)->toHaveCount(1)
        ->and($entries->first()->document_number)->toBe('YEC-0001')
        ->and($entries->first()->status)->toBe(JournalEntry::STATUS_POSTED)
        ->and($december->fresh()->status)->toBe('closed');

    // Every P&L account closes to zero; retained
    // earnings carries the 600 net income.
    expect(pclClosingNet($business, '4100'))->toBe('0.0000')
        ->and(pclClosingNet($business, '5210'))->toBe('0.0000')
        ->and(pclClosingNet($business, '3400'))->toBe('600.0000')
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.year_end_closed')->count())->toBe(1);

    $lines = $entries->first()->lines()->with('account')->get();
    expect($lines)->toHaveCount(3)
        ->and($lines->where('account.code', '4100')->first()->debit)->toBe('1000.0000')
        ->and($lines->where('account.code', '5210')->first()->credit)->toBe('400.0000')
        ->and($lines->where('account.code', '3400')->first()->credit)->toBe('600.0000');
});

test('refuses a second year-end close — no duplicate on retry', function (): void {
    [$business, $owner] = pclSetup();
    actingAs($owner);

    pclCloseJanToNov($business, $owner);
    $december = pclPeriod($business, '2026-12-01');

    post(pclPeriodsUrl($business->getKey()).'/'.$december->getKey().'/year-end-close')->assertRedirect();

    // December is closed now, so a plain retry is
    // refused at the period check…
    post(pclPeriodsUrl($business->getKey()).'/'.$december->getKey().'/year-end-close')
        ->assertSessionHasErrors('period');

    // …and even after reopening December (with a
    // reason), the duplicate guard refuses it —
    // asserted on the action level, with the exact
    // message, so the test can tell it apart from
    // the nothing-to-close refusal (which uses the
    // same session key).
    patch(pclPeriodsUrl($business->getKey()).'/'.$december->getKey().'/reopen', ['reason' => 'recheck'])
        ->assertRedirect();

    $thrown = null;
    try {
        app(CloseFiscalYearAction::class)($business, $december->fresh(), $owner);
    } catch (ValidationException $e) {
        $thrown = $e;
    }

    expect($thrown)->not->toBeNull();

    if ($thrown !== null) {
        expect($thrown->errors()['fiscal_year'][0] ?? null)->toBe(trans('accounting.year_end_already_closed'));
    }

    expect(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'year_end_closing')->count())->toBe(1)
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'year_end_closing')->first()->document_number)->toBe('YEC-0001');
});

test('refuses year-end close with an open earlier month, a closed December, or nothing to close', function (): void {
    [$business, $owner] = pclSetup();
    actingAs($owner);

    $december = pclPeriod($business, '2026-12-01');

    // November is still open.
    post(pclPeriodsUrl($business->getKey()).'/'.$december->getKey().'/year-end-close')
        ->assertSessionHasErrors('fiscal_year');

    // December closed by hand first.
    pclCloseJanToNov($business, $owner);
    patch(pclPeriodsUrl($business->getKey()).'/'.$december->getKey().'/close')->assertRedirect();
    post(pclPeriodsUrl($business->getKey()).'/'.$december->getKey().'/year-end-close')
        ->assertSessionHasErrors('period');

    // A year with no P&L balances at all.
    $owner2 = actingAsOwner();
    $business2 = createBusinessFor($owner2);
    app(SeedDefaultChartOfAccountsAction::class)($business2, $owner2);
    app(SeedDefaultAccountMappingsAction::class)($business2, $owner2);
    app(GenerateFiscalYearPeriodsAction::class)($business2, 2026, $owner2);
    actingAs($owner2);
    pclCloseJanToNov($business2, $owner2);
    $december2 = pclPeriod($business2, '2026-12-01');
    post(pclPeriodsUrl($business2->getKey()).'/'.$december2->getKey().'/year-end-close')
        ->assertSessionHasErrors('fiscal_year');

    expect(JournalEntry::query()->where('source_type', 'year_end_closing')->count())->toBe(0);
});

test('records a loss year as a debit to retained earnings', function (): void {
    [$business, $owner] = pclSetup(false);
    actingAs($owner);

    pclCloseJanToNov($business, $owner);
    $december = pclPeriod($business, '2026-12-01');

    post(pclPeriodsUrl($business->getKey()).'/'.$december->getKey().'/year-end-close')->assertRedirect();

    $entry = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'year_end_closing')
        ->firstOrFail();
    $lines = $entry->lines()->with('account')->get();

    expect($lines)->toHaveCount(2)
        ->and($lines->where('account.code', '5210')->first()->credit)->toBe('400.0000')
        ->and($lines->where('account.code', '3400')->first()->debit)->toBe('400.0000')
        ->and(pclClosingNet($business, '3400'))->toBe('-400.0000');
});

test('balance sheet still balances after the year-end close, with net income moved to retained earnings', function (): void {
    [$business, $owner] = pclSetup();
    actingAs($owner);

    pclCloseJanToNov($business, $owner);
    $december = pclPeriod($business, '2026-12-01');
    post(pclPeriodsUrl($business->getKey()).'/'.$december->getKey().'/year-end-close')->assertRedirect();

    $report = getJson("/businesses/{$business->getKey()}/reports/balance_sheet?from=2026-01-01&to=2026-12-31")
        ->assertOk()
        ->json('report');

    /** @var list<array<string, mixed>> $rows */
    $rows = $report['rows'];

    // Assets 1000 (cashbox) = liabilities 400
    // (expense payables) + equity 600 (retained
    // earnings); the cumulative net-income row is
    // zero now that the year is closed.
    expect(pclBsRow($rows, 'صافي الربح (تراكمي)')['amount'] ?? null)->toBe('0.0000')
        ->and(pclBsRowByCode($rows, '3400')['amount'] ?? null)->toBe('600.0000')
        ->and(pclBsRow($rows, 'إجمالي الأصول')['amount'] ?? null)->toBe('1000.0000')
        ->and(pclBsRow($rows, 'إجمالي الالتزامات')['amount'] ?? null)->toBe('400.0000')
        ->and(pclBsRow($rows, 'إجمالي حقوق الملكية')['amount'] ?? null)->toBe('600.0000');
});

test('forbids a cashier from running the year-end close', function (): void {
    [$business, $owner, $cashier] = pclSetup();

    pclCloseJanToNov($business, $owner);
    $december = pclPeriod($business, '2026-12-01');

    actingAs($cashier);
    post(pclPeriodsUrl($business->getKey()).'/'.$december->getKey().'/year-end-close')->assertForbidden();

    expect(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'year_end_closing')->count())->toBe(0);
});
