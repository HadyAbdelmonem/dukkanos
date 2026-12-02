<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\PostOpeningBalancesAction;
use App\Modules\Accounting\Actions\ReverseJournalEntryAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: JournalEntry, 3: JournalEntry} */
function viewerBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $cash = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1110')->value('id');
    $sales = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '4100')->value('id');

    $manual = app(PostingService::class)->post(
        $business, 'manual_journal', 910001, 'JV-910001', 'EGP', '1',
        CarbonImmutable::create(2026, 3, 10, 12, 0, 0, 'Africa/Cairo'),
        [
            ['gl_account_id' => $cash, 'debit' => '250.0000', 'credit' => '0'],
            ['gl_account_id' => $sales, 'debit' => '0', 'credit' => '250.0000'],
        ],
        null, $owner,
    );

    $opening = app(PostOpeningBalancesAction::class)(
        $business,
        CarbonImmutable::create(2026, 3, 10, 12, 0, 0, 'Africa/Cairo'),
        ['cash' => '1000.0000'],
        [],
        $owner,
    );

    return [$business, $owner, $manual, $opening];
}

function viewerJournalsUrl(int $businessId): string
{
    return "/businesses/{$businessId}/accounting/journals";
}

it('lists entries with their totals', function () {
    [$business, $owner, $manual, $opening] = viewerBusiness();
    actingAs($owner);

    // Newest first: the opening entry (created
    // after the manual one) is data.0.
    get(viewerJournalsUrl($business->getKey()))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('entries.data', 2)
            ->where('entries.total', 2)
            ->where('entries.data.0.document_number', 'OB-0001')
            ->where('entries.data.0.debit_total', '1000.0000')
            ->where('entries.data.0.credit_total', '1000.0000')
            ->where('entries.data.1.document_number', $manual->document_number)
            ->where('entries.data.1.debit_total', '250.0000')
            ->where('entries.data.1.credit_total', '250.0000')
            ->has('periods'));
});

it('filters by period, source type, status, date and document number', function () {
    [$business, $owner, $manual, $opening] = viewerBusiness();
    actingAs($owner);

    $march = AccountingPeriod::query()
        ->where('business_id', $business->getKey())
        ->whereDate('period_start', '2026-03-01')
        ->firstOrFail();

    get(viewerJournalsUrl($business->getKey()).'?source_type=opening_balances')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('entries.data', 1)
            ->where('entries.data.0.document_number', 'OB-0001'));

    get(viewerJournalsUrl($business->getKey()).'?source_type=manual_journal')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('entries.data', 1)
            ->where('entries.data.0.document_number', 'JV-910001'));

    get(viewerJournalsUrl($business->getKey()).'?status=reversed')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('entries.data', 0));

    get(viewerJournalsUrl($business->getKey()).'?period_id='.$march->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('entries.data', 2));

    // The date filters read created_at (when the
    // entry was posted), not the backdated
    // posted_at: nothing is dated after 2030.
    get(viewerJournalsUrl($business->getKey()).'?from=2030-01-01')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('entries.data', 0));

    get(viewerJournalsUrl($business->getKey()).'?q=OB-')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('entries.data', 1)
            ->where('entries.data.0.document_number', 'OB-0001'));
});

it('links a reversal to its original and a reversed original to its reversal', function () {
    [$business, $owner, $manual, $opening] = viewerBusiness();
    actingAs($owner);

    $reversal = app(ReverseJournalEntryAction::class)(
        $manual,
        CarbonImmutable::create(2026, 3, 12, 12, 0, 0, 'Africa/Cairo'),
        $owner,
    );

    get(viewerJournalsUrl($business->getKey()).'/'.$reversal->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('sourceLink.label_key', 'accounting.source_original_entry')
            ->where('sourceLink.url', route('businesses.accounting.journals.show', [$business, $manual])));

    get(viewerJournalsUrl($business->getKey()).'/'.$manual->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('sourceLink.label_key', 'accounting.source_reversal_entry')
            ->where('sourceLink.url', route('businesses.accounting.journals.show', [$business, $reversal])));
});

it('links the opening entry to the wizard and a manual journal to no source', function () {
    [$business, $owner, $manual, $opening] = viewerBusiness();
    actingAs($owner);

    get(viewerJournalsUrl($business->getKey()).'/'.$opening->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('sourceLink.label_key', 'accounting.source_opening_wizard')
            ->where('sourceLink.url', route('businesses.accounting.opening-balances.create', $business)));

    get(viewerJournalsUrl($business->getKey()).'/'.$manual->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('sourceLink', null));
});

it('shows a safe status for an unknown source type', function () {
    [$business, $owner, $manual, $opening] = viewerBusiness();
    actingAs($owner);

    $cash = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1110')->value('id');
    $sales = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '4100')->value('id');

    $unknown = app(PostingService::class)->post(
        $business, 'future_module_doc', 1, 'FUT-0001', 'EGP', '1',
        CarbonImmutable::create(2026, 3, 10, 12, 0, 0, 'Africa/Cairo'),
        [
            ['gl_account_id' => $cash, 'debit' => '10.0000', 'credit' => '0'],
            ['gl_account_id' => $sales, 'debit' => '0', 'credit' => '10.0000'],
        ],
        null, $owner,
    );

    get(viewerJournalsUrl($business->getKey()).'/'.$unknown->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('sourceLink', null));
});

it('forbids a cashier and 404s a foreign business', function () {
    [$business, $owner, $manual, $opening] = viewerBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get(viewerJournalsUrl($business->getKey()))->assertForbidden();
    get(viewerJournalsUrl($business->getKey()).'/'.$manual->getKey())->assertForbidden();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get(viewerJournalsUrl($business->getKey()))->assertNotFound();
    get(viewerJournalsUrl($business->getKey()).'/'.$manual->getKey())->assertNotFound();
});

it('paginates the list', function () {
    [$business, $owner, $manual, $opening] = viewerBusiness();
    actingAs($owner);

    $cash = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1110')->value('id');
    $sales = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '4100')->value('id');

    for ($i = 1; $i <= 15; $i++) {
        app(PostingService::class)->post(
            $business, 'manual_journal', 920000 + $i, 'JV-92'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'EGP', '1',
            CarbonImmutable::create(2026, 3, 10, 12, 0, 0, 'Africa/Cairo'),
            [
                ['gl_account_id' => $cash, 'debit' => '1.0000', 'credit' => '0'],
                ['gl_account_id' => $sales, 'debit' => '0', 'credit' => '1.0000'],
            ],
            null, $owner,
        );
    }

    get(viewerJournalsUrl($business->getKey()))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('entries.total', 17)
            ->where('entries.last_page', 2)
            ->has('entries.data', 15));

    get(viewerJournalsUrl($business->getKey()).'?page=2')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('entries.data', 2));
});
