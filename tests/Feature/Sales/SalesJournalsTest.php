<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

/**
 * Sales journals (F8.12): the sale, the receipt, the return and the
 * cancellation post the matrix legs (Dr Cash/Account or Receivable /
 * Cr Sales + VAT output; Dr COGS / Cr Inventory), and the receivables
 * sub-ledger, the inventory GL and the stock value reconcile at every
 * step. Verification-only: every journal here is posted by F8.2,
 * F5.6, F8.9 and F8.10 — a failure here means a fix in the owning
 * feature, not here.
 */
beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with one product priced 10.00 a piece in the seeded Retail
 * list, the default payment methods, a funded cashbox and instapay
 * account, a regular customer, a cashier and a manager. The product
 * has NO tax class yet and NO tax rate exists: the purchase posts
 * first (exactly 600.00, no input VAT), and jouSetupTax() arms the
 * 14% sale tax afterwards.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: Product, 5: Unit, 6: Branch, 7: Warehouse, 8: Customer, 9: PriceList}
 */
function jouBusiness(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['barcode' => '6221234567890']);

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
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

    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_INSTAPAY,
        'opening_balance' => '1000.0000',
    ]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $customer, $retail];
}

/** Arms the 14% sale tax AFTER the purchase has posted. */
function jouSetupTax(Business $business, Product $product): void
{
    $product->update(['tax_class' => 'standard']);

    TaxRate::create([
        'business_id' => $business->getKey(),
        'name' => 'ضريبة 14%',
        'rate' => '14',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
    ]);
}

/** Buys 100 pieces at 6.00 (exactly 600.00, no VAT) via a purchase invoice. */
function jouBuy(Business $business, User $owner, Supplier $supplier, Warehouse $warehouse, Product $product, Unit $piece): void
{
    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'freight_amount' => '0',
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '100',
            'unit_cost' => '6.0000',
        ]],
    ], $owner);

    app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'jou-buy-'.$invoice->getKey(), $owner);
}

function jouMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

function jouAccount(Business $business, string $type): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', $type)
        ->firstOrFail();
}

/**
 * A posted invoice for $quantity pieces of the piece product (10.00 each,
 * 14% tax): 10 pieces = 114.00. $paid is the amount paid in the same checkout
 * (null = nothing paid, a credit sale).
 */
function jouPostedInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity = '10', ?string $paid = null): SalesInvoice
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => $quantity,
        ]],
    ]);
    $response->assertCreated();
    $invoiceId = (int) $response->json('invoice.id');

    $splits = $paid !== null
        ? [[
            'payment_method_id' => (int) jouMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) jouAccount($business, CashAccount::TYPE_CASHBOX)->getKey(),
            'amount' => $paid,
        ]]
        : [];

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => $splits,
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A receipt of $amount against the invoice, from the instapay account. */
function jouReceive(Business $business, User $owner, Customer $customer, SalesInvoice $invoice, string $amount, string $key): void
{
    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => $amount,
    ], [[
        'payment_method_id' => jouMethod($business, 'instapay')->getKey(),
        'cash_account_id' => jouAccount($business, CashAccount::TYPE_INSTAPAY)->getKey(),
        'amount' => $amount,
        // Non-cash methods require a reference (F5.6).
        'external_reference' => 'INSTAPAY-REF-1',
    ]], [[
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => $amount,
    ]], $key, $owner);
}

/** A posted linked return of $quantity pieces against the invoice, settled as credit. */
function jouReturnPosted(Business $business, SalesInvoice $invoice, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity): void
{
    $line = $invoice->lines()->firstOrFail();

    $response = postJson("/businesses/{$business->getKey()}/sales/returns", [
        'sales_invoice_id' => (int) $invoice->getKey(),
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'disposition' => 'restock',
        'reason' => 'Customer changed their mind',
        'lines' => [[
            'sales_invoice_line_id' => (int) $line->getKey(),
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => $quantity,
        ]],
    ]);
    $response->assertCreated();

    postJson("/businesses/{$business->getKey()}/sales/returns/".(int) $response->json('salesReturn.id').'/post', [
        'settlement' => 'credit',
    ])->assertOk();
}

/** The GL balance of one mapped role: credits minus debits, 4dp (credit-normal roles). */
function jouGlCredit(Business $business, string $role): string
{
    $account = AccountMappingResolver::accountFor($business, $role);

    $lines = JournalEntryLine::query()
        ->whereHas('entry', fn ($query) => $query->where('business_id', $business->getKey()))
        ->where('gl_account_id', $account->getKey())
        ->get(['debit', 'credit']);

    $credit = $lines->sum(fn ($line) => (float) $line->credit);
    $debit = $lines->sum(fn ($line) => (float) $line->debit);

    return number_format($credit - $debit, 4, '.', '');
}

/** The GL balance of one mapped role: debits minus credits, 4dp (debit-normal roles). */
function jouGlDebit(Business $business, string $role): string
{
    $account = AccountMappingResolver::accountFor($business, $role);

    $lines = JournalEntryLine::query()
        ->whereHas('entry', fn ($query) => $query->where('business_id', $business->getKey()))
        ->where('gl_account_id', $account->getKey())
        ->get(['debit', 'credit']);

    $credit = $lines->sum(fn ($line) => (float) $line->credit);
    $debit = $lines->sum(fn ($line) => (float) $line->debit);

    return number_format($debit - $credit, 4, '.', '');
}

/** The receivables sub-ledger: the outstanding of every posted invoice. */
function jouReceivablesSubledger(Business $business): string
{
    $total = 0.0;

    foreach (SalesInvoice::query()->where('business_id', $business->getKey())->where('status', SalesInvoice::STATUS_POSTED)->get() as $invoice) {
        $total += (float) $invoice->outstandingAmount();
    }

    return number_format($total, 4, '.', '');
}

/** The stock value of one product in one warehouse: on-hand × average cost. */
function jouStockValue(Business $business, Warehouse $warehouse, Product $product): string
{
    $balance = StockBalance::balanceFor(
        (int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null,
    );

    return number_format((float) $balance->on_hand * (float) $balance->average_cost, 4, '.', '');
}

it('keeps receivables, inventory and the revenue accounts reconciled through buy, sale, receipt, return and cancel (F8.12)', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $customer, $retail] = jouBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    actingAs($owner);

    // 1. Buy 100 pieces at 6.00: Dr inventory 600 / Cr payables 600.
    jouBuy($business, $owner, $supplier, $warehouse, $product, $piece);

    expect(jouGlDebit($business, 'inventory'))->toBe('600.0000')
        ->and(jouGlCredit($business, 'payables'))->toBe('600.0000')
        ->and(jouStockValue($business, $warehouse, $product))->toBe('600.0000')
        ->and(jouReceivablesSubledger($business))->toBe('0.0000')
        ->and(jouGlDebit($business, 'receivables'))->toBe('0.0000');

    // 2. Credit sale of 10 pieces (114.00): Dr receivables 114 / Cr sales
    // 100 + Cr VAT 14; Dr COGS 60 / Cr inventory 60.
    jouSetupTax($business, $product);
    $invoice = jouPostedInvoice($business, $customer, $warehouse, $product, $piece);

    expect(jouGlDebit($business, 'receivables'))->toBe('114.0000')
        ->and(jouReceivablesSubledger($business))->toBe('114.0000')
        ->and(jouGlCredit($business, 'sales'))->toBe('100.0000')
        ->and(jouGlCredit($business, 'vat_output'))->toBe('14.0000')
        ->and(jouGlDebit($business, 'cogs'))->toBe('60.0000')
        ->and(jouGlDebit($business, 'inventory'))->toBe('540.0000')
        ->and(jouStockValue($business, $warehouse, $product))->toBe('540.0000')
        ->and(jouGlCredit($business, 'payables'))->toBe('600.0000');

    // 3. A partial receipt of 50.00 from instapay: Dr instapay 50 /
    // Cr receivables 50.
    jouReceive($business, $owner, $customer, $invoice, '50.0000', 'jou-receipt-1');

    expect(jouGlDebit($business, 'receivables'))->toBe('64.0000')
        ->and(jouReceivablesSubledger($business))->toBe('64.0000')
        ->and(jouGlCredit($business, 'sales'))->toBe('100.0000')
        ->and(jouGlDebit($business, 'inventory'))->toBe('540.0000')
        ->and(jouStockValue($business, $warehouse, $product))->toBe('540.0000');

    // 4. A 4-piece credit return (45.60): Dr sales_returns 40 + Dr VAT
    // 5.60 / Cr receivables 45.60; Dr inventory 24 / Cr COGS 24.
    jouReturnPosted($business, $invoice, $customer, $warehouse, $product, $piece, '4');

    expect(jouGlDebit($business, 'receivables'))->toBe('18.4000')
        ->and(jouReceivablesSubledger($business))->toBe('18.4000')
        ->and(jouGlCredit($business, 'sales'))->toBe('100.0000')
        ->and(jouGlDebit($business, 'sales_returns'))->toBe('40.0000')
        ->and(jouGlCredit($business, 'vat_output'))->toBe('8.4000')
        ->and(jouGlDebit($business, 'cogs'))->toBe('36.0000')
        ->and(jouGlDebit($business, 'inventory'))->toBe('564.0000')
        ->and(jouStockValue($business, $warehouse, $product))->toBe('564.0000');

    // 5. Cancel the remainder: the net reversal (68.40) debits sales 60
    // + VAT 8.40 and credits receivables 18.40 + advances 50.00; the
    // stock comes back (Dr inventory 36 / Cr COGS 36). The revenue nets
    // to zero (sales 40.00 credit against sales_returns 40.00 debit),
    // the VAT and COGS net to zero, the receivables are zero, and the
    // unapplied 50.00 sits in customer advances.
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/cancel", [
        'cancel_reason' => 'Wrong customer',
    ])->assertOk();

    expect(jouGlDebit($business, 'receivables'))->toBe('0.0000')
        ->and(jouReceivablesSubledger($business))->toBe('0.0000')
        ->and(jouGlCredit($business, 'sales'))->toBe('40.0000')
        ->and(jouGlDebit($business, 'sales_returns'))->toBe('40.0000')
        ->and(jouGlCredit($business, 'vat_output'))->toBe('0.0000')
        ->and(jouGlDebit($business, 'cogs'))->toBe('0.0000')
        ->and(jouGlDebit($business, 'inventory'))->toBe('600.0000')
        ->and(jouStockValue($business, $warehouse, $product))->toBe('600.0000')
        ->and(jouGlCredit($business, 'payables'))->toBe('600.0000')
        ->and(jouGlCredit($business, 'customer_advances'))->toBe('50.0000');

    // Every journal in the business balances.
    foreach (JournalEntry::query()->where('business_id', $business->getKey())->get() as $entry) {
        $debit = $entry->lines()->sum('debit');
        $credit = $entry->lines()->sum('credit');

        expect(number_format((float) $debit - (float) $credit, 4, '.', ''))->toBe('0.0000');
    }
});

it('posts a fully-paid cash sale settled in full (F8.12)', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $customer, $retail] = jouBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    actingAs($owner);

    jouBuy($business, $owner, $supplier, $warehouse, $product, $piece);
    jouSetupTax($business, $product);

    $invoice = jouPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.0000');

    expect($invoice->fresh()->outstandingAmount())->toBe('0.0000')
        ->and(jouGlDebit($business, 'receivables'))->toBe('0.0000')
        ->and(jouGlCredit($business, 'sales'))->toBe('100.0000')
        ->and(jouGlCredit($business, 'vat_output'))->toBe('14.0000')
        ->and(jouGlDebit($business, 'cogs'))->toBe('60.0000')
        ->and(jouGlDebit($business, 'inventory'))->toBe('540.0000')
        ->and(jouStockValue($business, $warehouse, $product))->toBe('540.0000');

    // The checkout's payment journal settles the receivable in full:
    // Dr the cashbox's account 114.00 / Cr receivables 114.00.
    $paymentEntry = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->firstOrFail();

    $receivablesId = (int) AccountMappingResolver::accountFor($business, 'receivables')->getKey();
    $legs = $paymentEntry->lines()->get();
    $creditLeg = $legs->first(fn (JournalEntryLine $line): bool => (float) $line->credit > 0);

    expect($legs)->toHaveCount(2)
        ->and($legs->sum(fn (JournalEntryLine $line): float => (float) $line->debit))->toBe(114.0)
        ->and($legs->sum(fn (JournalEntryLine $line): float => (float) $line->credit))->toBe(114.0)
        ->and((int) $creditLeg->gl_account_id)->toBe($receivablesId);
});

it('posts the sale journal with the exact matrix legs in the open period (F8.12)', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $customer, $retail] = jouBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    actingAs($owner);

    jouBuy($business, $owner, $supplier, $warehouse, $product, $piece);
    jouSetupTax($business, $product);

    $invoice = jouPostedInvoice($business, $customer, $warehouse, $product, $piece);

    $journal = $invoice->fresh()->journalEntry();
    expect($journal)->not->toBeNull()
        ->and($journal->source_type)->toBe('sales_invoice')
        ->and($journal->period->period_start->toDateString())->toBe('2026-12-01');

    $legs = [];
    foreach ($journal->lines()->with('account')->get() as $line) {
        $legs[] = [
            'code' => (string) $line->account->code,
            'debit' => (string) $line->debit,
            'credit' => (string) $line->credit,
        ];
    }

    $leg = fn (string $code): ?array => collect($legs)->firstWhere('code', $code);

    // Dr receivables 114.00 / Cr sales 100.00 + Cr VAT 14.00;
    // Dr COGS 60.00 / Cr inventory 60.00.
    expect($legs)->toHaveCount(5)
        ->and($leg('1210'))->toBe(['code' => '1210', 'debit' => '114.0000', 'credit' => '0.0000'])
        ->and($leg('4100'))->toBe(['code' => '4100', 'debit' => '0.0000', 'credit' => '100.0000'])
        ->and($leg('2410'))->toBe(['code' => '2410', 'debit' => '0.0000', 'credit' => '14.0000'])
        ->and($leg('5100'))->toBe(['code' => '5100', 'debit' => '60.0000', 'credit' => '0.0000'])
        ->and($leg('1310'))->toBe(['code' => '1310', 'debit' => '0.0000', 'credit' => '60.0000']);
});
