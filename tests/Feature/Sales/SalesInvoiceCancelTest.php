<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\CloseAccountingPeriodAction;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Actions\CreateCableRollAction;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Actions\EnsureWalkInCustomerAction;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\CreditControlService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

/**
 * Cancellation & correction (F8.10, E8.16
 * remainder): a posted invoice cancels via
 * a reversal journal with a reason and a
 * permission — never by editing or deleting
 * it. The reversal is net of posted returns,
 * the stock comes back, allocations reverse
 * into unapplied credit, and the reversal
 * posts in the current open period, never
 * backdated.
 */
beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with one STANDARD product priced 10.00 a piece in the seeded
 * Retail list (10 pieces = 100.00 + 14% tax = 114.00), 100 pieces on hand at
 * 6.00 average cost, a meter product for cable tests, a quarantine warehouse,
 * the default payment methods, a funded instapay account, a regular customer,
 * a walk-in customer, a cashier and a manager.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: Product, 5: Unit, 6: Branch, 7: Warehouse, 8: Warehouse, 9: Customer, 10: Customer, 11: Product, 12: Unit}
 */
function canBusiness(): array
{
    [$product, $piece, $carton] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['tax_class' => 'standard', 'barcode' => '6221234567890']);

    TaxRate::create([
        'business_id' => $business->getKey(),
        'name' => 'ضريبة 14%',
        'rate' => '14',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
    ]);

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
    $quarantine = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'warehouse_type' => Warehouse::TYPE_QUARANTINE,
    ]);

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_INSTAPAY,
        'opening_balance' => '1000.0000',
    ]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $walkIn = app(EnsureWalkInCustomerAction::class)($business);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    [$meterProduct, $meter] = canMeterProduct($business, $retail);

    return [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer, $walkIn, $meterProduct, $meter];
}

/** @return array{0: Product, 1: Unit} */
function canMeterProduct(Business $business, PriceList $list): array
{
    $product = createProduct(['business_id' => $business->getKey(), 'tax_class' => 'standard']);
    $unit = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'متر '.$product->getKey(), 'precision' => 3]);
    assignUnit($product, $unit, 'base', '1');

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'price_list_id' => $list->getKey(),
        'price' => '12.0000',
    ]);

    return [$product, $unit];
}

function canCashbox(Business $business): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->firstOrFail();
}

function canMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

/**
 * A posted invoice for $quantity pieces of the piece product (10.00 each,
 * 14% tax): 10 pieces = 114.00. $paid is the amount paid in the same checkout
 * (null = nothing paid, a credit sale).
 */
function canPostedInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity = '10', ?string $paid = null): SalesInvoice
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
            'payment_method_id' => (int) canMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) canCashbox($business)->getKey(),
            'amount' => $paid,
        ]]
        : [];

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => $splits,
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

function canDraftInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece): SalesInvoice
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ]);
    $response->assertCreated();

    return SalesInvoice::query()->findOrFail((int) $response->json('invoice.id'));
}

/** A posted credit return of $quantity pieces against the invoice. */
function canPostedReturn(Business $business, SalesInvoice $invoice, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity): int
{
    $line = $invoice->lines()->firstOrFail();

    $returnId = (int) postJson("/businesses/{$business->getKey()}/sales/returns", [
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
    ])->assertCreated()->json('salesReturn.id');

    postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/post", [
        'settlement' => 'credit',
    ])->assertOk();

    return $returnId;
}

function canOnHand(Business $business, Warehouse $warehouse, Product $product): string
{
    $balance = StockBalance::balanceFor(
        (int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null,
    );

    return (string) $balance->on_hand;
}

/** The GL balance of one mapped role: credits minus debits, 4dp (credit-normal accounts). */
function canGlBalance(Business $business, string $role): string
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

/** The GL balance of one mapped role: debits minus credits, 4dp (debit-normal accounts). */
function canGlDebitBalance(Business $business, string $role): string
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

/**
 * @param  array<string, mixed>  $payload
 * @return TestResponse<JsonResponse>
 */
function canCancel(Business $business, int $invoiceId, array $payload): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/cancel", $payload);
}

/**
 * @param  array<string, mixed>  $payload
 * @return TestResponse<JsonResponse>
 */
function canCopyCancel(Business $business, int $invoiceId, array $payload): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/copy-and-cancel", $payload);
}

/**
 * A sales order for 10 pieces (the F8.8 payload shape), so a fulfillment
 * can produce a real order-linked invoice. Local copy of the F8.8 test
 * helpers — this file must run standalone, without the orders test file
 * loaded.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function canOrderPayload(Business $business, Branch $branch, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
{
    return array_merge([
        'customer_id' => (int) $customer->getKey(),
        'branch_id' => (int) $branch->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'invoice_discount_amount' => '0',
        'is_tax_inclusive' => false,
        'notes' => 'A test order',
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $unit->getKey(),
                'unit_quantity' => '10',
                'discount_percent' => '0',
                'is_tax_inclusive' => null,
            ],
        ],
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $payload
 * @return TestResponse<JsonResponse>
 */
function canOrderCreate(Business $business, array $payload): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/orders", $payload);
}

/** @return TestResponse<RedirectResponse> */
function canOrderConfirm(Business $business, int $orderId): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/orders/{$orderId}/confirm");
}

/**
 * @param  array<int, array{sales_order_line_id: int, unit_quantity: string}>  $lines
 * @return TestResponse<JsonResponse>
 */
function canOrderFulfill(Business $business, int $orderId, array $lines, string $key): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/orders/{$orderId}/fulfill", [
        'lines' => $lines,
        'idempotency_key' => $key,
    ]);
}

it('cancels a posted invoice: reverses the full journals and stock, records the reason and the reversal', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();
    $invoice = canPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');
    expect(canOnHand($business, $warehouse, $product))->toBe('90.000');

    canCancel($business, (int) $invoice->getKey(), ['cancel_reason' => 'Wrong customer'])->assertOk();

    $cancelled = $invoice->fresh();
    expect($cancelled->status)->toBe(SalesInvoice::STATUS_CANCELLED)
        ->and($cancelled->cancel_reason)->toBe('Wrong customer')
        ->and((int) $cancelled->cancelled_by)->toBe((int) $owner->getKey())
        ->and($cancelled->cancelled_at)->not->toBeNull()
        ->and($cancelled->reversal_journal_entry_id)->not->toBeNull()
        ->and($cancelled->outstandingAmount())->toBe('0.0000')
        ->and(canOnHand($business, $warehouse, $product))->toBe('100.000');

    // The reversal undoes every leg of the original post exactly.
    expect(canGlBalance($business, 'sales'))->toBe('0.0000')
        ->and(canGlBalance($business, 'vat_output'))->toBe('0.0000')
        ->and(canGlDebitBalance($business, 'receivables'))->toBe('0.0000')
        ->and(canGlDebitBalance($business, 'inventory'))->toBe('0.0000')
        ->and(canGlDebitBalance($business, 'cogs'))->toBe('0.0000');

    $journal = $cancelled->reversalJournalEntry;
    expect($journal)->not->toBeNull()
        ->and($journal->source_type)->toBe('sales_invoice_reversal')
        ->and((int) $journal->source_id)->toBe((int) $invoice->getKey());

    $movement = StockMovement::query()
        ->where('business_id', $business->getKey())
        ->where('movement_type', StockMovement::TYPE_SALE_REVERSAL)
        ->firstOrFail();
    expect((string) $movement->unit_quantity)->toBe('10.000')
        ->and((string) $movement->unit_cost)->toBe('6.0000');
});

it('refuses to cancel the same invoice twice', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();
    $invoice = canPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    canCancel($business, (int) $invoice->getKey(), ['cancel_reason' => 'Wrong customer'])->assertOk();
    canCancel($business, (int) $invoice->getKey(), ['cancel_reason' => 'Again'])->assertStatus(422)->assertJsonValidationErrors(['invoice']);
});

it('refuses to cancel a draft invoice', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();
    $invoice = canDraftInvoice($business, $customer, $warehouse, $product, $piece);

    canCancel($business, (int) $invoice->getKey(), ['cancel_reason' => 'Changed my mind'])->assertStatus(422)->assertJsonValidationErrors(['invoice']);
    expect($invoice->fresh()->status)->toBe(SalesInvoice::STATUS_DRAFT);
});

it('requires a cancellation reason', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();
    $invoice = canPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    canCancel($business, (int) $invoice->getKey(), [])->assertStatus(422)->assertJsonValidationErrors(['cancel_reason']);
    expect($invoice->fresh()->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('refuses cancellation to a cashier without the cancel permission', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();
    $invoice = canPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    actingAs($cashier);
    canCancel($business, (int) $invoice->getKey(), ['cancel_reason' => 'Wrong customer'])->assertForbidden();
    expect($invoice->fresh()->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('cancelling a paid invoice reverses the allocations into unapplied credit and creates no refund', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();
    $invoice = canPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.00');
    expect($invoice->fresh()->outstandingAmount())->toBe('0.0000');

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();
    expect(Payment::query()->where('business_id', $business->getKey())->count())->toBe(1);

    canCancel($business, (int) $invoice->getKey(), ['cancel_reason' => 'Wrong customer'])->assertOk();

    expect(PaymentAllocation::query()
        ->where('allocatable_type', 'sales_invoice')
        ->where('allocatable_id', (string) $invoice->getKey())
        ->where('status', PaymentAllocation::STATUS_ACTIVE)
        ->count())->toBe(0)
        ->and($payment->fresh()->unappliedAmount())->toBe('114.0000')
        ->and(Payment::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(canGlDebitBalance($business, 'receivables'))->toBe('0.0000')
        ->and(canGlBalance($business, 'customer_advances'))->toBe('114.0000')
        ->and($invoice->fresh()->outstandingAmount())->toBe('0.0000');
});

it('cancels net of a posted return: only the un-returned remainder reverses', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();
    $invoice = canPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');
    canPostedReturn($business, $invoice, $customer, $warehouse, $product, $piece, '4');
    // The return reverses through the CONTRA account (sales_returns), not
    // through sales itself: sales still shows 100.00 credit, sales_returns
    // 40.00 debit, vat 8.40 credit, receivables 68.40 debit.
    expect(canOnHand($business, $warehouse, $product))->toBe('94.000')
        ->and(canGlBalance($business, 'sales'))->toBe('100.0000')
        ->and(canGlDebitBalance($business, 'sales_returns'))->toBe('40.0000')
        ->and(canGlBalance($business, 'vat_output'))->toBe('8.4000')
        ->and(canGlDebitBalance($business, 'receivables'))->toBe('68.4000');

    canCancel($business, (int) $invoice->getKey(), ['cancel_reason' => 'Whole order was wrong'])->assertOk();

    // Only 6 pieces come back (the other 4 already came back with the
    // return) and only 68.40 reverses (the return already reversed 45.60).
    // Sales ends at 40.00 credit with sales_returns at 40.00 debit — the
    // two net to zero revenue.
    expect(canOnHand($business, $warehouse, $product))->toBe('100.000')
        ->and(canGlBalance($business, 'sales'))->toBe('40.0000')
        ->and(canGlDebitBalance($business, 'sales_returns'))->toBe('40.0000')
        ->and(canGlBalance($business, 'vat_output'))->toBe('0.0000')
        ->and(canGlDebitBalance($business, 'receivables'))->toBe('0.0000')
        ->and(canGlDebitBalance($business, 'inventory'))->toBe('0.0000')
        ->and(canGlDebitBalance($business, 'cogs'))->toBe('0.0000');

    $journal = $invoice->fresh()->reversalJournalEntry;
    expect($journal)->not->toBeNull();

    $salesAccount = AccountMappingResolver::accountFor($business, 'sales');
    $salesDebit = (float) $journal->lines()->where('gl_account_id', $salesAccount->getKey())->sum('debit');
    expect(number_format($salesDebit, 4, '.', ''))->toBe('60.0000');

    $vatAccount = AccountMappingResolver::accountFor($business, 'vat_output');
    $vatDebit = (float) $journal->lines()->where('gl_account_id', $vatAccount->getKey())->sum('debit');
    expect(number_format($vatDebit, 4, '.', ''))->toBe('8.4000');

    $movement = StockMovement::query()
        ->where('business_id', $business->getKey())
        ->where('movement_type', StockMovement::TYPE_SALE_REVERSAL)
        ->firstOrFail();
    expect((string) $movement->unit_quantity)->toBe('6.000')
        ->and((string) $movement->unit_cost)->toBe('6.0000');
});

it('refuses to cancel an invoice with a cut cable line', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer, $walkIn, $meterProduct, $meter] = canBusiness();

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $meterProduct->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0002',
        'unit_quantity' => '100.000',
        'unit_cost' => '5.0000',
    ], $owner);

    $roll = app(CreateCableRollAction::class)($business, $meterProduct, [
        'original_length_m' => '100',
        'total_cost' => '500.0000',
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    $draftId = (int) postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $meterProduct->getKey(),
            'unit_id' => (int) $meter->getKey(),
            'unit_quantity' => '15.000',
            'cable_roll_id' => (int) $roll->getKey(),
        ]],
    ])->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) canMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) canCashbox($business)->getKey(),
            'amount' => '205.2000',
        ]],
    ])->assertStatus(302);

    canCancel($business, $draftId, ['cancel_reason' => 'Wrong cable'])->assertStatus(422)->assertJsonValidationErrors(['invoice']);
    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($roll->fresh()->remaining_length_m)->toBe('85.000');
});

it('refuses to cancel an invoice created by fulfilling a sales order', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();

    $orderId = (int) canOrderCreate($business, canOrderPayload($business, $branch, $warehouse, $customer, $product, $piece))->assertCreated()->json('order.id');
    canOrderConfirm($business, $orderId)->assertStatus(302);

    $order = SalesOrder::query()->findOrFail($orderId);
    $lineId = (int) $order->lines()->firstOrFail()->getKey();

    $invoiceId = (int) canOrderFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '10'],
    ], 'fulfill-1')->assertCreated()->json('invoice.id');

    $invoice = SalesInvoice::query()->findOrFail($invoiceId);
    expect((int) $invoice->sales_order_id)->toBe($orderId)
        ->and($invoice->status)->toBe(SalesInvoice::STATUS_POSTED);

    canCancel($business, $invoiceId, ['cancel_reason' => 'Wrong order'])->assertStatus(422)->assertJsonValidationErrors(['invoice']);
    expect($invoice->fresh()->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('cancels an invoice whose period is closed: the reversal lands in the current open period', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();

    CarbonImmutable::setTestNow('2026-11-15 12:00:00');
    $invoice = canPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    $november = AccountingPeriod::query()
        ->where('business_id', $business->getKey())
        ->whereDate('period_start', '2026-11-01')
        ->firstOrFail();
    app(CloseAccountingPeriodAction::class)($november, $owner);

    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
    canCancel($business, (int) $invoice->getKey(), ['cancel_reason' => 'November sale was wrong'])->assertOk();

    $journal = $invoice->fresh()->reversalJournalEntry;
    expect($journal)->not->toBeNull()
        ->and($journal->period->period_start->format('Y-m'))->toBe('2026-12');
});

it('refuses to cancel when the current period is closed', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();
    $invoice = canPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    $december = AccountingPeriod::query()
        ->where('business_id', $business->getKey())
        ->whereDate('period_start', '2026-12-01')
        ->firstOrFail();
    app(CloseAccountingPeriodAction::class)($december, $owner);

    canCancel($business, (int) $invoice->getKey(), ['cancel_reason' => 'Wrong customer'])->assertStatus(422)->assertJsonValidationErrors(['period']);
    expect($invoice->fresh()->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('copies and cancels: a new draft with the same lines and a new number, the original cancelled', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();
    $invoice = canPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    $response = canCopyCancel($business, (int) $invoice->getKey(), ['cancel_reason' => 'Wrong quantities']);
    $response->assertCreated();

    $copy = SalesInvoice::query()->findOrFail((int) $response->json('copy.id'));
    expect($copy->status)->toBe(SalesInvoice::STATUS_DRAFT)
        ->and($copy->document_number)->not->toBe($invoice->document_number)
        ->and((int) $copy->copied_from_invoice_id)->toBe((int) $invoice->getKey())
        ->and((int) $copy->customer_id)->toBe((int) $customer->getKey())
        ->and($copy->lines()->count())->toBe(1)
        ->and((string) $copy->lines()->firstOrFail()->unit_quantity)->toBe('10.000');

    $cancelled = $invoice->fresh();
    expect($cancelled->status)->toBe(SalesInvoice::STATUS_CANCELLED)
        ->and($cancelled->reversal_journal_entry_id)->not->toBeNull();

    // The copy posts later like any draft.
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$copy->getKey()}/post", [
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(302);
    expect($copy->fresh()->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('copy and cancel refuses a cable invoice and creates no copy', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer, $walkIn, $meterProduct, $meter] = canBusiness();

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $meterProduct->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0002',
        'unit_quantity' => '100.000',
        'unit_cost' => '5.0000',
    ], $owner);

    $roll = app(CreateCableRollAction::class)($business, $meterProduct, [
        'original_length_m' => '100',
        'total_cost' => '500.0000',
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    $draftId = (int) postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $meterProduct->getKey(),
            'unit_id' => (int) $meter->getKey(),
            'unit_quantity' => '15.000',
            'cable_roll_id' => (int) $roll->getKey(),
        ]],
    ])->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) canMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) canCashbox($business)->getKey(),
            'amount' => '205.2000',
        ]],
    ])->assertStatus(302);

    canCopyCancel($business, $draftId, ['cancel_reason' => 'Wrong cable'])->assertStatus(422)->assertJsonValidationErrors(['invoice']);
    expect(SalesInvoice::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('excludes a cancelled invoice from payment allocation and from credit outstanding', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();
    $invoice = canPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');
    expect(app(CreditControlService::class)->outstandingFor($business, $customer)->__toString())->toBe('114.0000');
    expect(AllocatableDocumentRegistry::resolve($business, 'sales_invoice', $invoice->getKey()))->not->toBeNull();

    canCancel($business, (int) $invoice->getKey(), ['cancel_reason' => 'Wrong customer'])->assertOk();

    expect(AllocatableDocumentRegistry::resolve($business, 'sales_invoice', $invoice->getKey()))->toBeNull()
        ->and(AllocatableDocumentRegistry::listForParty($business, 'customer', (int) $customer->getKey()))->toBe([])
        ->and(app(CreditControlService::class)->outstandingFor($business, $customer)->__toString())->toBe('0');
});

it('reverses the receipt of a cancelled sale against the posted cash leg and the reclassified advance', function (string $paid) {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = canBusiness();
    $invoice = canPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', $paid);
    $original = Payment::query()->where('business_id', $business->id)->firstOrFail();
    canCancel($business, $invoice->id, ['cancel_reason' => 'Isolated QA'])->assertOk();
    $receipt = \App\Modules\Accounting\Models\JournalEntry::query()->where('business_id', $business->id)->where('source_type', 'payment')->where('source_id', $original->id)->firstOrFail();
    $cash = \App\Modules\Accounting\Support\AccountMappingResolver::accountFor($business, 'cashbox');
    // Deliberately change the current role mapping. The actual historical
    // cash posting must remain the source even after the mapping changes.
    $bank = \App\Modules\Accounting\Support\AccountMappingResolver::accountFor($business, 'bank_account');
    \App\Modules\Accounting\Models\AccountMapping::query()->where('business_id', $business->id)->where('system_role', 'cashbox')->update(['gl_account_id' => $bank->id]);
    $reversed = app(\App\Modules\Payments\Actions\ReversePaymentAction::class)($business, $original->fresh(), $owner);
    $reversal = \App\Modules\Accounting\Models\JournalEntry::query()->where('business_id', $business->id)->where('source_type', 'payment')->where('source_id', $reversed->id)->firstOrFail();
    expect($receipt->lines()->where('gl_account_id', $cash->id)->sum('debit'))->toEqual((float) $paid)
        ->and($reversal->lines()->where('gl_account_id', $cash->id)->sum('credit'))->toEqual((float) $paid)
        ->and($reversal->lines()->where('gl_account_id', $bank->id)->count())->toBe(0)
        ->and(canGlDebitBalance($business, 'receivables'))->toBe('0.0000')
        ->and(canGlBalance($business, 'customer_advances'))->toBe('0.0000')
        ->and(app(\App\Modules\Parties\Services\PartyBalanceService::class)->forParty($business, 'customer', $customer->id)['balance'])->toBe('0.0000');
})->with(['114.00', '57.00', '20.00', '100.00', '10.00']);
