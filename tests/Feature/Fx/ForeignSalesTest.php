<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Fx\Actions\RecordExchangeRateAction;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\PartyStatementService;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CreditControlService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\put;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-05 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with a product priced 2000.00 a piece, 10 pieces in
 * stock at 1212.50 each, a customer, and USD 48.50 recorded from
 * 2026-12-01 (unless $withRate is false).
 *
 * @return array{0: Business, 1: User, 2: Warehouse, 3: Customer, 4: Product, 5: Unit}
 */
function fxsSalesBusiness(bool $withRate = true): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '2000.0000',
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    if ($withRate) {
        fxsRate($business, $owner, 'USD', '48.50000000', '2026-12-01');
    }

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $purchase = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '10',
            'unit_cost' => '1212.50',
        ]],
    ], $owner);

    app(PostPurchaseInvoiceAction::class)($business, $purchase->fresh(), 'fxs-buy-'.$purchase->getKey(), $owner);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $warehouse, $customer, $product, $piece];
}

function fxsRate(Business $business, User $actor, string $currency, string $rate, string $from): void
{
    app(RecordExchangeRateAction::class)(
        $business,
        $currency,
        $rate,
        CarbonImmutable::parse($from),
        $actor,
    );
}

function fxsCashAccount(Business $business, string $currency, string $opening = '100000.0000'): CashAccount
{
    return CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'currency' => $currency,
        'opening_balance' => $opening,
    ]);
}

/** @return array<int, array<string, mixed>> */
function fxsSplits(Business $business, CashAccount $account, string $amount): array
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    return [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => $amount,
    ]];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function fxsDraftPayload(Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, array $overrides = []): array
{
    return array_merge([
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'currency' => 'USD',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ], $overrides);
}

/** @param array<string, mixed> $payload */
function fxsCreateDraft(Business $business, array $payload): SalesInvoice
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", $payload);
    $response->assertCreated();

    return SalesInvoice::query()->findOrFail((int) $response->json('invoice.id'));
}

/** @param array<int, array<string, mixed>> $splits */
function fxsCheckout(Business $business, SalesInvoice $invoice, array $splits = []): SalesInvoice
{
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => $splits,
    ])->assertStatus(302);

    return $invoice->refresh();
}

/** The base balance of a role's mapped GL account (debits − credits). */
function fxsGlBalance(Business $business, string $role): string
{
    $accountId = AccountMappingResolver::accountFor($business, $role)?->getKey();

    expect($accountId)->not->toBeNull();

    $balance = JournalEntryLine::query()
        ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
        ->where('journal_entries.business_id', $business->getKey())
        ->where('journal_entries.status', JournalEntry::STATUS_POSTED)
        ->where('journal_entry_lines.gl_account_id', $accountId)
        ->selectRaw('COALESCE(SUM(base_debit), 0) - COALESCE(SUM(base_credit), 0) as balance')
        ->value('balance');

    return (string) BigDecimal::of((string) $balance)->toScale(4);
}

/**
 * The debit/credit totals of one journal's lines on a role's GL
 * account, in document currency and in base.
 *
 * @return array{debit: string, credit: string, base_debit: string, base_credit: string}
 */
function fxsRoleTotals(Business $business, JournalEntry $journal, string $role): array
{
    $account = AccountMappingResolver::accountFor($business, $role);

    expect($account)->not->toBeNull();

    $debit = '0.0000';
    $credit = '0.0000';
    $baseDebit = '0.0000';
    $baseCredit = '0.0000';

    foreach ($journal->lines as $line) {
        if ((int) $line->gl_account_id !== (int) $account->getKey()) {
            continue;
        }

        $debit = (string) BigDecimal::of($debit)->plus(BigDecimal::of((string) $line->debit))->toScale(4);
        $credit = (string) BigDecimal::of($credit)->plus(BigDecimal::of((string) $line->credit))->toScale(4);
        $baseDebit = (string) BigDecimal::of($baseDebit)->plus(BigDecimal::of((string) $line->base_debit))->toScale(4);
        $baseCredit = (string) BigDecimal::of($baseCredit)->plus(BigDecimal::of((string) $line->base_credit))->toScale(4);
    }

    return ['debit' => $debit, 'credit' => $credit, 'base_debit' => $baseDebit, 'base_credit' => $baseCredit];
}

/** The posted journal for a source, with its lines in document currency + base. */
function fxsJournal(Business $business, string $sourceType, int $sourceId): JournalEntry
{
    return JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', $sourceType)
        ->where('source_id', $sourceId)
        ->where('status', JournalEntry::STATUS_POSTED)
        ->with('lines')
        ->firstOrFail();
}

/** The trial balance must net to zero (base debits == base credits). */
function fxsTrialBalanced(Business $business): void
{
    $debits = JournalEntryLine::query()
        ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
        ->where('journal_entries.business_id', $business->getKey())
        ->where('journal_entries.status', JournalEntry::STATUS_POSTED)
        ->selectRaw('COALESCE(SUM(base_debit), 0) as debits')
        ->value('debits');
    $credits = JournalEntryLine::query()
        ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
        ->where('journal_entries.business_id', $business->getKey())
        ->where('journal_entries.status', JournalEntry::STATUS_POSTED)
        ->selectRaw('COALESCE(SUM(base_credit), 0) as credits')
        ->value('credits');

    expect((string) BigDecimal::of((string) $debits)->toScale(4))
        ->toBe((string) BigDecimal::of((string) $credits)->toScale(4));
}

it('creates a USD draft by converting the base price at the frozen rate', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxsSalesBusiness();

    // 2000.00 / 48.50 = 41.2371 per piece.
    $draft = fxsCreateDraft($business, fxsDraftPayload($customer, $warehouse, $product, $piece));

    expect((string) $draft->currency)->toBe('USD')
        ->and((string) $draft->exchange_rate)->toBe('48.50000000')
        ->and((string) $draft->total_amount)->toBe('41.2371')
        ->and((string) $draft->lines()->firstOrFail()->unit_price)->toBe('41.2371');

    // A discount entered in the invoice currency converts to base
    // before the engine runs: (2000 − 10 × 48.50) / 48.50 = 31.2371.
    $discounted = fxsCreateDraft($business, fxsDraftPayload($customer, $warehouse, $product, $piece, [
        'invoice_discount_amount' => '10',
    ]));

    expect((string) $discounted->total_amount)->toBe('31.2371')
        ->and((string) $discounted->discount_amount)->toBe('10.0000');
});

it('posts a USD sale in USD at the frozen rate, with COGS at the base average', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxsSalesBusiness();

    $draft = fxsCreateDraft($business, fxsDraftPayload($customer, $warehouse, $product, $piece));
    $posted = fxsCheckout($business, $draft);

    // The posting recompute must NOT overwrite the foreign amounts
    // with base amounts (the F14.6 posting fix).
    expect((string) $posted->total_amount)->toBe('41.2371')
        ->and((string) $posted->currency)->toBe('USD');

    $journal = fxsJournal($business, 'sales_invoice', (int) $posted->getKey());

    expect((string) $journal->currency)->toBe('USD')
        ->and((string) $journal->exchange_rate)->toBe('48.50000000');

    // Receivables + sales: 41.2371 USD. The base is 1999.9994, not
    // 2000.0000 — the per-line rounding residue (2000 / 48.50 =
    // 41.2371, and 41.2371 x 48.50 = 1999.9994). The journal is
    // balanced in base; the 0.0006 residue is the conversion's
    // rounding, documented here rather than hidden.
    expect(fxsRoleTotals($business, $journal, 'receivables'))->toBe([
        'debit' => '41.2371', 'credit' => '0.0000', 'base_debit' => '1999.9994', 'base_credit' => '0.0000',
    ])->and(fxsRoleTotals($business, $journal, 'sales'))->toBe([
        'debit' => '0.0000', 'credit' => '41.2371', 'base_debit' => '0.0000', 'base_credit' => '1999.9994',
    ]);

    // COGS: the base average 1212.5000, written as 25.0000 USD.
    expect(fxsRoleTotals($business, $journal, 'cogs'))->toBe([
        'debit' => '25.0000', 'credit' => '0.0000', 'base_debit' => '1212.5000', 'base_credit' => '0.0000',
    ])->and(fxsRoleTotals($business, $journal, 'inventory'))->toBe([
        'debit' => '0.0000', 'credit' => '25.0000', 'base_debit' => '0.0000', 'base_credit' => '1212.5000',
    ]);

    expect(fxsGlBalance($business, 'receivables'))->toBe('1999.9994')
        ->and(fxsGlBalance($business, 'inventory'))->toBe('10912.5000');

    fxsTrialBalanced($business);
});

it('settles a USD sale at a later rate with realized FX, and the statement carries the USD line', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxsSalesBusiness();

    $posted = fxsCheckout($business, fxsCreateDraft($business, fxsDraftPayload($customer, $warehouse, $product, $piece)));

    fxsRate($business, $owner, 'USD', '50.25000000', '2026-12-05');
    $usdCash = fxsCashAccount($business, 'USD', '1000.0000');

    $payment = app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => '41.2371',
        'currency' => 'USD',
        'payment_date' => '2026-12-05',
        'notes' => null,
    ], fxsSplits($business, $usdCash, '41.2371'), [[
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => (string) $posted->getKey(),
        'allocated_amount' => '41.2371',
    ]], 'fxs-settle-'.$posted->getKey(), $owner);

    // A receivable settled at a higher rate is a GAIN (the mirror of
    // the payable loss in F14.3): 41.2371 × (50.25 − 48.50) = 72.1649.
    $realized = fxsJournal($business, 'fx_realized', (int) $payment->getKey());

    expect(fxsRoleTotals($business, $realized, 'receivables'))->toBe([
        'debit' => '72.1649', 'credit' => '0.0000', 'base_debit' => '72.1649', 'base_credit' => '0.0000',
    ])->and(fxsRoleTotals($business, $realized, 'fx_gain'))->toBe([
        'debit' => '0.0000', 'credit' => '72.1649', 'base_debit' => '0.0000', 'base_credit' => '72.1649',
    ]);

    $statement = app(PartyStatementService::class)
        ->forParty($business, 'customer', (int) $customer->getKey(), CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-05'));

    $invoiceLine = collect($statement['lines'])->firstWhere('number', $posted->document_number);
    $usdBalance = collect($statement['currency_balances'])->firstWhere('currency', 'USD');

    expect($invoiceLine['currency'])->toBe('USD')
        ->and($usdBalance['currency'])->toBe('USD')
        ->and((string) BigDecimal::of((string) $usdBalance['closing'])->toScale(4))->toBe('0.0000');

    fxsTrialBalanced($business);
});

it('reports the customer outstanding and overdue in base, not in the invoice currency', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxsSalesBusiness();
    $customer->update(['payment_terms_days' => 0]);

    $posted = fxsCheckout($business, fxsCreateDraft($business, fxsDraftPayload($customer, $warehouse, $product, $piece)));

    // The outstanding is the remaining foreign balance at the
    // stored rate: 41.2371 × 48.50 = 1999.9994 base (the per-line
    // rounding residue) — not 41.2371.
    $control = app(CreditControlService::class);

    expect((string) $control->outstandingFor($business, $customer)->toScale(4))->toBe('1999.9994');

    // Backdate the posting so it is overdue under 0-day terms.
    SalesInvoice::query()->whereKey($posted->getKey())->update(['posted_at' => '2026-12-03 10:00:00']);

    expect((string) $control->overdueOutstandingFor($business, $customer, CarbonImmutable::parse('2026-12-05'))->toScale(4))
        ->toBe('1999.9994');
});

it('lets a draft change currency and re-prices at the new rate, and a header-only edit keeps the stored rate', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxsSalesBusiness();

    $draft = fxsCreateDraft($business, fxsDraftPayload($customer, $warehouse, $product, $piece, [
        'currency' => 'EGP',
    ]));

    expect((string) $draft->total_amount)->toBe('2000.0000')
        ->and((string) $draft->currency)->toBe('EGP');

    $response = put("/businesses/{$business->getKey()}/sales/invoices/{$draft->getKey()}", [
        'currency' => 'USD',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ]);
    $response->assertRedirect()->assertSessionHasNoErrors();

    $changed = $draft->refresh();

    expect((string) $changed->currency)->toBe('USD')
        ->and((string) $changed->exchange_rate)->toBe('48.50000000')
        ->and((string) $changed->total_amount)->toBe('41.2371');

    // A notes-only edit keeps the stored rate.
    put("/businesses/{$business->getKey()}/sales/invoices/{$draft->getKey()}", [
        'notes' => 'keep the rate',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $kept = $draft->refresh();

    expect((string) $kept->currency)->toBe('USD')
        ->and((string) $kept->exchange_rate)->toBe('48.50000000')
        ->and((string) $kept->total_amount)->toBe('41.2371');
});

it('refuses a foreign draft with no rate in force', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxsSalesBusiness(withRate: false);

    postJson("/businesses/{$business->getKey()}/sales/invoices", fxsDraftPayload($customer, $warehouse, $product, $piece))
        ->assertStatus(422);
});

it('gates the draft on sales.manage and isolates tenants', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxsSalesBusiness();

    $warehouseMember = addMemberWithRole(createUser(), $business, 'warehouse');
    actingAs($warehouseMember->user);

    postJson("/businesses/{$business->getKey()}/sales/invoices", fxsDraftPayload($customer, $warehouse, $product, $piece))
        ->assertForbidden();

    actingAs($owner);

    $draft = fxsCreateDraft($business, fxsDraftPayload($customer, $warehouse, $product, $piece));

    [$otherBusiness, $otherOwner] = fxsSalesBusiness();
    actingAs($otherOwner);

    put("/businesses/{$otherBusiness->getKey()}/sales/invoices/{$draft->getKey()}", [
        'currency' => 'USD',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->assertNotFound();
});
