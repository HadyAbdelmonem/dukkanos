<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\CloseAccountingPeriodAction;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\ReverseJournalEntryAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: array{1110: int, 4100: int, 5200: int}} */
function manualJournalBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $accounts = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->whereIn('code', ['1110', '4100', '5200'])
        ->pluck('id', 'code')
        ->all();

    return [$business, $owner, $accounts];
}

function journalsUrl(int $businessId): string
{
    return "/businesses/{$businessId}/accounting/journals";
}

/**
 * @param  array{1110: int, 4100: int, 5200: int}  $accounts
 * @return array<int, array{gl_account_id: int, debit: string, credit: string}>
 */
function manualLines(array $accounts, string $amount = '250.0000'): array
{
    return [
        ['gl_account_id' => $accounts['1110'], 'debit' => $amount, 'credit' => '0'],
        ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => $amount],
    ];
}

/** @param array<int, array{gl_account_id: int, debit: string, credit: string, party_id?: int|null, party_type?: string|null}> $lines */
function postManual(
    Business $business,
    User $owner,
    array $lines,
    ?CarbonImmutable $at = null,
): JournalEntry {
    return app(PostingService::class)->post(
        $business, 'manual_journal', 900001, 'JV-900001', 'EGP', '1',
        $at ?? CarbonImmutable::create(2026, 3, 10, 12, 0, 0, 'Africa/Cairo'),
        $lines, null, $owner,
    );
}

it('creates a manual journal through the form with a JV number', function () {
    [$business, $owner, $accounts] = manualJournalBusiness();
    actingAs($owner);

    $response = post(journalsUrl($business->getKey()), [
        'posted_at' => '2026-03-10',
        'currency' => 'egp',
        'exchange_rate' => 1,
        'lines' => manualLines($accounts),
    ]);

    $response->assertRedirect();

    $entry = JournalEntry::query()->where('business_id', $business->getKey())->firstOrFail();

    expect($entry->document_number)->toBe('JV-0001')
        ->and($entry->source_type)->toBe('manual_journal')
        ->and($entry->source_id)->toBe(1)
        ->and($entry->status)->toBe('posted')
        ->and($entry->lines)->toHaveCount(2);
});

it('refuses an unbalanced manual journal', function () {
    [$business, $owner, $accounts] = manualJournalBusiness();
    actingAs($owner);

    post(journalsUrl($business->getKey()), [
        'posted_at' => '2026-03-10',
        'currency' => 'EGP',
        'exchange_rate' => 1,
        'lines' => [
            ['gl_account_id' => $accounts['1110'], 'debit' => '100.0000', 'credit' => '0'],
            ['gl_account_id' => $accounts['4100'], 'debit' => '0', 'credit' => '90.0000'],
        ],
    ])->assertSessionHasErrors('lines');

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses a manual journal into a closed period', function () {
    [$business, $owner, $accounts] = manualJournalBusiness();
    actingAs($owner);

    $march = AccountingPeriod::query()
        ->where('business_id', $business->getKey())
        ->whereDate('period_start', '2026-03-01')
        ->firstOrFail();
    app(CloseAccountingPeriodAction::class)($march, $owner);

    post(journalsUrl($business->getKey()), [
        'posted_at' => '2026-03-10',
        'currency' => 'EGP',
        'exchange_rate' => 1,
        'lines' => manualLines($accounts),
    ])->assertSessionHasErrors('period');

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('reverses a posted entry: balanced, linked, audited, nets to zero', function () {
    [$business, $owner, $accounts] = manualJournalBusiness();

    $original = postManual($business, $owner, manualLines($accounts));
    $originalLineCount = $original->lines()->count();

    $reversal = app(ReverseJournalEntryAction::class)(
        $original,
        CarbonImmutable::create(2026, 3, 12, 12, 0, 0, 'Africa/Cairo'),
        $owner,
    );

    expect($reversal->source_type)->toBe('journal_reversal')
        ->and($reversal->source_id)->toBe($original->getKey())
        ->and($reversal->status)->toBe('posted')
        ->and($reversal->lines)->toHaveCount(2)
        ->and($original->fresh()->status)->toBe('reversed')
        ->and($original->fresh()->reversed_by_id)->toBe($reversal->getKey())
        ->and($original->fresh()->lines()->count())->toBe($originalLineCount)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'accounting.journal_reversed')->count())->toBe(1);

    // Original + reversal net to zero per account.
    foreach ([$accounts['1110'], $accounts['4100']] as $accountId) {
        $netDebit = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->whereHas('lines', fn ($q) => $q->where('gl_account_id', $accountId))
            ->with('lines')
            ->get()
            ->flatMap->lines
            ->where('gl_account_id', $accountId)
            ->reduce(fn (BigDecimal $carry, $line) => $carry
                ->plus(BigDecimal::of($line->base_debit))
                ->minus(BigDecimal::of($line->base_credit)), BigDecimal::zero());

        expect((string) $netDebit)->toBe('0.0000');
    }
});

it('blocks a second reversal', function () {
    [$business, $owner, $accounts] = manualJournalBusiness();

    $original = postManual($business, $owner, manualLines($accounts));

    app(ReverseJournalEntryAction::class)(
        $original,
        CarbonImmutable::create(2026, 3, 12, 12, 0, 0, 'Africa/Cairo'),
        $owner,
    );

    // The refusal must come from the reversal guard
    // itself (error key `status`), not from the
    // engine's source-conflict fallback — the guard
    // is the clearer error, and the engine's unique
    // index is only the backstop.
    try {
        app(ReverseJournalEntryAction::class)(
            $original->fresh(),
            CarbonImmutable::create(2026, 3, 13, 12, 0, 0, 'Africa/Cairo'),
            $owner,
        );

        throw new RuntimeException('A second reversal should have been refused.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('status');
    }

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(2);
});

it('refuses a reversal when the current period is closed', function () {
    [$business, $owner, $accounts] = manualJournalBusiness();

    $original = postManual($business, $owner, manualLines($accounts));

    $march = AccountingPeriod::query()
        ->where('business_id', $business->getKey())
        ->whereDate('period_start', '2026-03-01')
        ->firstOrFail();
    app(CloseAccountingPeriodAction::class)($march, $owner);

    expect(fn () => app(ReverseJournalEntryAction::class)(
        $original,
        CarbonImmutable::create(2026, 3, 12, 12, 0, 0, 'Africa/Cairo'),
        $owner,
    ))->toThrow(ValidationException::class);

    expect($original->fresh()->status)->toBe('posted');
});

it('reverses through the route and shows the reversal', function () {
    [$business, $owner, $accounts] = manualJournalBusiness();
    actingAs($owner);

    $original = postManual($business, $owner, manualLines($accounts));

    post(journalsUrl($business->getKey()).'/'.$original->getKey().'/reverse')
        ->assertRedirect();

    expect($original->fresh()->status)->toBe('reversed');

    get(journalsUrl($business->getKey()).'/'.$original->fresh()->reversed_by_id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('entry.source_type', 'journal_reversal')
            ->has('entry.lines', 2));
});

it('forbids a cashier from creating or reversing', function () {
    [$business, $owner, $accounts] = manualJournalBusiness();

    $original = postManual($business, $owner, manualLines($accounts));

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    post(journalsUrl($business->getKey()), [
        'posted_at' => '2026-03-10',
        'currency' => 'EGP',
        'exchange_rate' => 1,
        'lines' => manualLines($accounts),
    ])->assertForbidden();

    post(journalsUrl($business->getKey()).'/'.$original->getKey().'/reverse')
        ->assertForbidden();
});

it('404s a foreign business entry', function () {
    [$business, $owner, $accounts] = manualJournalBusiness();

    $original = postManual($business, $owner, manualLines($accounts));

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get(journalsUrl($business->getKey()).'/'.$original->getKey())->assertNotFound();
    post(journalsUrl($business->getKey()).'/'.$original->getKey().'/reverse')->assertNotFound();
});

it('shows the entry page with its lines', function () {
    [$business, $owner, $accounts] = manualJournalBusiness();
    actingAs($owner);

    $original = postManual($business, $owner, manualLines($accounts));

    get(journalsUrl($business->getKey()).'/'.$original->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('entry.document_number', 'JV-900001')
            ->has('entry.lines', 2));
});

it('issues different JV numbers to two manual journals', function () {
    [$business, $owner, $accounts] = manualJournalBusiness();
    actingAs($owner);

    post(journalsUrl($business->getKey()), [
        'posted_at' => '2026-03-10',
        'currency' => 'EGP',
        'exchange_rate' => 1,
        'lines' => manualLines($accounts),
    ])->assertRedirect();

    post(journalsUrl($business->getKey()), [
        'posted_at' => '2026-03-11',
        'currency' => 'EGP',
        'exchange_rate' => 1,
        'lines' => manualLines($accounts, '75.0000'),
    ])->assertRedirect();

    $numbers = JournalEntry::query()->where('business_id', $business->getKey())
        ->orderBy('id')->pluck('document_number')->all();

    expect($numbers)->toBe(['JV-0001', 'JV-0002']);
});

it('returns the raw sequence number from nextRaw', function () {
    [$business, $owner] = manualJournalBusiness();

    $service = app(DocumentNumberService::class);

    [$first, $prefix, $padding] = $service->nextRaw((int) $business->getKey(), null, 'manual_journal', 'JV-', 4);
    [$second] = $service->nextRaw((int) $business->getKey(), null, 'manual_journal', 'JV-', 4);

    expect($first)->toBe(1)
        ->and($prefix)->toBe('JV-')
        ->and($padding)->toBe(4)
        ->and($second)->toBe(2)
        ->and($service->next((int) $business->getKey(), null, 'manual_journal'))->toBe('JV-0003');
});
