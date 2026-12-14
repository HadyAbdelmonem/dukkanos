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
use App\Modules\Business\Models\CashAccountMovement;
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
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\SalesReturnReferenceResolver;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * Sales returns & exchange (F8.9, E8.13/E8.14/E8.15): a return is its own
 * document (draft → posted), the value/cost/tax are recomputed server-side
 * from the linked invoice line, the returnable quantity is capped, the
 * disposition decides the stock movement, and the settlement (credit /
 * refund / offset) decides where the money goes.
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
function retBusiness(): array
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

    [$meterProduct, $meter] = retMeterProduct($business, $retail);

    return [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer, $walkIn, $meterProduct, $meter];
}

/** @return array{0: Product, 1: Unit} */
function retMeterProduct(Business $business, PriceList $list): array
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

function retCashbox(Business $business): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->firstOrFail();
}

function retAccount(Business $business, string $type): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', $type)
        ->firstOrFail();
}

function retMethod(Business $business, string $code): PaymentMethod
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
function retPostedInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity = '10', ?string $paid = null): SalesInvoice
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
            'payment_method_id' => (int) retMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) retCashbox($business)->getKey(),
            'amount' => $paid,
        ]]
        : [];

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => $splits,
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

function retOnHand(Business $business, Warehouse $warehouse, Product $product): string
{
    $balance = StockBalance::balanceFor(
        (int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null,
    );

    return (string) $balance->on_hand;
}

/**
 * @param  array<string, mixed>  $payload
 * @return TestResponse<JsonResponse>
 */
function retCreate(Business $business, array $payload): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/returns", $payload);
}

/**
 * @param  array<string, mixed>  $payload
 * @return TestResponse<JsonResponse>
 */
function retPost(Business $business, int $returnId, array $payload = []): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/post", $payload);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function retLinkedPayload(SalesInvoice $invoice, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece, string $quantity, array $overrides = []): array
{
    $line = $invoice->lines()->firstOrFail();

    return array_merge([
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
    ], $overrides);
}

/** The GL balance of one mapped role: credits minus debits, 4dp (credit-normal accounts). */
function retGlBalance(Business $business, string $role): string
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
function retGlDebitBalance(Business $business, string $role): string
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

it('creates a linked return draft with the value, tax, and cost computed from the invoice line', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.0000');

    $response = retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '4'));

    $response->assertCreated();
    $returnId = (int) $response->json('salesReturn.id');

    $salesReturn = SalesReturn::query()->findOrFail($returnId);
    expect($salesReturn->status)->toBe(SalesReturn::STATUS_DRAFT)
        ->and($salesReturn->return_type)->toBe(SalesReturn::TYPE_LINKED)
        ->and($salesReturn->document_number)->toStartWith('SRT-')
        // 4 of 10 pieces: 40.00 net + 5.60 tax = 45.60, cost 4 x 6.00.
        ->and($salesReturn->subtotal_amount)->toBe('40.0000')
        ->and($salesReturn->tax_amount)->toBe('5.6000')
        ->and($salesReturn->total_amount)->toBe('45.6000');

    $line = $salesReturn->lines()->firstOrFail();
    expect($line->value_amount)->toBe('40.0000')
        ->and($line->tax_amount)->toBe('5.60')
        ->and($line->cost_amount)->toBe('24.0000')
        ->and($line->line_total)->toBe('45.6000')
        ->and($line->cost_snapshot)->toBe('6.0000');
});

it('refuses a linked return above the quantity sold', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.0000');

    retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '11'))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['lines']);
});

it('caps a second return at what is left after the first posted return', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.0000');

    $firstId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '7'))->json('salesReturn.id');
    retPost($business, $firstId, ['settlement' => 'credit'])->assertOk();

    // 7 of 10 are gone; only 3 remain returnable.
    retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '4'))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['lines']);

    $secondId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '3'))->json('salesReturn.id');
    expect($secondId)->toBeGreaterThan(0);
});

it('refuses a linked return against a draft invoice', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();

    $draftId = (int) postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
        ]],
    ])->json('invoice.id');
    $draft = SalesInvoice::query()->findOrFail($draftId);

    retCreate($business, retLinkedPayload($draft, $customer, $warehouse, $product, $piece, '1'))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['invoice']);
});

it('posts a credit return: restocks, reverses revenue, discount, tax, and COGS, and shrinks the outstanding', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    // A credit sale: nothing paid, the invoice owes the full 114.00.
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');
    expect(retOnHand($business, $warehouse, $product))->toBe('90.000');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '4'))->json('salesReturn.id');

    retPost($business, $returnId, ['settlement' => 'credit'])->assertOk();

    $salesReturn = SalesReturn::query()->findOrFail($returnId);
    expect($salesReturn->status)->toBe(SalesReturn::STATUS_POSTED)
        ->and(retOnHand($business, $warehouse, $product))->toBe('94.000')
        ->and($invoice->fresh()->outstandingAmount())->toBe('68.4000');

    // The return journal: Dr sales_returns 40.00 + Dr vat_output 5.60 /
    // Cr receivables 45.60; Dr inventory 24.00 / Cr cogs 24.00. (The
    // purchase receipt posts no journal, so the inventory balance starts
    // at the sale's 60.00 credit: -60.00 before the return, -36.00 after.)
    expect(retGlDebitBalance($business, 'sales_returns'))->toBe('40.0000')
        ->and(retGlDebitBalance($business, 'vat_output'))->toBe('-8.4000')
        ->and(retGlDebitBalance($business, 'receivables'))->toBe('68.4000')
        ->and(retGlDebitBalance($business, 'inventory'))->toBe('-36.0000')
        ->and(retGlDebitBalance($business, 'cogs'))->toBe('36.0000');

    $movement = StockMovement::query()
        ->where('business_id', $business->getKey())
        ->where('movement_type', StockMovement::TYPE_SALES_RETURN)
        ->firstOrFail();
    expect((string) $movement->unit_quantity)->toBe('4.000')
        ->and((string) $movement->unit_cost)->toBe('6.0000');
});

it('refuses to post the same return twice', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '2'))->json('salesReturn.id');
    retPost($business, $returnId, ['settlement' => 'credit'])->assertOk();

    retPost($business, $returnId, ['settlement' => 'credit'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
});

it('posts a refund return from the explicit account and caps it at what the customer paid', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    // Only 50.00 of the 114.00 was paid.
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '50.0000');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '10'))->json('salesReturn.id');

    retPost($business, $returnId, [
        'settlement' => 'refund',
        'cash_account_id' => (int) retAccount($business, CashAccount::TYPE_INSTAPAY)->getKey(),
        'payment_method_id' => (int) retMethod($business, 'instapay')->getKey(),
    ])->assertOk();

    $salesReturn = SalesReturn::query()->findOrFail($returnId);
    expect($salesReturn->status)->toBe(SalesReturn::STATUS_POSTED)
        ->and($salesReturn->refund_payment_id)->not->toBeNull();

    // A partial refund is correct: the 114.00 return refunds only the 50.00
    // paid; the unpaid 64.00 simply cancels debt.
    $refund = Payment::query()->findOrFail($salesReturn->refund_payment_id);
    expect($refund->payment_type)->toBe(Payment::TYPE_PAYMENT)
        ->and($refund->total_amount)->toBe('50.0000')
        ->and((int) $refund->sales_return_id)->toBe($returnId);

    $split = $refund->splits()->firstOrFail();
    expect((int) $split->cash_account_id)->toBe((int) retAccount($business, CashAccount::TYPE_INSTAPAY)->getKey())
        ->and($split->verification_status)->toBe('staff_recorded');

    $movement = CashAccountMovement::query()
        ->where('cash_account_id', retAccount($business, CashAccount::TYPE_INSTAPAY)->getKey())
        ->where('movement_type', 'customer_refund')
        ->firstOrFail();
    expect((string) $movement->signed_amount)->toBe('-50.0000');
});

it('refuses a refund when nothing was paid on the linked invoice', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '2'))->json('salesReturn.id');

    retPost($business, $returnId, [
        'settlement' => 'refund',
        'cash_account_id' => (int) retAccount($business, CashAccount::TYPE_INSTAPAY)->getKey(),
        'payment_method_id' => (int) retMethod($business, 'instapay')->getKey(),
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['settlement']);
});

it('posts an offset return against another posted invoice of the same customer', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');
    $target = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '4'))->json('salesReturn.id');

    retPost($business, $returnId, [
        'settlement' => 'offset',
        'applied_to_invoice_id' => (int) $target->getKey(),
    ])->assertOk();

    $salesReturn = SalesReturn::query()->findOrFail($returnId);
    expect($salesReturn->status)->toBe(SalesReturn::STATUS_POSTED)
        ->and((int) $salesReturn->applied_to_invoice_id)->toBe((int) $target->getKey())
        ->and($salesReturn->applied_amount)->toBe('45.6000')
        // The credit moved to the target: the target owes 68.40, and the
        // linked invoice still owes its full 114.00 (the offset took the
        // whole return value away from it).
        ->and($target->fresh()->outstandingAmount())->toBe('68.4000')
        ->and($invoice->fresh()->outstandingAmount())->toBe('114.0000');
});

it('refuses an offset against the linked invoice itself', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '2'))->json('salesReturn.id');

    retPost($business, $returnId, [
        'settlement' => 'offset',
        'applied_to_invoice_id' => (int) $invoice->getKey(),
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['applied_to_invoice_id']);
});

it('posts a damaged return with no stock movement and no COGS reversal', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '4', [
        'disposition' => 'damaged',
    ]))->json('salesReturn.id');

    retPost($business, $returnId, ['settlement' => 'credit'])->assertOk();

    expect(retOnHand($business, $warehouse, $product))->toBe('90.000')
        ->and(StockMovement::query()->where('business_id', $business->getKey())->where('movement_type', StockMovement::TYPE_SALES_RETURN)->count())->toBe(0)
        // Revenue and tax still reverse; COGS does not.
        ->and(retGlDebitBalance($business, 'sales_returns'))->toBe('40.0000')
        ->and(retGlDebitBalance($business, 'cogs'))->toBe('60.0000');
});

it('posts a quarantine return into the quarantine warehouse, not the selling one', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '4', [
        'disposition' => 'quarantine',
        'quarantine_warehouse_id' => (int) $quarantine->getKey(),
    ]))->json('salesReturn.id');

    retPost($business, $returnId, ['settlement' => 'credit'])->assertOk();

    expect(retOnHand($business, $warehouse, $product))->toBe('90.000')
        ->and(retOnHand($business, $quarantine, $product))->toBe('4.000');
});

it('refuses a quarantine return without a quarantine warehouse', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10');

    retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '2', [
        'disposition' => 'quarantine',
    ]))->assertStatus(422)
        ->assertJsonValidationErrors(['quarantine_warehouse_id']);
});

it('returns a cable line only as damaged', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer, $walkIn, $meterProduct, $meter] = retBusiness();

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
            'payment_method_id' => (int) retMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) retCashbox($business)->getKey(),
            'amount' => '205.2000',
        ]],
    ])->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    $line = $invoice->lines()->firstOrFail();

    $payload = [
        'sales_invoice_id' => (int) $invoice->getKey(),
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'disposition' => 'restock',
        'reason' => 'Cut cable came back',
        'lines' => [[
            'sales_invoice_line_id' => (int) $line->getKey(),
            'product_id' => (int) $meterProduct->getKey(),
            'unit_id' => (int) $meter->getKey(),
            'unit_quantity' => '5.000',
        ]],
    ];

    retCreate($business, $payload)->assertStatus(422)->assertJsonValidationErrors(['lines']);

    $payload['disposition'] = 'damaged';
    $returnId = (int) retCreate($business, $payload)->json('salesReturn.id');
    retPost($business, $returnId, ['settlement' => 'credit'])->assertOk();

    // Cut cable never comes back: no stock movement at all.
    expect(StockMovement::query()->where('business_id', $business->getKey())->where('movement_type', StockMovement::TYPE_SALES_RETURN)->count())->toBe(0)
        ->and($roll->fresh()->remaining_length_m)->toBe('85.000');
});

it('forces a walk-in return to a refund', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer, $walkIn] = retBusiness();
    $invoice = retPostedInvoice($business, $walkIn, $warehouse, $product, $piece, '10', '114.0000');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $walkIn, $warehouse, $product, $piece, '2'))->json('salesReturn.id');

    retPost($business, $returnId, ['settlement' => 'credit'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['settlement']);

    retPost($business, $returnId, [
        'settlement' => 'refund',
        'cash_account_id' => (int) retCashbox($business)->getKey(),
        'payment_method_id' => (int) retMethod($business, 'cash')->getKey(),
    ])->assertOk();

    expect(SalesReturn::query()->findOrFail($returnId)->status)->toBe(SalesReturn::STATUS_POSTED);
});

it('refuses a walk-in return with no invoice', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer, $walkIn] = retBusiness();
    $business->settings->update(['sales_return_policy' => 'allow_unlinked']);

    retCreate($business, [
        'customer_id' => (int) $walkIn->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'disposition' => 'restock',
        'reason' => 'No invoice for a walk-in',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['customer_id']);
});

it('refuses a no-invoice return while the policy is linked-only', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();

    retCreate($business, [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'disposition' => 'restock',
        'reason' => 'Lost the invoice',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['invoice']);
});

it('creates a no-invoice return at current average cost with no tax, and requires a reason', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $business->settings->update(['sales_return_policy' => 'allow_unlinked']);

    actingAs($manager);
    $payload = [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'disposition' => 'restock',
        'reason' => 'Defective batch, invoice lost',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '4',
        ]],
    ];

    $noReason = $payload;
    unset($noReason['reason']);
    retCreate($business, $noReason)->assertStatus(422)->assertJsonValidationErrors(['reason']);

    $response = retCreate($business, $payload);
    $response->assertCreated();
    $salesReturn = SalesReturn::query()->findOrFail((int) $response->json('salesReturn.id'));

    expect($salesReturn->return_type)->toBe(SalesReturn::TYPE_NO_INVOICE)
        // Valued at the current average cost (4 x 6.00), no margin, no tax.
        ->and($salesReturn->subtotal_amount)->toBe('24.0000')
        ->and($salesReturn->tax_amount)->toBe('0.0000')
        ->and($salesReturn->total_amount)->toBe('24.0000');

    $line = $salesReturn->lines()->firstOrFail();
    expect($line->cost_snapshot)->toBe('6.0000')
        ->and($line->value_amount)->toBe('24.0000');

    retPost($business, (int) $salesReturn->getKey(), ['settlement' => 'credit'])->assertOk();
    expect(retOnHand($business, $warehouse, $product))->toBe('104.000');
});

it('refuses a refund settlement on a no-invoice return', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $business->settings->update(['sales_return_policy' => 'allow_unlinked']);

    actingAs($manager);
    $returnId = (int) retCreate($business, [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'disposition' => 'restock',
        'reason' => 'No invoice',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->json('salesReturn.id');

    retPost($business, $returnId, [
        'settlement' => 'refund',
        'cash_account_id' => (int) retCashbox($business)->getKey(),
        'payment_method_id' => (int) retMethod($business, 'cash')->getKey(),
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['settlement']);
});

it('refuses a no-invoice return to a cashier without the unlinked permission', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $business->settings->update(['sales_return_policy' => 'allow_unlinked']);

    actingAs($cashier);
    retCreate($business, [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'disposition' => 'restock',
        'reason' => 'No invoice',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->assertForbidden();
});

it('completes an exchange: the return offsets the new sale and the extra is collected', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.0000');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '4'))->json('salesReturn.id');

    // The exchange sale: 6 pieces = 60.00 + 8.40 tax = 68.40.
    $exchangeResponse = postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/exchange-sale", [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '6',
        ]],
    ]);
    $exchangeResponse->assertStatus(201);
    $exchangeInvoiceId = (int) $exchangeResponse->json('invoice.id');

    $salesReturn = SalesReturn::query()->findOrFail($returnId);
    expect((int) $salesReturn->exchange_invoice_id)->toBe($exchangeInvoiceId)
        ->and(SalesInvoice::query()->findOrFail($exchangeInvoiceId)->status)->toBe(SalesInvoice::STATUS_DRAFT);

    // Net due: 68.40 - 45.60 = 22.80, paid in one cash split.
    postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/complete-exchange", [
        'idempotency_key' => 'exchange-'.$returnId,
        'splits' => [[
            'payment_method_id' => (int) retMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) retCashbox($business)->getKey(),
            'amount' => '22.8000',
        ]],
    ])->assertOk();

    $salesReturn = SalesReturn::query()->findOrFail($returnId);
    $exchange = SalesInvoice::query()->findOrFail($exchangeInvoiceId);
    expect($salesReturn->status)->toBe(SalesReturn::STATUS_POSTED)
        ->and($salesReturn->settlement)->toBe(SalesReturn::SETTLEMENT_OFFSET)
        ->and((int) $salesReturn->applied_to_invoice_id)->toBe($exchangeInvoiceId)
        ->and($salesReturn->applied_amount)->toBe('45.6000')
        ->and($exchange->status)->toBe(SalesInvoice::STATUS_POSTED)
        // The new invoice is fully settled: 45.60 offset + 22.80 paid.
        ->and($exchange->outstandingAmount())->toBe('0.0000')
        // Stock: sold 10, returned 4, sold 6 more: 100 - 10 + 4 - 6 = 88.
        ->and(retOnHand($business, $warehouse, $product))->toBe('88.000');
});

it('refuses an exchange completion whose splits do not sum to the exact net due', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.0000');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '4'))->json('salesReturn.id');

    postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/exchange-sale", [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '6',
        ]],
    ])->assertStatus(201);

    postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/complete-exchange", [
        'idempotency_key' => 'exchange-'.$returnId.'-short',
        'splits' => [[
            'payment_method_id' => (int) retMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) retCashbox($business)->getKey(),
            'amount' => '20.0000',
        ]],
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['splits']);

    expect(SalesReturn::query()->findOrFail($returnId)->status)->toBe(SalesReturn::STATUS_DRAFT);
});

it('keeps the remainder as credit when the exchange sale is cheaper than the return', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.0000');

    // Return all 10 pieces (114.00) and buy back only 2 (22.80).
    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '10'))->json('salesReturn.id');

    postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/exchange-sale", [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
        ]],
    ])->assertStatus(201);

    postJson("/businesses/{$business->getKey()}/sales/returns/{$returnId}/complete-exchange", [
        'idempotency_key' => 'exchange-'.$returnId.'-remainder',
        'splits' => [],
    ])->assertOk();

    $salesReturn = SalesReturn::query()->findOrFail($returnId);
    expect($salesReturn->status)->toBe(SalesReturn::STATUS_POSTED)
        ->and($salesReturn->applied_amount)->toBe('22.8000')
        // The old invoice was paid in full; the 91.20 left over is credit.
        ->and($invoice->fresh()->outstandingAmount())->toBe('-91.2000');
});

it('resolves a supplier RMA reference to the posted sales return with that document number', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.0000');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '4'))->json('salesReturn.id');
    $salesReturn = SalesReturn::query()->findOrFail($returnId);

    $resolver = app(SalesReturnReferenceResolver::class);
    // A draft return does not resolve yet.
    expect($resolver->resolveId($business, $salesReturn->document_number))->toBeNull();

    retPost($business, $returnId, ['settlement' => 'credit'])->assertOk();

    expect($resolver->resolveId($business, $salesReturn->document_number))->toBe($returnId)
        ->and($resolver->resolveId($business, 'SRT-9999'))->toBeNull()
        ->and($resolver->resolveId($business, null))->toBeNull();
});

it('prefills the return form from ?sales_invoice_id= with the invoice items', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.0000');

    get("/businesses/{$business->getKey()}/sales/returns/create?sales_invoice_id={$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesReturnForm')
            ->where('prefillInvoice.id', $invoice->getKey())
            ->where('prefillInvoice.document_number', $invoice->document_number)
            ->where('prefillInvoice.customer_id', (int) $customer->getKey())
            ->has('prefillInvoice.lines', 1)
            ->where('prefillInvoice.lines.0.product_id', (int) $product->getKey())
            ->where('prefillInvoice.lines.0.returnable_base_quantity', '10.000'));

    // Without the query the form opens empty.
    get("/businesses/{$business->getKey()}/sales/returns/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('prefillInvoice', null));
});

it('refuses to prefill the return form from a draft invoice', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();

    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
        ]],
    ]);
    $response->assertCreated();
    $draftId = (int) $response->json('invoice.id');

    getJson("/businesses/{$business->getKey()}/sales/returns/create?sales_invoice_id={$draftId}")
        ->assertStatus(422);
});

/**
 * A posted return can be undone by reversal — the same shape as the
 * invoice's cancel: the goods leave the warehouse again, the journal
 * mirrors, and the receivable comes back. The header keeps its history.
 */
it('cancels a posted return by reversal and puts stock and books back', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.0000');

    $afterSale = retOnHand($business, $warehouse, $product);
    $receivablesAfterSale = retGlDebitBalance($business, 'receivables');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '4'))->json('salesReturn.id');
    retPost($business, $returnId, ['settlement' => 'credit'])->assertOk();

    $afterReturn = retOnHand($business, $warehouse, $product);
    expect((float) $afterReturn)->toBeGreaterThan((float) $afterSale);

    $response = post("/businesses/{$business->getKey()}/sales/returns/{$returnId}/cancel", [
        'cancel_reason' => 'اختبار إلغاء بعكس',
    ]);

    $response->assertRedirect();

    $salesReturn = SalesReturn::query()->findOrFail($returnId);
    expect($salesReturn->status)->toBe(SalesReturn::STATUS_CANCELLED)
        ->and($salesReturn->cancel_reason)->toBe('اختبار إلغاء بعكس')
        ->and($salesReturn->cancelled_at)->not->toBeNull()
        ->and($salesReturn->reversal_journal_entry_id)->not->toBeNull();

    // Stock is exactly where it was after the sale, and the receivable
    // is back to its post-sale debit.
    expect(retOnHand($business, $warehouse, $product))->toBe($afterSale)
        ->and(retGlDebitBalance($business, 'receivables'))->toBe($receivablesAfterSale);

    // The reversal journal is its own entry, tied to the return.
    $reversal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_return_reversal')
        ->where('source_id', $returnId)
        ->first();

    expect($reversal)->not->toBeNull();

    // A second cancel refuses: the status guard is the idempotency.
    post("/businesses/{$business->getKey()}/sales/returns/{$returnId}/cancel", [
        'cancel_reason' => 'تاني',
    ])->assertSessionHasErrors('return');
});

it('refuses to cancel a return without a reason, and a draft return', function () {
    [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $quarantine, $customer] = retBusiness();
    $invoice = retPostedInvoice($business, $customer, $warehouse, $product, $piece, '10', '114.0000');

    $returnId = (int) retCreate($business, retLinkedPayload($invoice, $customer, $warehouse, $product, $piece, '2'))->json('salesReturn.id');

    // Still a draft: nothing to reverse.
    post("/businesses/{$business->getKey()}/sales/returns/{$returnId}/cancel", ['cancel_reason' => 'سبب'])
        ->assertSessionHasErrors('return');

    retPost($business, $returnId, ['settlement' => 'credit'])->assertOk();

    // Posted, but an unexplained reversal is an audit hole.
    post("/businesses/{$business->getKey()}/sales/returns/{$returnId}/cancel", [])
        ->assertSessionHasErrors('cancel_reason');
});
