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
use App\Modules\Fx\Services\SupplierBalanceService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\LandedCost\Models\LandedCostDocument;
use App\Modules\LandedCost\Services\LandedCostPostingService;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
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
function ldcBusiness(): array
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

function ldcRate(Business $business, User $actor, string $currency, string $rate, string $from): void
{
    app(RecordExchangeRateAction::class)(
        $business,
        $currency,
        $rate,
        CarbonImmutable::parse($from),
        $actor,
    );
}

/** SQLite returns a SUM without the decimal scale — normalize it. */
function ldcScaled(string|float|int $value): string
{
    return (string) BigDecimal::of((string) $value)->toScale(4);
}

/** The base (debit − credit) balance of a role's GL account. */
function ldcGlBalance(Business $business, string $role): string
{
    $account = AccountMappingResolver::accountFor($business, $role);

    expect($account)->not->toBeNull();

    return ldcScaled(JournalEntryLine::query()
        ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
        ->where('journal_entries.business_id', $business->getKey())
        ->where('journal_entries.status', JournalEntry::STATUS_POSTED)
        ->where('journal_entry_lines.gl_account_id', $account->getKey())
        ->selectRaw('COALESCE(SUM(base_debit) - SUM(base_credit), 0) as balance')
        ->value('balance'));
}

/** The trial balance is balanced: every posted debit has its credit. */
function ldcTrialBalanced(Business $business): void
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

    expect(ldcScaled($debits))->toBe(ldcScaled($credits));
}

/**
 * A business with a USD-priced product (2000.00 a piece in the
 * Retail list), a customer, and USD 48.50 recorded from
 * 2026-12-01. No stock yet — the tests buy it with USD invoices.
 *
 * @return array{0: Business, 1: User, 2: Warehouse, 3: Customer, 4: Product, 5: Unit}
 */
function ldcSalesBusiness(): array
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

    ldcRate($business, $owner, 'USD', '48.50000000', '2026-12-01');

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $warehouse, $customer, $product, $piece];
}

/**
 * A posted purchase invoice. Each line: [productId, unitId|null, quantity, unitCost].
 *
 * @param  list<array{0: int, 1: int|null, 2: string, 3: string}>  $lines
 */
function ldcBuy(Business $business, Supplier $supplier, Warehouse $warehouse, array $lines, string $currency = 'USD'): PurchaseInvoice
{
    $payload = [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'freight_amount' => '0',
        'freight_allocation' => 'by_value',
        'discount_amount' => '0',
        'is_tax_inclusive' => false,
        'notes' => null,
        'currency' => $currency,
        'lines' => array_map(fn (array $line): array => [
            'product_id' => $line[0],
            'variant_id' => null,
            'unit_id' => $line[1],
            'unit_quantity' => $line[2],
            'unit_cost' => $line[3],
            'discount_amount' => '0',
        ], $lines),
    ];

    post("/businesses/{$business->getKey()}/purchasing/invoices", $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();

    post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}/post", [
        'idempotency_key' => 'ldc-post-'.$invoice->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    return $invoice->refresh();
}

/** The auto-receipt created by posting an invoice. */
function ldcReceiptFor(PurchaseInvoice $invoice): PurchaseReceipt
{
    return PurchaseReceipt::query()
        ->where('purchase_invoice_id', $invoice->getKey())
        ->firstOrFail();
}

/** A posted credit sale of $quantity pieces. */
function ldcSell(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity): SalesInvoice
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

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/**
 * Create a landed-cost document over HTTP (draft), then post it
 * over HTTP. Returns the posted document.
 *
 * @param  list<array{component_type: string, amount: string}>  $components
 * @param  list<int>  $receiptIds
 */
function ldcDocument(Business $business, Supplier $supplier, string $method, array $components, array $receiptIds): LandedCostDocument
{
    $response = post("/businesses/{$business->getKey()}/landed-cost", [
        'supplier_id' => $supplier->getKey(),
        'allocation_method' => $method,
        'notes' => null,
        'components' => $components,
        'receipt_ids' => $receiptIds,
    ]);
    $response->assertRedirect()->assertSessionHasNoErrors();

    $document = LandedCostDocument::query()->latest('id')->firstOrFail();

    post("/businesses/{$business->getKey()}/landed-cost/{$document->getKey()}/post")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    return $document->fresh();
}

it('allocates by value and lands the totals exactly', function (): void {
    [$business, $owner, $warehouse, $customer, $productA, $piece] = ldcSalesBusiness();

    $productB = createProduct(['business_id' => $business->getKey()]);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $forwarder = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = ldcBuy($business, $supplier, $warehouse, [
        [$productA->getKey(), $piece->getKey(), '10', '25'],
        [$productB->getKey(), null, '10', '10'],
    ]);

    $document = ldcDocument($business, $forwarder, 'by_value', [
        ['component_type' => 'freight', 'amount' => '1000'],
        ['component_type' => 'customs', 'amount' => '500'],
    ], [ldcReceiptFor($invoice)->getKey()]);

    $allocations = $document->allocations()->orderBy('id')->get();

    expect($allocations)->toHaveCount(2);

    // Value bases: A = 10 x 25 x 48.50 = 12125.00; B = 10 x 10 x 48.50 = 4850.00.
    // A = 1500 x 12125 / 16975 = 1071.4286; B absorbs the remainder = 428.5714.
    expect((string) $allocations[0]->basis_value)->toBe('12125.0000')
        ->and((string) $allocations[0]->allocated_amount)->toBe('1071.4286')
        ->and((string) $allocations[0]->inventory_amount)->toBe('1071.4286')
        ->and((string) $allocations[0]->cogs_amount)->toBe('0.0000')
        ->and((string) $allocations[1]->basis_value)->toBe('4850.0000')
        ->and((string) $allocations[1]->allocated_amount)->toBe('428.5714')
        ->and((string) $allocations[1]->inventory_amount)->toBe('428.5714')
        ->and((string) $allocations[1]->cogs_amount)->toBe('0.0000');

    // The allocations sum exactly to the document total.
    expect(ldcScaled((string) $allocations->reduce(fn (BigDecimal $carry, $allocation) => $carry->plus(BigDecimal::of((string) $allocation->allocated_amount)), BigDecimal::zero())))->toBe('1500.0000');

    // The clearing account nets to zero; inventory and payables carry the total.
    expect(ldcGlBalance($business, 'landed_cost_clearing'))->toBe('0.0000')
        ->and(ldcGlBalance($business, 'inventory'))->toBe('18475.0000')
        ->and(ldcGlBalance($business, 'payables'))->toBe('-18475.0000')
        ->and(ldcGlBalance($business, 'cogs'))->toBe('0.0000');

    // The averages moved by the inventory portion per unit.
    $balanceA = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $productA->getKey(), null);
    $balanceB = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $productB->getKey(), null);

    expect((string) $balanceA->average_cost)->toBe('1319.6429')
        ->and((string) $balanceB->average_cost)->toBe('527.8571');

    ldcTrialBalanced($business);
});

it('allocates by quantity', function (): void {
    [$business, $owner, $warehouse, $customer, $productA, $piece] = ldcSalesBusiness();

    $productB = createProduct(['business_id' => $business->getKey()]);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $forwarder = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = ldcBuy($business, $supplier, $warehouse, [
        [$productA->getKey(), $piece->getKey(), '10', '25'],
        [$productB->getKey(), null, '30', '10'],
    ]);

    $document = ldcDocument($business, $forwarder, 'by_quantity', [
        ['component_type' => 'freight', 'amount' => '1000'],
    ], [ldcReceiptFor($invoice)->getKey()]);

    $allocations = $document->allocations()->orderBy('id')->get();

    expect((string) $allocations[0]->basis_value)->toBe('10.0000')
        ->and((string) $allocations[0]->allocated_amount)->toBe('250.0000')
        ->and((string) $allocations[1]->basis_value)->toBe('30.0000')
        ->and((string) $allocations[1]->allocated_amount)->toBe('750.0000');

    expect(ldcGlBalance($business, 'landed_cost_clearing'))->toBe('0.0000');

    ldcTrialBalanced($business);
});

it('allocates by weight and by volume', function (): void {
    [$business, $owner, $warehouse, $customer, $productA, $piece] = ldcSalesBusiness();

    $productA->update(['weight_kg' => '2.000', 'volume_m3' => '0.010000']);
    $productB = createProduct(['business_id' => $business->getKey()]);
    $productB->update(['weight_kg' => '5.000', 'volume_m3' => '0.030000']);

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $forwarder = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = ldcBuy($business, $supplier, $warehouse, [
        [$productA->getKey(), $piece->getKey(), '10', '25'],
        [$productB->getKey(), null, '10', '10'],
    ]);
    $receiptId = ldcReceiptFor($invoice)->getKey();

    $byWeight = ldcDocument($business, $forwarder, 'by_weight', [
        ['component_type' => 'freight', 'amount' => '1000'],
    ], [$receiptId]);

    $weightAllocations = $byWeight->allocations()->orderBy('id')->get();

    // Weight bases: A = 10 x 2 = 20; B = 10 x 5 = 50.
    expect((string) $weightAllocations[0]->basis_value)->toBe('20.0000')
        ->and((string) $weightAllocations[0]->allocated_amount)->toBe('285.7143')
        ->and((string) $weightAllocations[1]->basis_value)->toBe('50.0000')
        ->and((string) $weightAllocations[1]->allocated_amount)->toBe('714.2857');

    $byVolume = ldcDocument($business, $forwarder, 'by_volume', [
        ['component_type' => 'insurance', 'amount' => '1000'],
    ], [$receiptId]);

    $volumeAllocations = $byVolume->allocations()->orderBy('id')->get();

    // Volume bases: A = 10 x 0.01 = 0.1; B = 10 x 0.03 = 0.3.
    expect((string) $volumeAllocations[0]->basis_value)->toBe('0.1000')
        ->and((string) $volumeAllocations[0]->allocated_amount)->toBe('250.0000')
        ->and((string) $volumeAllocations[1]->basis_value)->toBe('0.3000')
        ->and((string) $volumeAllocations[1]->allocated_amount)->toBe('750.0000');

    ldcTrialBalanced($business);
});

it('allocates the rounding remainder to the last line', function (): void {
    [$business, $owner, $warehouse, $customer, $productA, $piece] = ldcSalesBusiness();

    $productB = createProduct(['business_id' => $business->getKey()]);
    $productC = createProduct(['business_id' => $business->getKey()]);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $forwarder = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = ldcBuy($business, $supplier, $warehouse, [
        [$productA->getKey(), $piece->getKey(), '10', '25'],
        [$productB->getKey(), null, '10', '25'],
        [$productC->getKey(), null, '10', '25'],
    ]);

    $document = ldcDocument($business, $forwarder, 'by_value', [
        ['component_type' => 'freight', 'amount' => '100'],
    ], [ldcReceiptFor($invoice)->getKey()]);

    $allocations = $document->allocations()->orderBy('id')->get();

    expect((string) $allocations[0]->allocated_amount)->toBe('33.3333')
        ->and((string) $allocations[1]->allocated_amount)->toBe('33.3333')
        ->and((string) $allocations[2]->allocated_amount)->toBe('33.3334');

    expect(ldcScaled((string) $allocations->reduce(fn (BigDecimal $carry, $allocation) => $carry->plus(BigDecimal::of((string) $allocation->allocated_amount)), BigDecimal::zero())))->toBe('100.0000');

    ldcTrialBalanced($business);
});

it('splits a partly-sold receipt between inventory and COGS without rewriting the sale', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = ldcSalesBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $forwarder = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = ldcBuy($business, $supplier, $warehouse, [
        [$product->getKey(), $piece->getKey(), '10', '25'],
    ]);

    $sale = ldcSell($business, $customer, $warehouse, $product, $piece, '4');

    $saleJournal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_invoice')
        ->where('source_id', $sale->getKey())
        ->firstOrFail();

    $saleCogsBefore = ldcScaled(JournalEntryLine::query()
        ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
        ->where('journal_entries.id', $saleJournal->getKey())
        ->where('journal_entry_lines.gl_account_id', AccountMappingResolver::accountFor($business, 'cogs')->getKey())
        ->selectRaw('COALESCE(SUM(base_debit) - SUM(base_credit), 0) as balance')
        ->value('balance'));

    expect($saleCogsBefore)->toBe('4850.0000');

    $document = ldcDocument($business, $forwarder, 'by_value', [
        ['component_type' => 'freight', 'amount' => '1000'],
    ], [ldcReceiptFor($invoice)->getKey()]);

    $allocation = $document->allocations()->firstOrFail();

    // 6 of 10 remain: 600 to inventory, 400 to COGS.
    expect((string) $allocation->received_quantity)->toBe('10.000')
        ->and((string) $allocation->remaining_quantity)->toBe('6.000')
        ->and((string) $allocation->sold_quantity)->toBe('4.000')
        ->and((string) $allocation->allocated_amount)->toBe('1000.0000')
        ->and((string) $allocation->inventory_amount)->toBe('600.0000')
        ->and((string) $allocation->cogs_amount)->toBe('400.0000');

    // The original sale journal is untouched; the 400 sits in the allocation journal.
    $saleCogsAfter = ldcScaled(JournalEntryLine::query()
        ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
        ->where('journal_entries.id', $saleJournal->getKey())
        ->where('journal_entry_lines.gl_account_id', AccountMappingResolver::accountFor($business, 'cogs')->getKey())
        ->selectRaw('COALESCE(SUM(base_debit) - SUM(base_credit), 0) as balance')
        ->value('balance'));

    expect($saleCogsAfter)->toBe('4850.0000')
        ->and(ldcGlBalance($business, 'cogs'))->toBe('5250.0000')
        ->and(ldcGlBalance($business, 'inventory'))->toBe('7875.0000')
        ->and(ldcGlBalance($business, 'landed_cost_clearing'))->toBe('0.0000');

    // The average moved by the inventory portion over the remaining 6.
    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);

    expect((string) $balance->average_cost)->toBe('1312.5000');

    ldcTrialBalanced($business);
});

it('accrues a settleable payable to the forwarder and settles it by payment', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = ldcSalesBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $forwarder = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = ldcBuy($business, $supplier, $warehouse, [
        [$product->getKey(), $piece->getKey(), '10', '25'],
    ]);

    $document = ldcDocument($business, $forwarder, 'by_value', [
        ['component_type' => 'freight', 'amount' => '1000'],
    ], [ldcReceiptFor($invoice)->getKey()]);

    $balances = app(SupplierBalanceService::class)->balancesFor($business, $forwarder);

    expect($balances)->toHaveCount(1)
        ->and($balances[0]['currency'])->toBe('EGP')
        ->and(ldcScaled($balances[0]['outstanding']))->toBe('1000.0000');

    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'currency' => 'EGP',
        'opening_balance' => '5000.0000',
    ]);

    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $forwarder->getKey(),
        'total_amount' => '1000.0000',
    ], [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => '1000.0000',
    ]], [[
        'allocatable_type' => 'landed_cost',
        'allocatable_id' => $document->getKey(),
        'allocated_amount' => '1000.0000',
    ]], 'ldc-pay-1', $owner);

    $balances = app(SupplierBalanceService::class)->balancesFor($business, $forwarder);

    expect($balances)->toBe([]);

    ldcTrialBalanced($business);
});

it('refuses to post when the allocation basis is zero', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = ldcSalesBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $forwarder = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = ldcBuy($business, $supplier, $warehouse, [
        [$product->getKey(), $piece->getKey(), '10', '25'],
    ]);

    $response = post("/businesses/{$business->getKey()}/landed-cost", [
        'supplier_id' => $forwarder->getKey(),
        'allocation_method' => 'by_weight',
        'notes' => null,
        'components' => [['component_type' => 'freight', 'amount' => '1000']],
        'receipt_ids' => [ldcReceiptFor($invoice)->getKey()],
    ]);
    $response->assertRedirect()->assertSessionHasNoErrors();

    $document = LandedCostDocument::query()->latest('id')->firstOrFail();

    expect(fn () => app(LandedCostPostingService::class)->post($business, $document, $owner))
        ->toThrow(ValidationException::class);
});

it('cancels by reversal and restores the average', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = ldcSalesBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $forwarder = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = ldcBuy($business, $supplier, $warehouse, [
        [$product->getKey(), $piece->getKey(), '10', '25'],
    ]);

    $document = ldcDocument($business, $forwarder, 'by_value', [
        ['component_type' => 'freight', 'amount' => '1000'],
    ], [ldcReceiptFor($invoice)->getKey()]);

    expect(ldcGlBalance($business, 'inventory'))->toBe('13125.0000');

    patch("/businesses/{$business->getKey()}/landed-cost/{$document->getKey()}/cancel")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $document = $document->fresh();

    expect($document->status)->toBe(LandedCostDocument::STATUS_CANCELLED)
        ->and(ldcGlBalance($business, 'inventory'))->toBe('12125.0000')
        ->and(ldcGlBalance($business, 'payables'))->toBe('-12125.0000')
        ->and(ldcGlBalance($business, 'landed_cost_clearing'))->toBe('0.0000');

    $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null);

    expect((string) $balance->average_cost)->toBe('1212.5000');

    expect(fn () => app(LandedCostPostingService::class)->cancel($business, $document, $owner))
        ->toThrow(ValidationException::class);

    ldcTrialBalanced($business);
});

it('gates the pages on landed_cost.manage and isolates tenants', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = ldcSalesBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $forwarder = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = ldcBuy($business, $supplier, $warehouse, [
        [$product->getKey(), $piece->getKey(), '10', '25'],
    ]);

    $document = ldcDocument($business, $forwarder, 'by_value', [
        ['component_type' => 'freight', 'amount' => '1000'],
    ], [ldcReceiptFor($invoice)->getKey()]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/landed-cost")->assertForbidden();

    [$otherBusiness, $otherOwner, $otherWarehouse] = ldcBusiness();
    actingAs($otherOwner);

    patch("/businesses/{$otherBusiness->getKey()}/landed-cost/{$document->getKey()}/cancel")->assertNotFound();
});

it('batch D: create page receipts carry supplier, rate and weight/volume for filter and preview', function (): void {
    [$business, $owner, $warehouse, $customer, $product, $piece] = ldcSalesBusiness();
    $product->update(['weight_kg' => '2.500', 'volume_m3' => '0.010000']);

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $invoice = ldcBuy($business, $supplier, $warehouse, [
        [$product->getKey(), $piece->getKey(), '10', '25'],
    ]);

    get("/businesses/{$business->getKey()}/landed-cost/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/LandedCost/Create')
            ->where('receipts.0.supplier_id', (int) $supplier->getKey())
            ->where('receipts.0.supplier_name', $supplier->name)
            ->where('receipts.0.lines.0.sku', $product->sku)
            ->where('receipts.0.lines.0.weight_kg', '2.500')
            ->where('receipts.0.lines.0.volume_m3', '0.010000')
            ->has('receipts.0.exchange_rate'));

    $document = ldcDocument($business, $supplier, 'by_value', [
        ['component_type' => 'freight', 'amount' => '100'],
    ], [ldcReceiptFor($invoice)->getKey()]);

    get("/businesses/{$business->getKey()}/landed-cost/{$document->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/LandedCost/Show')
            ->where('document.created_at', '2026-12-05')
            ->where('document.posted_at', '2026-12-05')
            ->where('journals.0.source_type', 'landed_cost_accrual'));

    // The status label is not the flash sentence (duplicate lang keys).
    expect(trans('landed_cost.posted', [], 'ar'))->toBe('مرحَّل')
        ->and(trans('landed_cost.posted_message', [], 'ar'))->toContain('تم ترحيل');
});
