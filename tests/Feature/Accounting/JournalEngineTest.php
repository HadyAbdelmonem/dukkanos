<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\CloseAccountingPeriodAction;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: array{1110: int, 4100: int, 5200: int, 1210: int, 2110: int}} */
function journalBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $accounts = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->whereIn('code', ['1110', '4100', '5200', '1210', '2110'])
        ->pluck('id', 'code')
        ->all();

    return [$business, $owner, $accounts];
}

/**
 * @param  array{1110: int, 4100: int, 5200: int, 1210: int, 2110: int}  $accounts
 * @return array<int, array{gl_account_id: int, debit: string, credit: string}>
 */
function cashSaleLines(array $accounts): array
{
    return [
        ['gl_account_id' => $accounts['1110'], 'debit' => '100.0000', 'credit' => '0'],
        ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => '100.0000'],
    ];
}

/** @param array<int, array{gl_account_id: int, debit: string, credit: string, party_id?: int|null, party_type?: string|null}> $lines */
function postEntry(
    Business $business,
    User $owner,
    array $lines,
    string $sourceType = 'test',
    int $sourceId = 1,
    string $currency = 'EGP',
    string $rate = '1',
    ?CarbonImmutable $at = null,
    ?int $branchId = null,
): JournalEntry {
    return app(PostingService::class)->post(
        $business, $sourceType, $sourceId, 'DOC-1', $currency, $rate,
        $at ?? CarbonImmutable::create(2026, 3, 10, 12, 0, 0, 'Africa/Cairo'),
        $lines, $branchId, $owner,
    );
}

it('posts a balanced entry with the right base amounts and audit', function () {
    [$business, $owner, $accounts] = journalBusiness();

    $entry = postEntry($business, $owner, cashSaleLines($accounts));

    expect($entry->status)->toBe('posted')
        ->and($entry->period->period_start->toDateString())->toBe('2026-03-01')
        ->and($entry->lines)->toHaveCount(2)
        ->and($entry->lines->firstWhere('gl_account_id', $accounts['1110'])->base_debit)->toBe('100.0000')
        ->and($entry->lines->firstWhere('gl_account_id', $accounts['4100'])->base_credit)->toBe('100.0000')
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.journal_posted')->count())->toBe(1);
});

it('refuses an unbalanced entry and leaves no journal row', function () {
    [$business, $owner, $accounts] = journalBusiness();

    expect(fn () => postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '100.0000', 'credit' => '0'],
        ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => '99.0000'],
    ]))->toThrow(ValidationException::class);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses a zero-only line, a both-sides line, a negative amount and a single line', function () {
    [$business, $owner, $accounts] = journalBusiness();

    // Zero-only line.
    expect(fn () => postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '0', 'credit' => '0'],
        ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => '100.0000'],
    ]))->toThrow(ValidationException::class);

    // Both sides set.
    expect(fn () => postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '100.0000', 'credit' => '5.0000'],
        ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => '100.0000'],
    ], sourceId: 2))->toThrow(ValidationException::class);

    // Negative amount.
    expect(fn () => postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '-100.0000', 'credit' => '0'],
        ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => '100.0000'],
    ], sourceId: 3))->toThrow(ValidationException::class);

    // A single line.
    expect(fn () => postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '100.0000', 'credit' => '0'],
    ], sourceId: 4))->toThrow(ValidationException::class);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses an inactive account and a foreign business account', function () {
    [$business, $owner, $accounts] = journalBusiness();

    $inactive = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '5200')->firstOrFail();
    $inactive->update(['is_active' => false]);

    expect(fn () => postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '100.0000', 'credit' => '0'],
        ['gl_account_id' => $inactive->getKey(), 'debit' => '0', 'credit' => '100.0000'],
    ]))->toThrow(ValidationException::class);

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    app(SeedDefaultChartOfAccountsAction::class)($other, $otherOwner);
    $foreign = ChartOfAccount::query()->where('business_id', $other->getKey())->where('code', '5200')->firstOrFail();

    expect(fn () => postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '100.0000', 'credit' => '0'],
        ['gl_account_id' => $foreign->getKey(), 'debit' => '0', 'credit' => '100.0000'],
    ], sourceId: 2))->toThrow(ValidationException::class);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses a closed period and a date with no period', function () {
    [$business, $owner, $accounts] = journalBusiness();

    $march = AccountingPeriod::query()
        ->where('business_id', $business->getKey())
        ->whereDate('period_start', '2026-03-01')
        ->firstOrFail();
    app(CloseAccountingPeriodAction::class)($march, $owner);

    expect(fn () => postEntry($business, $owner, cashSaleLines($accounts)))
        ->toThrow(ValidationException::class);

    // A date in 2030 has no period at all.
    expect(fn () => postEntry($business, $owner, cashSaleLines($accounts), sourceId: 2,
        at: CarbonImmutable::create(2030, 5, 15, 12, 0, 0, 'Africa/Cairo')))
        ->toThrow(ValidationException::class);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses a foreign branch and a half-filled party pair', function () {
    [$business, $owner, $accounts] = journalBusiness();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    $foreignBranch = createBranch(['business_id' => $other->getKey()]);

    expect(fn () => postEntry($business, $owner, cashSaleLines($accounts), branchId: $foreignBranch->getKey()))
        ->toThrow(ValidationException::class);

    expect(fn () => postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '100.0000', 'credit' => '0', 'party_id' => 5],
        ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => '100.0000'],
    ], sourceId: 2))->toThrow(ValidationException::class);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('returns the original entry on a repeat posting and conflicts on a changed payload', function () {
    [$business, $owner, $accounts] = journalBusiness();

    $first = postEntry($business, $owner, cashSaleLines($accounts));
    $second = postEntry($business, $owner, cashSaleLines($accounts));

    expect($second->getKey())->toBe($first->getKey())
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.journal_posted')->count())->toBe(1);

    // Same source, different amount → conflict.
    expect(fn () => postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '150.0000', 'credit' => '0'],
        ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => '150.0000'],
    ]))->toThrow(ValidationException::class);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('balances an FX entry in base currency at the given rate', function () {
    [$business, $owner, $accounts] = journalBusiness();

    // USD 100 at rate 48.25 → base 4825.0000.
    $entry = postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '100.0000', 'credit' => '0'],
        ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => '100.0000'],
    ], currency: 'USD', rate: '48.25');

    expect($entry->lines->firstWhere('gl_account_id', $accounts['1110'])->base_debit)->toBe('4825.0000')
        ->and($entry->lines->firstWhere('gl_account_id', $accounts['4100'])->base_credit)->toBe('4825.0000');
});

it('balances fractional allocations with odd cents exactly', function () {
    [$business, $owner, $accounts] = journalBusiness();

    // A 100.005 total split into three odd-cent
    // lines: 33.335 + 33.335 + 33.335 = 100.005.
    $entry = postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '33.3350', 'credit' => '0'],
        ['gl_account_id' => $accounts['1210'], 'debit' => '33.3350', 'credit' => '0'],
        ['gl_account_id' => $accounts['2110'], 'debit' => '33.3350', 'credit' => '0'],
        ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => '100.0050'],
    ]);

    $debits = $entry->lines->reduce(
        fn (BigDecimal $carry, $line) => $carry->plus(BigDecimal::of($line->base_debit)),
        BigDecimal::zero(),
    );
    $credits = $entry->lines->reduce(
        fn (BigDecimal $carry, $line) => $carry->plus(BigDecimal::of($line->base_credit)),
        BigDecimal::zero(),
    );

    expect((string) $debits)->toBe('100.0050')
        ->and((string) $credits)->toBe('100.0050');
});

it('refuses a rounding difference instead of absorbing it', function () {
    [$business, $owner, $accounts] = journalBusiness();

    // USD 10.00 at rate 48.255: debit base
    // 482.5500, credit 10.001 × 48.255 = 482.5983
    // — the rounded base sums differ, so the
    // posting is refused rather than forced.
    expect(fn () => postEntry($business, $owner, [
        ['gl_account_id' => $accounts['1110'], 'debit' => '10.0000', 'credit' => '0'],
        ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => '10.0010'],
    ], currency: 'USD', rate: '48.255'))->toThrow(ValidationException::class);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});
