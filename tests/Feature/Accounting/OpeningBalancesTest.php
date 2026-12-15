<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\CloseAccountingPeriodAction;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\PostOpeningBalancesAction;
use App\Modules\Accounting\Actions\ReverseJournalEntryAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function openingBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner];
}

function openingUrl(int $businessId): string
{
    return "/businesses/{$businessId}/accounting/opening-balances";
}

/** @return array<string, string> */
function openingBalances(): array
{
    return [
        'cash' => '10000.0000',
        'bank' => '50000.0000',
        'e_wallet' => '2000.0000',
        'receivables' => '15000.0000',
        'inventory' => '80000.0000',
        'payables' => '30000.0000',
    ];
}

/**
 * @param  array<string, string>  $balances
 * @param  array<int, array{gl_account_id: int, side: string, amount: string}>  $otherLines
 */
function postOpening(
    Business $business,
    User $owner,
    array $balances,
    array $otherLines = [],
    ?CarbonImmutable $at = null,
): JournalEntry {
    return app(PostOpeningBalancesAction::class)(
        $business,
        $at ?? CarbonImmutable::create(2026, 3, 10, 12, 0, 0, 'Africa/Cairo'),
        $balances,
        $otherLines,
        $owner,
    );
}

/** @return array{0: string, 1: string} */
function entryTotals(JournalEntry $entry): array
{
    $debits = $entry->lines->reduce(
        fn (BigDecimal $carry, $line) => $carry->plus(BigDecimal::of($line->base_debit)),
        BigDecimal::zero(),
    );
    $credits = $entry->lines->reduce(
        fn (BigDecimal $carry, $line) => $carry->plus(BigDecimal::of($line->base_credit)),
        BigDecimal::zero(),
    );

    return [(string) $debits, (string) $credits];
}

it('posts one balanced opening entry with the equity plug', function () {
    [$business, $owner] = openingBusiness();
    actingAs($owner);

    $response = post(openingUrl($business->getKey()), [
        'posted_at' => '2026-03-10',
        'balances' => openingBalances(),
    ]);

    $response->assertRedirect();

    $entry = JournalEntry::query()->where('business_id', $business->getKey())->firstOrFail();

    // Debits 157000, credits 30000 → the plug
    // credits 127000 to Opening Balance Equity.
    expect($entry->document_number)->toBe('OB-0001')
        ->and($entry->source_type)->toBe('opening_balances')
        ->and($entry->lines)->toHaveCount(7)
        ->and(entryTotals($entry))->toBe(['157000.0000', '157000.0000']);

    $equity = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '3300')->firstOrFail();
    $equityLine = $entry->lines->firstWhere('gl_account_id', $equity->getKey());

    expect($equityLine->credit)->toBe('127000.0000')
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.journal_posted')->count())->toBe(1);
});

it('plugs the equity on the debit side when credits exceed debits', function () {
    [$business, $owner] = openingBusiness();

    $entry = postOpening($business, $owner, [
        'cash' => '5000.0000',
        'payables' => '20000.0000',
    ]);

    $equity = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '3300')->firstOrFail();
    $equityLine = $entry->lines->firstWhere('gl_account_id', $equity->getKey());

    expect($entry->lines)->toHaveCount(3)
        ->and($equityLine->debit)->toBe('15000.0000')
        ->and(entryTotals($entry))->toBe(['20000.0000', '20000.0000']);
});

it('posts other lines on the accounts the user picks', function () {
    [$business, $owner] = openingBusiness();

    $custody = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1421')->firstOrFail();

    $entry = postOpening($business, $owner, ['cash' => '1000.0000'], [
        ['gl_account_id' => $custody->getKey(), 'side' => 'debit', 'amount' => '500.0000'],
    ]);

    expect($entry->lines)->toHaveCount(3)
        ->and(entryTotals($entry))->toBe(['1500.0000', '1500.0000']);
});

it('refuses all-zero balances', function () {
    [$business, $owner] = openingBusiness();
    actingAs($owner);

    post(openingUrl($business->getKey()), [
        'posted_at' => '2026-03-10',
        'balances' => ['cash' => '0'],
    ])->assertSessionHasErrors('balances');

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('returns the original entry on a re-run and conflicts on different balances', function () {
    [$business, $owner] = openingBusiness();

    $first = postOpening($business, $owner, openingBalances());
    $second = postOpening($business, $owner, openingBalances());

    expect($second->getKey())->toBe($first->getKey())
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(1);

    expect(fn () => postOpening($business, $owner, ['cash' => '9999.0000']))
        ->toThrow(ValidationException::class);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('refuses when a needed role is unmapped, naming the role', function () {
    [$business, $owner] = openingBusiness();

    // Remove the cash mapping.
    AccountMapping::query()
        ->where('business_id', $business->getKey())
        ->where('system_role', 'cash')
        ->delete();

    try {
        postOpening($business, $owner, openingBalances());
        throw new RuntimeException('An unmapped role should have been refused.');
    } catch (ValidationException $e) {
        expect($e->errors()['balances'][0])->toContain('cash');
    }

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses a closed period', function () {
    [$business, $owner] = openingBusiness();

    $march = AccountingPeriod::query()
        ->where('business_id', $business->getKey())
        ->whereDate('period_start', '2026-03-01')
        ->firstOrFail();
    app(CloseAccountingPeriodAction::class)($march, $owner);

    expect(fn () => postOpening($business, $owner, openingBalances()))
        ->toThrow(ValidationException::class);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('forbids a cashier and 404s a foreign business', function () {
    [$business, $owner] = openingBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get(openingUrl($business->getKey()))->assertForbidden();
    post(openingUrl($business->getKey()), [
        'posted_at' => '2026-03-10',
        'balances' => openingBalances(),
    ])->assertForbidden();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get(openingUrl($business->getKey()))->assertNotFound();
});

it('shows the wizard page with the mappings', function () {
    [$business, $owner] = openingBusiness();
    actingAs($owner);

    get(openingUrl($business->getKey()))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('mappings', 7)
            ->where('mappings.0.role', 'cash')
            ->where('mappings.0.account.code', '1110')
            ->has('accounts'));
});

it('supports the documented correction path: reverse, then re-enter manually', function () {
    [$business, $owner] = openingBusiness();

    $original = postOpening($business, $owner, openingBalances());

    $reversal = app(ReverseJournalEntryAction::class)(
        $original,
        CarbonImmutable::create(2026, 3, 12, 12, 0, 0, 'Africa/Cairo'),
        $owner,
    );

    expect($original->fresh()->status)->toBe('reversed')
        ->and($reversal->status)->toBe('posted');

    // The corrected balances go in as a new manual
    // journal (the wizard stays one-shot).
    $corrected = app(PostingService::class)->post(
        $business, 'manual_journal', 777001, 'JV-777001', 'EGP', '1',
        CarbonImmutable::create(2026, 3, 12, 12, 0, 0, 'Africa/Cairo'),
        [
            ['gl_account_id' => ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1110')->value('id'), 'debit' => '12000.0000', 'credit' => '0'],
            ['gl_account_id' => ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '3300')->value('id'), 'debit' => '0', 'credit' => '12000.0000'],
        ],
        null, $owner,
    );

    expect($corrected->status)->toBe('posted')
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(3);
});
