<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: array{1110: int, 1210: int, 4100: int}} */
function batchABusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $accounts = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->whereIn('code', ['1110', '1210', '4100'])
        ->pluck('id', 'code')
        ->all();

    return [$business, $owner, $accounts];
}

it('stores journal and line descriptions and the party on a manual journal', function () {
    [$business, $owner, $accounts] = batchABusiness();
    actingAs($owner);
    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل القيد',
    ]);

    postJson("/businesses/{$business->getKey()}/accounting/journals", [
        'posted_at' => '2026-03-10',
        'currency' => 'EGP',
        'exchange_rate' => 1,
        'description' => 'بيان القيد اليدوي',
        'lines' => [
            [
                'gl_account_id' => $accounts[1210],
                'debit' => '300',
                'credit' => '0',
                'description' => 'مديونية العميل',
                'party_id' => $customer->getKey(),
                'party_type' => 'customer',
            ],
            [
                'gl_account_id' => $accounts[4100],
                'debit' => '0',
                'credit' => '300',
                'description' => 'إيراد بيع',
            ],
        ],
    ])->assertRedirect();

    $entry = JournalEntry::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($entry->description)->toBe('بيان القيد اليدوي');

    $lines = $entry->lines()->orderBy('id')->get();
    expect($lines[0]->description)->toBe('مديونية العميل')
        ->and($lines[0]->party_id)->toBe((int) $customer->getKey())
        ->and($lines[0]->party_type)->toBe('customer')
        ->and($lines[1]->description)->toBe('إيراد بيع');

    get("/businesses/{$business->getKey()}/accounting/journals/{$entry->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('entry.description', 'بيان القيد اليدوي')
            ->where('entry.debit_total', '300.0000')
            ->where('entry.credit_total', '300.0000')
            ->where('entry.base_debit_total', '300.0000')
            ->where('entry.lines.0.description', 'مديونية العميل')
            ->where('entry.lines.0.party_type', 'customer'));
});

it('refuses a line carrying both debit and credit with a per-line error', function () {
    [$business, $owner, $accounts] = batchABusiness();
    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/accounting/journals", [
        'posted_at' => '2026-03-10',
        'currency' => 'EGP',
        'exchange_rate' => 1,
        'lines' => [
            ['gl_account_id' => $accounts[1110], 'debit' => '100', 'credit' => '100'],
            ['gl_account_id' => $accounts[4100], 'debit' => '0', 'credit' => '100'],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors(['lines.0.debit']);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses a party from another business', function () {
    [$business, $owner, $accounts] = batchABusiness();
    actingAs($owner);
    $otherOwner = actingAsOwner();
    $otherBusiness = createBusinessFor($otherOwner);
    $foreign = Customer::factory()->create(['business_id' => $otherBusiness->getKey()]);
    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/accounting/journals", [
        'posted_at' => '2026-03-10',
        'currency' => 'EGP',
        'exchange_rate' => 1,
        'lines' => [
            [
                'gl_account_id' => $accounts[1210],
                'debit' => '100',
                'credit' => '0',
                'party_id' => $foreign->getKey(),
                'party_type' => 'customer',
            ],
            ['gl_account_id' => $accounts[4100], 'debit' => '0', 'credit' => '100'],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors(['lines.0.party_id']);
});

it('sends parties, currencies and the base currency to the create page', function () {
    [$business, $owner] = batchABusiness();
    actingAs($owner);
    Customer::factory()->create(['business_id' => $business->getKey(), 'name' => 'عميل ظاهر']);

    get("/businesses/{$business->getKey()}/accounting/journals/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('parties.0.name', 'عميل ظاهر')
            ->where('parties.0.party_type', 'customer')
            ->where('currencies.0.code', 'EGP')
            ->where('baseCurrency', $business->base_currency ?: 'EGP'));
});

it('lists every present journal source with an Arabic label on the index', function () {
    app()->setLocale('ar');
    [$business, $owner, $accounts] = batchABusiness();
    actingAs($owner);

    app(PostingService::class)->post(
        $business, 'sales_invoice', 920001, 'SI-920001', 'EGP', '1',
        CarbonImmutable::create(2026, 3, 10, 12, 0, 0, 'Africa/Cairo'),
        [
            ['gl_account_id' => $accounts[1110], 'debit' => '50.0000', 'credit' => '0'],
            ['gl_account_id' => $accounts[4100], 'debit' => '0', 'credit' => '50.0000'],
        ],
        null, $owner,
    );

    $response = get("/businesses/{$business->getKey()}/accounting/journals")->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->where('sources', function (mixed $sources): bool {
            $labels = [];
            foreach (is_iterable($sources) ? $sources : [] as $source) {
                if (is_array($source)) {
                    $labels[$source['value']] = $source['label'];
                }
            }

            return ($labels['sales_invoice'] ?? null) === 'فاتورة مبيعات'
                && ($labels['manual_journal'] ?? null) === 'قيد يدوي';
        }));
});

it('shows the aggregate balance per chart account', function () {
    [$business, $owner, $accounts] = batchABusiness();
    actingAs($owner);

    app(PostingService::class)->post(
        $business, 'manual_journal', 920002, 'JV-920002', 'EGP', '1',
        CarbonImmutable::create(2026, 3, 10, 12, 0, 0, 'Africa/Cairo'),
        [
            ['gl_account_id' => $accounts[1110], 'debit' => '700.0000', 'credit' => '0'],
            ['gl_account_id' => $accounts[4100], 'debit' => '0', 'credit' => '700.0000'],
        ],
        null, $owner,
    );

    get("/businesses/{$business->getKey()}/accounting/chart")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('accounts', function (mixed $rows): bool {
                $balances = [];
                foreach (is_iterable($rows) ? $rows : [] as $row) {
                    if (is_array($row)) {
                        $balances[$row['code']] = $row['balance'];
                    }
                }

                return ($balances['1110'] ?? null) === '700.0000'
                    && ($balances['4100'] ?? null) === '-700.0000';
            }));
});

it('downloads the opening balances CSV template', function () {
    [$business, $owner] = batchABusiness();
    actingAs($owner);

    $response = get(
        "/businesses/{$business->getKey()}/accounting/opening-balances/import/template",
    )->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->getContent())->toContain('gl_account_code,side,amount');
});

it('sends Arabic role names on the posting matrix', function () {
    app()->setLocale('ar');
    [$business, $owner] = batchABusiness();
    actingAs($owner);

    get("/businesses/{$business->getKey()}/accounting/posting-matrix")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.debit_role_name', 'العملاء')
            ->where('rows.0.credit_role_name', 'المبيعات'));
});
