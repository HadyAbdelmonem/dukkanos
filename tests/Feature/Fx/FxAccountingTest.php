<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\CreateManualJournalAction;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\ReverseJournalEntryAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Fx\Actions\RecordExchangeRateAction;
use App\Modules\Fx\Models\FxRevaluation;
use App\Modules\Fx\Services\FxRevaluationService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\ReversePaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\CreatePurchaseReturnAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseReturnAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-05 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User, 2: Warehouse} */
function fxcBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    return [$business, $owner, $warehouse];
}

function fxcRate(Business $business, User $actor, string $currency, string $rate, string $from): void
{
    app(RecordExchangeRateAction::class)(
        $business,
        $currency,
        $rate,
        CarbonImmutable::parse($from),
        $actor,
    );
}

function fxcCashAccount(Business $business, string $currency, string $opening = '0.0000'): CashAccount
{
    return CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'currency' => $currency,
        'opening_balance' => $opening,
    ]);
}

/** @return array<int, array<string, mixed>> */
function fxcSplits(Business $business, CashAccount $account, string $amount): array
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

/** @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function fxcInvoicePayload(int $supplierId, ?int $warehouseId, array $overrides = []): array
{
    return array_merge([
        'supplier_id' => $supplierId,
        'warehouse_id' => $warehouseId,
        'branch_id' => null,
        'freight_amount' => '0',
        'freight_allocation' => 'by_value',
        'discount_amount' => '0',
        'is_tax_inclusive' => false,
        'notes' => null,
        'currency' => 'USD',
        'lines' => [[
            'product_id' => 0,
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '10',
            'unit_cost' => '25',
            'discount_amount' => '0',
        ]],
    ], $overrides);
}

/** A posted USD 250.00 purchase invoice (10 x 25) at rate 48.50. */
function fxcUsdInvoice(Business $business, Supplier $supplier, Warehouse $warehouse, int $productId): PurchaseInvoice
{
    $payload = fxcInvoicePayload($supplier->getKey(), $warehouse->getKey());
    $payload['lines'][0]['product_id'] = $productId;

    post("/businesses/{$business->getKey()}/purchasing/invoices", $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();

    post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}/post", [
        'idempotency_key' => 'fxc-post-'.$invoice->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    return $invoice->refresh();
}

/** @param array<string, mixed> $data
 * @param array<int, array<string, mixed>> $splits
 * @param array<int, array<string, mixed>> $allocations */
function fxcPay(Business $business, User $owner, array $data, array $splits, array $allocations, string $key): Payment
{
    return app(RecordPaymentAction::class)(
        $business,
        $data,
        $splits,
        $allocations,
        $key,
        $owner,
    );
}

/** @return array<int, array<string, mixed>> */
function fxcAllocations(string $type, int $id, string $amount): array
{
    return [[
        'allocatable_type' => $type,
        'allocatable_id' => $id,
        'allocated_amount' => $amount,
    ]];
}

function fxcRealizedJournal(Business $business, int $paymentId): ?JournalEntry
{
    return JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'fx_realized')
        ->where('source_id', $paymentId)
        ->first();
}

/**
 * The debit/credit totals of one journal's lines on a role's GL
 * account, as strings.
 *
 * @return array{debit: string, credit: string}
 */
function fxcRoleTotals(Business $business, JournalEntry $journal, string $role): array
{
    $account = AccountMappingResolver::accountFor($business, $role);

    expect($account)->not->toBeNull();

    $debit = '0.0000';
    $credit = '0.0000';

    foreach ($journal->lines as $line) {
        if ((int) $line->gl_account_id !== (int) $account->getKey()) {
            continue;
        }

        $debit = (string) BigDecimal::of($debit)->plus(BigDecimal::of((string) $line->debit));
        $credit = (string) BigDecimal::of($credit)->plus(BigDecimal::of((string) $line->credit));
    }

    return ['debit' => $debit, 'credit' => $credit];
}

/** SQLite returns a SUM without the decimal scale — normalize it. */
function fxcScaled(string|float|int $value): string
{
    return (string) BigDecimal::of((string) $value)->toScale(4);
}

/**
 * A business with a USD-priced product (10.00 USD a piece — the
 * price list is 485.00 base, converted at 48.50), stock bought,
 * a customer, USD + EGP cash accounts and USD 48.50 recorded
 * from 2026-12-01. The draft is created the F14.6 way, with the
 * currency in the create payload.
 *
 * @return array{0: Business, 1: User, 2: Warehouse, 3: Customer, 4: Product, 5: Unit}
 */
function fxcSalesBusiness(): array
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
        // 485.00 / 48.50 = 10.0000 USD a piece — the price list is
        // base, and the F14.6 draft converts it to the invoice
        // currency at the frozen rate.
        'price' => '485.0000',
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

    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $purchase = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '100',
            'unit_cost' => '6.0000',
        ]],
    ], $owner);

    app(PostPurchaseInvoiceAction::class)($business, $purchase->fresh(), 'fxc-buy-'.$purchase->getKey(), $owner);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $warehouse, $customer, $product, $piece];
}

/** A posted USD 100.00 sales invoice (10 pieces at 10.00), credit. */
function fxcUsdSalesInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece): SalesInvoice
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'currency' => 'USD',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ]);
    $response->assertCreated();
    $invoiceId = (int) $response->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

it('posts a realized loss when a USD invoice is settled at a higher rate, on the settled portion only', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxcUsdInvoice($business, $supplier, $warehouse, $product->getKey());

    // The rate rises to 50.25 today; settle USD 100 of the 250.
    fxcRate($business, $owner, 'USD', '50.25000000', '2026-12-05');

    $usdAccount = fxcCashAccount($business, 'USD', '100000.0000');

    $payment = fxcPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '100',
        'currency' => 'USD',
    ], fxcSplits($business, $usdAccount, '100'), fxcAllocations('purchase_invoice', (int) $invoice->getKey(), '100'), 'fxc-loss-1');

    // D = 100 x (50.25 - 48.50) = 175.00 loss.
    $journal = fxcRealizedJournal($business, (int) $payment->getKey());

    expect($journal)->not->toBeNull()
        ->and($journal->currency)->toBe('EGP')
        ->and(fxcRoleTotals($business, $journal, 'fx_loss'))->toBe(['debit' => '175.0000', 'credit' => '0.0000'])
        ->and(fxcRoleTotals($business, $journal, 'payables'))->toBe(['debit' => '0.0000', 'credit' => '175.0000']);

    // The payable GL for the invoice: 12125.00 - 5025.00 + 175.00
    // = 7275.00 = the remaining USD 150 at the document rate.
    $payables = AccountMappingResolver::accountFor($business, 'payables');
    $balance = fxcScaled(JournalEntryLine::query()
        ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
        ->where('journal_entries.business_id', $business->getKey())
        ->where('journal_entries.status', JournalEntry::STATUS_POSTED)
        ->where('journal_entry_lines.gl_account_id', $payables->getKey())
        ->selectRaw('COALESCE(SUM(base_credit) - SUM(base_debit), 0) as balance')
        ->value('balance'));

    expect($balance)->toBe('7275.0000');
});

it('posts a realized gain when a USD invoice is settled at a lower rate', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxcUsdInvoice($business, $supplier, $warehouse, $product->getKey());

    fxcRate($business, $owner, 'USD', '47.00000000', '2026-12-05');

    $usdAccount = fxcCashAccount($business, 'USD', '100000.0000');

    $payment = fxcPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '100',
        'currency' => 'USD',
    ], fxcSplits($business, $usdAccount, '100'), fxcAllocations('purchase_invoice', (int) $invoice->getKey(), '100'), 'fxc-gain-1');

    // D = 100 x (47.00 - 48.50) = -150.00 gain.
    $journal = fxcRealizedJournal($business, (int) $payment->getKey());

    expect($journal)->not->toBeNull()
        ->and(fxcRoleTotals($business, $journal, 'payables'))->toBe(['debit' => '150.0000', 'credit' => '0.0000'])
        ->and(fxcRoleTotals($business, $journal, 'fx_gain'))->toBe(['debit' => '0.0000', 'credit' => '150.0000']);
});

it('posts realized FX on a base-currency settlement of a foreign invoice', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxcUsdInvoice($business, $supplier, $warehouse, $product->getKey());

    fxcRate($business, $owner, 'USD', '50.25000000', '2026-12-05');

    $egpAccount = fxcCashAccount($business, 'EGP', '100000.0000');

    $payment = fxcPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '5025',
        'currency' => 'EGP',
    ], fxcSplits($business, $egpAccount, '5025'), fxcAllocations('purchase_invoice', (int) $invoice->getKey(), '100'), 'fxc-base-1');

    $journal = fxcRealizedJournal($business, (int) $payment->getKey());

    expect($journal)->not->toBeNull()
        ->and(fxcRoleTotals($business, $journal, 'fx_loss'))->toBe(['debit' => '175.0000', 'credit' => '0.0000'])
        ->and(fxcRoleTotals($business, $journal, 'payables'))->toBe(['debit' => '0.0000', 'credit' => '175.0000']);
});

it('posts no realized FX when the settlement rate equals the document rate', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxcUsdInvoice($business, $supplier, $warehouse, $product->getKey());

    $usdAccount = fxcCashAccount($business, 'USD', '100000.0000');

    $payment = fxcPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '100',
        'currency' => 'USD',
    ], fxcSplits($business, $usdAccount, '100'), fxcAllocations('purchase_invoice', (int) $invoice->getKey(), '100'), 'fxc-equal-1');

    expect(fxcRealizedJournal($business, (int) $payment->getKey()))->toBeNull();
});

it('posts no realized FX for a base-currency payment', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $payload = fxcInvoicePayload($supplier->getKey(), $warehouse->getKey(), ['currency' => 'EGP']);
    $payload['lines'][0]['product_id'] = $product->getKey();

    post("/businesses/{$business->getKey()}/purchasing/invoices", $payload)->assertRedirect();
    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();
    post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}/post", [
        'idempotency_key' => 'fxc-egp-post-'.$invoice->getKey(),
    ])->assertRedirect();

    $egpAccount = fxcCashAccount($business, 'EGP', '100000.0000');

    $payment = fxcPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '100',
        'currency' => 'EGP',
    ], fxcSplits($business, $egpAccount, '100'), fxcAllocations('purchase_invoice', (int) $invoice->getKey(), '100'), 'fxc-egp-1');

    expect(fxcRealizedJournal($business, (int) $payment->getKey()))->toBeNull();
});

it('posts a realized gain when a USD sales invoice is collected at a higher rate', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxcSalesBusiness();

    $invoice = fxcUsdSalesInvoice($business, $customer, $warehouse, $product, $piece);

    fxcRate($business, $owner, 'USD', '50.25000000', '2026-12-05');

    $usdAccount = fxcCashAccount($business, 'USD', '0.0000');

    $payment = fxcPay($business, $owner, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => '100',
        'currency' => 'USD',
    ], fxcSplits($business, $usdAccount, '100'), fxcAllocations('sales_invoice', (int) $invoice->getKey(), '100'), 'fxc-rec-1');

    // D = 100 x (50.25 - 48.50) = 175.00 gain on a receivable.
    $journal = fxcRealizedJournal($business, (int) $payment->getKey());

    expect($journal)->not->toBeNull()
        ->and(fxcRoleTotals($business, $journal, 'receivables'))->toBe(['debit' => '175.0000', 'credit' => '0.0000'])
        ->and(fxcRoleTotals($business, $journal, 'fx_gain'))->toBe(['debit' => '0.0000', 'credit' => '175.0000']);
});

it('reverses the realized FX journal when the payment is reversed', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxcUsdInvoice($business, $supplier, $warehouse, $product->getKey());

    fxcRate($business, $owner, 'USD', '50.25000000', '2026-12-05');

    $usdAccount = fxcCashAccount($business, 'USD', '100000.0000');

    $payment = fxcPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '100',
        'currency' => 'USD',
    ], fxcSplits($business, $usdAccount, '100'), fxcAllocations('purchase_invoice', (int) $invoice->getKey(), '100'), 'fxc-rev-1');

    expect(fxcRealizedJournal($business, (int) $payment->getKey()))->not->toBeNull();

    $reversal = app(ReversePaymentAction::class)($business, $payment->fresh(), $owner);

    $reversalJournal = fxcRealizedJournal($business, (int) $reversal->getKey());

    expect($reversalJournal)->not->toBeNull()
        ->and(fxcRoleTotals($business, $reversalJournal, 'fx_loss'))->toBe(['debit' => '0.0000', 'credit' => '175.0000'])
        ->and(fxcRoleTotals($business, $reversalJournal, 'payables'))->toBe(['debit' => '175.0000', 'credit' => '0.0000']);

    // The net realized loss in the GL is back to zero.
    $lossAccount = AccountMappingResolver::accountFor($business, 'fx_loss');
    $net = fxcScaled(JournalEntryLine::query()
        ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
        ->where('journal_entries.business_id', $business->getKey())
        ->where('journal_entries.status', JournalEntry::STATUS_POSTED)
        ->where('journal_entry_lines.gl_account_id', $lossAccount->getKey())
        ->selectRaw('COALESCE(SUM(base_debit) - SUM(base_credit), 0) as balance')
        ->value('balance'));

    expect($net)->toBe('0.0000');
});

it('posts a purchase return journal in the invoice currency and rate', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxcUsdInvoice($business, $supplier, $warehouse, $product->getKey());

    $line = $invoice->lines()->firstOrFail();

    $purchaseReturn = app(CreatePurchaseReturnAction::class)($business, $invoice, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'disposition' => 'restock',
        'lines' => [[
            'purchase_invoice_line_id' => $line->getKey(),
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '4',
        ]],
    ], $owner);

    app(PostPurchaseReturnAction::class)($business, $purchaseReturn->fresh(), $owner);

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'purchase_return')
        ->where('source_id', $purchaseReturn->getKey())
        ->firstOrFail();

    expect($journal->currency)->toBe('USD')
        ->and((string) $journal->exchange_rate)->toBe('48.50000000');

    // The payable is reduced by 4 x 25 = 100 USD at the document
    // rate: 4850.00 in base, not 100.00.
    $payables = AccountMappingResolver::accountFor($business, 'payables');
    $debit = fxcScaled(JournalEntryLine::query()
        ->where('journal_entry_id', $journal->getKey())
        ->where('gl_account_id', $payables->getKey())
        ->sum('base_debit'));

    expect($debit)->toBe('4850.0000');
});

it('revalues open payables at period end as an unrealized loss', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    fxcUsdInvoice($business, $supplier, $warehouse, $product->getKey());

    fxcRate($business, $owner, 'USD', '50.25000000', '2026-12-31');

    $result = app(FxRevaluationService::class)->revalue($business, CarbonImmutable::parse('2026-12-31'), $owner);

    expect($result['revaluations'])->toHaveCount(1);

    $revaluation = $result['revaluations'][0];

    expect($revaluation->currency)->toBe('USD')
        ->and((string) $revaluation->rate)->toBe('50.25000000')
        ->and($revaluation->journal_entry_id)->not->toBeNull();

    // Recorded 250 x 48.50 = 12125.00; revalued 250 x 50.25 =
    // 12562.50; the 437.50 rise is an unrealized loss.
    $journal = $revaluation->journalEntry;

    expect($journal->source_type)->toBe('fx_revaluation')
        ->and(fxcRoleTotals($business, $journal, 'fx_loss'))->toBe(['debit' => '437.5000', 'credit' => '0.0000'])
        ->and(fxcRoleTotals($business, $journal, 'payables'))->toBe(['debit' => '0.0000', 'credit' => '437.5000']);
});

it('revalues open receivables at period end as an unrealized gain', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = fxcSalesBusiness();

    fxcUsdSalesInvoice($business, $customer, $warehouse, $product, $piece);

    fxcRate($business, $owner, 'USD', '50.25000000', '2026-12-31');

    $result = app(FxRevaluationService::class)->revalue($business, CarbonImmutable::parse('2026-12-31'), $owner);

    expect($result['revaluations'])->toHaveCount(1);

    $journal = $result['revaluations'][0]->journalEntry;

    // Recorded 100 x 48.50 = 4850.00; revalued 100 x 50.25 =
    // 5025.00; the 175.00 rise is an unrealized gain.
    expect(fxcRoleTotals($business, $journal, 'receivables'))->toBe(['debit' => '175.0000', 'credit' => '0.0000'])
        ->and(fxcRoleTotals($business, $journal, 'fx_gain'))->toBe(['debit' => '0.0000', 'credit' => '175.0000']);
});

it('revalues foreign cash at period end', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $usdAccount = fxcCashAccount($business, 'USD', '0.0000');

    // A USD 100 advance receipt from a customer: the cash GL
    // carries USD 100 at 48.50 (4850.00 in base).
    fxcPay($business, $owner, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => '100',
        'currency' => 'USD',
    ], fxcSplits($business, $usdAccount, '100'), [], 'fxc-cash-1');

    fxcRate($business, $owner, 'USD', '50.25000000', '2026-12-31');

    $result = app(FxRevaluationService::class)->revalue($business, CarbonImmutable::parse('2026-12-31'), $owner);

    expect($result['revaluations'])->toHaveCount(1);

    $journal = $result['revaluations'][0]->journalEntry;

    // Recorded 4850.00; revalued 5025.00; the 175.00 rise is an
    // unrealized gain on cash.
    expect(fxcRoleTotals($business, $journal, 'cash'))->toBe(['debit' => '175.0000', 'credit' => '0.0000'])
        ->and(fxcRoleTotals($business, $journal, 'fx_gain'))->toBe(['debit' => '0.0000', 'credit' => '175.0000']);
});

it('reverses a revaluation the next period and refuses a second reversal', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    fxcUsdInvoice($business, $supplier, $warehouse, $product->getKey());

    fxcRate($business, $owner, 'USD', '50.25000000', '2026-12-31');

    $revaluation = app(FxRevaluationService::class)->revalue($business, CarbonImmutable::parse('2026-12-31'), $owner)['revaluations'][0];

    // The reversal is dated the first day of the next period, so
    // that fiscal year must exist.
    app(GenerateFiscalYearPeriodsAction::class)($business, 2027, $owner);

    $reversal = app(FxRevaluationService::class)->reverse($business, $revaluation->fresh(), $owner);

    expect($reversal)->not->toBeNull()
        ->and($reversal->source_type)->toBe('fx_revaluation_reversal')
        ->and(fxcRoleTotals($business, $reversal, 'fx_loss'))->toBe(['debit' => '0.0000', 'credit' => '437.5000'])
        ->and(fxcRoleTotals($business, $reversal, 'payables'))->toBe(['debit' => '437.5000', 'credit' => '0.0000']);

    $revaluation = $revaluation->fresh();

    expect($revaluation->status)->toBe(FxRevaluation::STATUS_REVERSED)
        ->and($revaluation->reversal_journal_entry_id)->toBe($reversal->getKey())
        ->and($revaluation->reversed_at->format('Y-m-d'))->toBe('2027-01-01');

    // The payables GL is back to the recorded 12125.00.
    $payables = AccountMappingResolver::accountFor($business, 'payables');
    $balance = fxcScaled(JournalEntryLine::query()
        ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
        ->where('journal_entries.business_id', $business->getKey())
        ->where('journal_entries.status', JournalEntry::STATUS_POSTED)
        ->where('journal_entry_lines.gl_account_id', $payables->getKey())
        ->selectRaw('COALESCE(SUM(base_credit) - SUM(base_debit), 0) as balance')
        ->value('balance'));

    expect($balance)->toBe('12125.0000');

    expect(fn () => app(FxRevaluationService::class)->reverse($business, $revaluation->fresh(), $owner))
        ->toThrow(ValidationException::class);
});

it('re-running the same revaluation posts nothing new', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    fxcUsdInvoice($business, $supplier, $warehouse, $product->getKey());

    fxcRate($business, $owner, 'USD', '50.25000000', '2026-12-31');

    $first = app(FxRevaluationService::class)->revalue($business, CarbonImmutable::parse('2026-12-31'), $owner);
    $second = app(FxRevaluationService::class)->revalue($business, CarbonImmutable::parse('2026-12-31'), $owner);

    expect($second['revaluations'])->toHaveCount(1)
        ->and($second['revaluations'][0]->getKey())->toBe($first['revaluations'][0]->getKey())
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'fx_revaluation')->count())->toBe(1);
});

it('refuses a revaluation when no rate is in force for the date', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    // An explicit rate prices the invoice, but no rate is
    // recorded in the history — the revaluation has nothing to
    // price the open balance with.
    $payload = fxcInvoicePayload($supplier->getKey(), $warehouse->getKey());
    $payload['lines'][0]['product_id'] = $product->getKey();
    $payload['exchange_rate'] = '48.50000000';

    post("/businesses/{$business->getKey()}/purchasing/invoices", $payload)->assertRedirect();
    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();
    post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}/post", [
        'idempotency_key' => 'fxc-norate-post-'.$invoice->getKey(),
    ])->assertRedirect();

    expect(fn () => app(FxRevaluationService::class)->revalue($business, CarbonImmutable::parse('2026-12-31'), $owner))
        ->toThrow(ValidationException::class);
});

it('gates the revaluation page on fx.manage', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    actingAs($cashier);
    post("/businesses/{$business->getKey()}/fx-revaluations", ['revalued_at' => '2026-12-05'])
        ->assertForbidden();

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    actingAs($manager);
    post("/businesses/{$business->getKey()}/fx-revaluations", ['revalued_at' => '2026-12-05'])
        ->assertRedirect();
});

it('keeps revaluations tenant-isolated', function (): void {
    [$business, $owner, $warehouse] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    fxcUsdInvoice($business, $supplier, $warehouse, $product->getKey());

    fxcRate($business, $owner, 'USD', '50.25000000', '2026-12-31');

    $revaluation = app(FxRevaluationService::class)->revalue($business, CarbonImmutable::parse('2026-12-31'), $owner)['revaluations'][0];

    [$otherBusiness] = fxcBusiness();

    actingAs($owner);
    patch("/businesses/{$otherBusiness->getKey()}/fx-revaluations/{$revaluation->getKey()}/reverse")
        ->assertNotFound();

    expect(FxRevaluation::query()->where('business_id', $otherBusiness->getKey())->count())->toBe(0);
});

it('revalues foreign cash on the true recorded balance after a reversed foreign manual journal', function (string $usd): void {
    [$business, $owner] = fxcBusiness();
    fxcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $usdAccount = fxcCashAccount($business, 'USD', '0.0000');
    fxcPay($business, $owner, [
        'payment_type' => 'receipt', 'party_type' => 'customer', 'party_id' => $customer->getKey(),
        'total_amount' => '100', 'currency' => 'USD',
    ], fxcSplits($business, $usdAccount, '100'), [], 'fxc-rev-'.$usd);

    $cash = AccountMappingResolver::accountFor($business, 'cashbox');
    $sales = AccountMappingResolver::accountFor($business, 'sales');
    $original = app(CreateManualJournalAction::class)(
        $business, CarbonImmutable::now(), 'USD', '48.50000000', null, [
            ['gl_account_id' => (int) $cash->getKey(), 'debit' => $usd, 'credit' => '0'],
            ['gl_account_id' => (int) $sales->getKey(), 'debit' => '0', 'credit' => $usd],
        ], $owner);
    app(ReverseJournalEntryAction::class)($original, CarbonImmutable::now(), $owner);

    fxcRate($business, $owner, 'USD', '50.25000000', '2026-12-31');
    $result = app(FxRevaluationService::class)->revalue($business, CarbonImmutable::parse('2026-12-31'), $owner);
    $journal = $result['revaluations'][0]->journalEntry;

    expect(fxcRoleTotals($business, $journal, 'cash'))->toBe(['debit' => '175.0000', 'credit' => '0.0000'])
        ->and(fxcRoleTotals($business, $journal, 'fx_gain'))->toBe(['debit' => '0.0000', 'credit' => '175.0000']);
})->with(['10', '25', '7.5', '40', '3']);
