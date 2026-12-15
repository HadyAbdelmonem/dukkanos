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
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ExpireStockReservationsAction;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockAvailabilityService;
use App\Modules\Parties\Actions\EnsureWalkInCustomerAction;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\AllocateUnappliedCreditAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderDeposit;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

/**
 * Sales orders & deposits (F8.8, E8.11/E8.12): draft → confirmed → partially fulfilled →
 * fulfilled, the deposit as a customer advance, reservations, and cancellation by policy.
 */
beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with one EXEMPT product priced 10.00 a piece in the seeded Retail list
 * (so totals are round: 10 pieces = 100.00), 100 pieces on hand at 6.00 average cost,
 * the default payment methods, a cashbox + an instapay account, one regular customer,
 * a cashier, a manager and a warehouse user.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: Product, 6: Unit, 7: Branch, 8: Warehouse, 9: Customer, 10: PriceList}
 */
function ordBusiness(): array
{
    [$product, $piece, $carton] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['tax_class' => 'exempt', 'barcode' => '6221234567890']);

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
    // The instapay account is funded so a refund can draw from it (the explicit
    // refund account must hold the money — a refund never overdraws an account).
    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_INSTAPAY,
        'opening_balance' => '100.0000',
    ]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    $warehouseUser = createUser();
    addMemberWithRole($warehouseUser, $business, RoleTemplates::TEMPLATE_WAREHOUSE, warehouseId: (int) $warehouse->getKey());

    return [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail];
}

function ordCashbox(Business $business): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->firstOrFail();
}

function ordMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

/**
 * A valid order payload for one 10-piece line (100.00 before any invoice discount).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ordPayload(Business $business, Branch $branch, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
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
function ordCreate(Business $business, array $payload): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/orders", $payload);
}

/** @return TestResponse<RedirectResponse> */
function ordConfirm(Business $business, int $orderId): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/orders/{$orderId}/confirm");
}

/** @return TestResponse<JsonResponse> */
function ordDeposit(Business $business, int $orderId, int $methodId, int $accountId, string $amount): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/orders/{$orderId}/deposit", [
        'payment_method_id' => $methodId,
        'cash_account_id' => $accountId,
        'amount' => $amount,
        'idempotency_key' => 'deposit-'.$orderId.'-'.$amount,
    ]);
}

/**
 * @param  array<int, array{sales_order_line_id: int, unit_quantity: string}>  $lines
 * @return TestResponse<JsonResponse>
 */
function ordFulfill(Business $business, int $orderId, array $lines, string $key, ?int $warehouseId = null): TestResponse
{
    $payload = ['lines' => $lines, 'idempotency_key' => $key];

    if ($warehouseId !== null) {
        $payload['warehouse_id'] = $warehouseId;
    }

    return postJson("/businesses/{$business->getKey()}/sales/orders/{$orderId}/fulfill", $payload);
}

/**
 * @param  array<string, mixed>  $payload
 * @return TestResponse<RedirectResponse>
 */
function ordCancel(Business $business, int $orderId, array $payload): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/orders/{$orderId}/cancel", $payload);
}

/** The GL balance of one mapped role: credits minus debits, 4dp (credit-normal accounts). */
function ordGlBalance(Business $business, string $role): string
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
function ordGlDebitBalance(Business $business, string $role): string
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

function ordAvailable(Business $business, Warehouse $warehouse, Product $product): string
{
    return app(StockAvailabilityService::class)->availableFor(
        $business, (int) $warehouse->getKey(), (int) $product->getKey(), null,
    );
}

/**
 * A confirmed order for 10 pieces with a 40.00 deposit on it.
 *
 * @return array{0: SalesOrder, 1: SalesOrderDeposit}
 */
function ordConfirmedWithDeposit(Business $business, Branch $branch, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit): array
{
    $orderId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $unit))
        ->assertCreated()
        ->json('order.id');

    ordConfirm($business, $orderId)->assertRedirect();

    $depositId = (int) ordDeposit(
        $business, $orderId,
        (int) ordMethod($business, 'cash')->getKey(),
        (int) ordCashbox($business)->getKey(),
        '40.0000',
    )->assertCreated()->json('deposit.id');

    return [SalesOrder::find($orderId), SalesOrderDeposit::find($depositId)];
}

it('runs the lifecycle draft → confirmed → partially fulfilled → fulfilled and applies the deposit', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    $orderId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece))
        ->assertCreated()
        ->json('order.id');

    $order = SalesOrder::find($orderId);
    expect($order->document_number)->toBe('SO-0001')
        ->and($order->status)->toBe('draft')
        ->and($order->total_amount)->toBe('100.0000');

    ordConfirm($business, $orderId)->assertRedirect();
    expect($order->fresh()->status)->toBe('confirmed')
        ->and($order->fresh()->confirmed_at)->not->toBeNull();

    $depositId = (int) ordDeposit(
        $business, $orderId,
        (int) ordMethod($business, 'cash')->getKey(),
        (int) ordCashbox($business)->getKey(),
        '40.0000',
    )->assertCreated()->json('deposit.id');

    $lineId = (int) $order->lines()->firstOrFail()->getKey();

    // First fulfillment: 4 pieces = 40.00 — the whole deposit applies, the invoice is paid.
    $firstInvoiceId = (int) ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '4'],
    ], 'fulfill-1')->assertCreated()->json('invoice.id');

    $first = SalesInvoice::find($firstInvoiceId);
    expect($first->status)->toBe('posted')
        ->and($first->total_amount)->toBe('40.0000')
        ->and($first->outstandingAmount())->toBe('0.0000')
        ->and((int) $first->sales_order_id)->toBe($orderId);

    expect($order->fresh()->status)->toBe('partially_fulfilled')
        ->and((string) $order->fresh()->lines()->firstOrFail()->fulfilled_quantity)->toBe('4.000');

    expect(SalesOrderDeposit::find($depositId)->applied_amount)->toBe('40.0000');

    // The same key replayed returns the same invoice — no second fulfillment, no double apply.
    $replayedId = (int) ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '4'],
    ], 'fulfill-1')->assertCreated()->json('invoice.id');
    expect($replayedId)->toBe($firstInvoiceId);
    expect(SalesInvoice::query()->where('sales_order_id', $orderId)->count())->toBe(1)
        ->and(SalesOrderDeposit::find($depositId)->applied_amount)->toBe('40.0000');

    // Second fulfillment: the remaining 6 pieces = 60.00, no deposit left — a receivable.
    $secondInvoiceId = (int) ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '6'],
    ], 'fulfill-2')->assertCreated()->json('invoice.id');

    $second = SalesInvoice::find($secondInvoiceId);
    expect($second->status)->toBe('posted')
        ->and($second->total_amount)->toBe('60.0000')
        ->and($second->outstandingAmount())->toBe('60.0000');

    $order->refresh();
    expect($order->status)->toBe('fulfilled')
        ->and((string) $order->lines()->firstOrFail()->fulfilled_quantity)->toBe('10.000');

    // Stock left through the fulfillments: 100 − 4 − 6.
    expect(ordAvailable($business, $warehouse, $product))->toBe('90.000');
});

it('records the deposit as a customer advance: cash up, advances up, receivables untouched', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    [$order, $deposit] = ordConfirmedWithDeposit($business, $branch, $warehouse, $customer, $product, $piece);

    $payment = Payment::find((int) $deposit->payment_id);
    expect($payment->payment_type)->toBe(Payment::TYPE_RECEIPT)
        ->and((int) $payment->party_id)->toBe((int) $customer->getKey())
        ->and($payment->total_amount)->toBe('40.0000')
        ->and($payment->allocations()->count())->toBe(0)
        ->and($payment->unappliedAmount())->toBe('40.0000');

    // The deposit journal: Dr cashbox 40.00 / Cr customer advances 40.00.
    $cashbox = ordCashbox($business);
    $entry = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $payment->getKey())
        ->firstOrFail();
    $cashboxGl = AccountMappingResolver::accountFor($business, 'cashbox');
    $advances = AccountMappingResolver::accountFor($business, 'customer_advances');
    expect(BigDecimal::of((string) $entry->lines()->where('gl_account_id', $cashboxGl->getKey())->sum('debit'))->toScale(4)->__toString())->toBe('40.0000')
        ->and(BigDecimal::of((string) $entry->lines()->where('gl_account_id', $advances->getKey())->sum('credit'))->toScale(4)->__toString())->toBe('40.0000');

    expect(ordGlBalance($business, 'customer_advances'))->toBe('40.0000')
        ->and(ordGlDebitBalance($business, 'receivables'))->toBe('0.0000');

    // The cash really arrived in the cashbox.
    $cashMovement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $payment->getKey())
        ->where('cash_account_id', $cashbox->getKey())
        ->firstOrFail();
    expect((string) $cashMovement->signed_amount)->toBe('40.0000');
});

it('applies the deposit remainder on the second fulfillment and settles the advance', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    $orderId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece))
        ->assertCreated()
        ->json('order.id');

    ordConfirm($business, $orderId)->assertRedirect();

    $depositId = (int) ordDeposit(
        $business, $orderId,
        (int) ordMethod($business, 'cash')->getKey(),
        (int) ordCashbox($business)->getKey(),
        '70.0000',
    )->assertCreated()->json('deposit.id');

    $lineId = (int) SalesOrder::find($orderId)->lines()->firstOrFail()->getKey();

    $firstInvoiceId = (int) ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '4'],
    ], 'remainder-1')->assertCreated()->json('invoice.id');

    expect(SalesInvoice::find($firstInvoiceId)->outstandingAmount())->toBe('0.0000')
        ->and(SalesOrderDeposit::find($depositId)->applied_amount)->toBe('40.0000')
        ->and(ordGlBalance($business, 'customer_advances'))->toBe('30.0000');

    $secondInvoiceId = (int) ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '6'],
    ], 'remainder-2')->assertCreated()->json('invoice.id');

    // The remaining 30.00 of the deposit applies; 30.00 stays receivable.
    expect(SalesInvoice::find($secondInvoiceId)->outstandingAmount())->toBe('30.0000')
        ->and(SalesOrderDeposit::find($depositId)->applied_amount)->toBe('70.0000')
        ->and(SalesOrderDeposit::find($depositId)->status)->toBe('applied')
        ->and(ordGlBalance($business, 'customer_advances'))->toBe('0.0000')
        ->and(ordGlDebitBalance($business, 'receivables'))->toBe('30.0000');
});

it('splits the invoice discount exactly across partial fulfillments', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    $orderId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece, [
        'invoice_discount_amount' => '10',
    ]))->assertCreated()->json('order.id');

    expect(SalesOrder::find($orderId)->total_amount)->toBe('90.0000');

    ordConfirm($business, $orderId)->assertRedirect();

    $lineId = (int) SalesOrder::find($orderId)->lines()->firstOrFail()->getKey();

    $firstInvoiceId = (int) ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '4'],
    ], 'discount-1')->assertCreated()->json('invoice.id');

    $first = SalesInvoice::find($firstInvoiceId);
    expect($first->discount_amount)->toBe('4.0000')
        ->and($first->total_amount)->toBe('36.0000');

    $secondInvoiceId = (int) ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '6'],
    ], 'discount-2')->assertCreated()->json('invoice.id');

    $second = SalesInvoice::find($secondInvoiceId);
    expect($second->discount_amount)->toBe('6.0000')
        ->and($second->total_amount)->toBe('54.0000');

    // The two shares add up to the order's discount exactly — nothing lost to rounding.
    expect(BigDecimal::of($first->discount_amount)->plus(BigDecimal::of($second->discount_amount))->toScale(4)->__toString())->toBe('10.0000');
});

it('reserves stock at confirmation and consumes the reservation at fulfillment', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    $orderId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece))
        ->assertCreated()
        ->json('order.id');

    expect(ordAvailable($business, $warehouse, $product))->toBe('100.000');

    ordConfirm($business, $orderId)->assertRedirect();

    expect(ordAvailable($business, $warehouse, $product))->toBe('90.000');

    $reservation = StockReservation::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_order')
        ->where('source_id', $orderId)
        ->firstOrFail();
    expect($reservation->status)->toBe('active')
        ->and($reservation->outstandingQuantity())->toBe('10.000');

    $lineId = (int) SalesOrder::find($orderId)->lines()->firstOrFail()->getKey();

    ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '4'],
    ], 'reserve-1')->assertCreated();

    expect($reservation->fresh()->outstandingQuantity())->toBe('6.000')
        ->and(ordAvailable($business, $warehouse, $product))->toBe('90.000');

    ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '6'],
    ], 'reserve-2')->assertCreated();

    expect($reservation->fresh()->status)->toBe('consumed')
        ->and($reservation->fresh()->outstandingQuantity())->toBe('0.000')
        ->and(ordAvailable($business, $warehouse, $product))->toBe('90.000');
});

it('releases the reservation at cancellation', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    $orderId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece))
        ->assertCreated()
        ->json('order.id');

    ordConfirm($business, $orderId)->assertRedirect();
    expect(ordAvailable($business, $warehouse, $product))->toBe('90.000');

    ordCancel($business, $orderId, ['reason' => 'العميل تراجع'])->assertRedirect();

    $reservation = StockReservation::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_order')
        ->where('source_id', $orderId)
        ->firstOrFail();
    expect($reservation->status)->toBe('released')
        ->and(ordAvailable($business, $warehouse, $product))->toBe('100.000')
        ->and(SalesOrder::find($orderId)->status)->toBe('cancelled');
});

it('frees the stock when a reservation expires without cancelling the order', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    $orderId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece))
        ->assertCreated()
        ->json('order.id');

    ordConfirm($business, $orderId)->assertRedirect();

    $reservation = StockReservation::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_order')
        ->where('source_id', $orderId)
        ->firstOrFail();
    $reservation->update(['expires_at' => CarbonImmutable::now()->subHour()->toDateTimeString()]);

    $expired = app(ExpireStockReservationsAction::class)($business, $owner);
    expect($expired)->toBe(1)
        ->and($reservation->fresh()->status)->toBe('expired')
        ->and(ordAvailable($business, $warehouse, $product))->toBe('100.000')
        ->and(SalesOrder::find($orderId)->status)->toBe('confirmed');
});

it('flags a short line as awaiting arrival and lists it under the awaiting filter', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    // 150 pieces ordered, 100 on hand — the line is short by 50.
    $shortId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece, [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '150',
            'discount_percent' => '0',
            'is_tax_inclusive' => null,
        ]],
    ]))->assertCreated()->json('order.id');

    // A fully stocked order, for contrast.
    $fullId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece))
        ->assertCreated()
        ->json('order.id');

    // The fully stocked order confirms first — otherwise it would find the shelf
    // emptied by the short order's reservation and flag itself awaiting too.
    ordConfirm($business, $fullId)->assertRedirect();
    ordConfirm($business, $shortId)->assertRedirect();

    expect((bool) SalesOrder::find($shortId)->lines()->firstOrFail()->awaiting_arrival)->toBeTrue()
        ->and((bool) SalesOrder::find($fullId)->lines()->firstOrFail()->awaiting_arrival)->toBeFalse();

    get("/businesses/{$business->getKey()}/sales/orders?awaiting=1")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('orders.data', 1)
            ->where('orders.data.0.id', $shortId));

    get("/businesses/{$business->getKey()}/sales/orders")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('orders.data', 2));
});

it('cancels with a refund: cash back from the explicit account, advances cleared, deposit traceable', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    [$order, $deposit] = ordConfirmedWithDeposit($business, $branch, $warehouse, $customer, $product, $piece);
    $orderId = (int) $order->getKey();

    $instapay = CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_INSTAPAY)
        ->firstOrFail();

    ordCancel($business, $orderId, [
        'reason' => 'العميل ألغى الطلب',
        'refund_cash_account_id' => (int) $instapay->getKey(),
        'refund_payment_method_id' => (int) ordMethod($business, 'instapay')->getKey(),
    ])->assertRedirect();

    expect(SalesOrder::find($orderId)->status)->toBe('cancelled');

    $deposit->refresh();
    expect($deposit->status)->toBe('refunded')
        ->and($deposit->refunded_amount)->toBe('40.0000')
        ->and($deposit->refund_payment_id)->not->toBeNull();

    // The refund is a NEW cash-out payment pointing back at the deposit payment.
    $refund = Payment::find((int) $deposit->refund_payment_id);
    expect($refund->payment_type)->toBe(Payment::TYPE_PAYMENT)
        ->and((int) $refund->refunds_payment_id)->toBe((int) $deposit->payment_id)
        ->and($refund->total_amount)->toBe('40.0000');

    // The money left through the explicit account (instapay), not the cashbox.
    $refundMovement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $refund->getKey())
        ->where('cash_account_id', $instapay->getKey())
        ->firstOrFail();
    expect((string) $refundMovement->signed_amount)->toBe('-40.0000');

    expect(ordGlBalance($business, 'customer_advances'))->toBe('0.0000');

    // The original deposit payment is untouched and still traceable.
    $original = Payment::find((int) $deposit->payment_id);
    expect($original->status)->toBe(Payment::STATUS_POSTED)
        ->and($original->total_amount)->toBe('40.0000');
});

it('cancels with a forfeit: advances move to other income and no cash moves', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    $business->settings->update(['deposit_policy' => 'forfeit']);

    [$order, $deposit] = ordConfirmedWithDeposit($business, $branch, $warehouse, $customer, $product, $piece);
    $orderId = (int) $order->getKey();

    // No refund account is needed — nothing is refunded.
    ordCancel($business, $orderId, ['reason' => 'العميل لم يحضر'])->assertRedirect();

    $deposit->refresh();
    expect($deposit->status)->toBe('forfeited')
        ->and($deposit->forfeited_amount)->toBe('40.0000')
        ->and($deposit->refund_payment_id)->toBeNull()
        ->and($deposit->forfeit_journal_entry_id)->not->toBeNull();

    expect(ordGlBalance($business, 'customer_advances'))->toBe('0.0000')
        ->and(ordGlBalance($business, 'other_income'))->toBe('40.0000');

    // No cash-out payment was created.
    expect(Payment::query()->where('business_id', $business->getKey())->where('payment_type', Payment::TYPE_PAYMENT)->count())->toBe(0);
});

it('cancels with a fee: the fee is forfeited and the rest is refunded', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    $business->settings->update(['deposit_policy' => 'fee', 'deposit_fee_percent' => '10.00']);

    [$order, $deposit] = ordConfirmedWithDeposit($business, $branch, $warehouse, $customer, $product, $piece);
    $orderId = (int) $order->getKey();

    $cashbox = ordCashbox($business);

    ordCancel($business, $orderId, [
        'reason' => 'إلغاء مع رسوم',
        'refund_cash_account_id' => (int) $cashbox->getKey(),
        'refund_payment_method_id' => (int) ordMethod($business, 'cash')->getKey(),
    ])->assertRedirect();

    $deposit->refresh();
    expect($deposit->forfeited_amount)->toBe('4.0000')
        ->and($deposit->refunded_amount)->toBe('36.0000')
        ->and($deposit->status)->toBe('refunded');

    $refund = Payment::find((int) $deposit->refund_payment_id);
    expect($refund->total_amount)->toBe('36.0000');

    expect(ordGlBalance($business, 'customer_advances'))->toBe('0.0000')
        ->and(ordGlBalance($business, 'other_income'))->toBe('4.0000');
});

it('refuses to cancel a fulfilled order and refuses to delete an order with deposits', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    [$order, $deposit] = ordConfirmedWithDeposit($business, $branch, $warehouse, $customer, $product, $piece);
    $orderId = (int) $order->getKey();
    $lineId = (int) $order->lines()->firstOrFail()->getKey();

    ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '10'],
    ], 'fulfilled-cancel')->assertCreated();

    expect(SalesOrder::find($orderId)->status)->toBe('fulfilled');

    ordCancel($business, $orderId, ['reason' => 'متأخر'])->assertUnprocessable();

    // Delete is refused while a deposit sits on the order — a draft that already
    // took a deposit (the policy allows deleting drafts; the action refuses).
    $draftWithDepositId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece))
        ->assertCreated()
        ->json('order.id');
    ordDeposit(
        $business, $draftWithDepositId,
        (int) ordMethod($business, 'cash')->getKey(),
        (int) ordCashbox($business)->getKey(),
        '10.0000',
    )->assertCreated();
    deleteJson("/businesses/{$business->getKey()}/sales/orders/{$draftWithDepositId}")->assertUnprocessable();

    // A draft without deposits deletes cleanly.
    $draftId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece))
        ->assertCreated()
        ->json('order.id');
    deleteJson("/businesses/{$business->getKey()}/sales/orders/{$draftId}")->assertRedirect();
    expect(SalesOrder::find($draftId))->toBeNull();
});

it('converts an accepted quotation to a draft order exactly once, re-priced', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    $quotationId = (int) postJson("/businesses/{$business->getKey()}/sales/quotations", [
        'customer_id' => (int) $customer->getKey(),
        'branch_id' => (int) $branch->getKey(),
        'valid_until' => '2027-01-01',
        'invoice_discount_amount' => '0',
        'is_tax_inclusive' => false,
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
            'discount_percent' => '0',
            'is_tax_inclusive' => null,
        ]],
    ])->assertCreated()->json('quotation.id');

    postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/send")->assertRedirect();
    postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/accept")->assertRedirect();

    $orderId = (int) postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/convert-to-order", [
        'warehouse_id' => (int) $warehouse->getKey(),
    ])->assertCreated()->json('order.id');

    $order = SalesOrder::find($orderId);
    expect($order->status)->toBe('draft')
        ->and($order->total_amount)->toBe('100.0000')
        ->and((int) $order->quotation_id)->toBe($quotationId);

    expect(Quotation::find($quotationId)->converted_order_id)->toBe($orderId);

    // A second conversion is refused — the quotation converts exactly once.
    postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/convert-to-order", [
        'warehouse_id' => (int) $warehouse->getKey(),
    ])->assertUnprocessable();
});

it('refuses to convert a quotation that already became an invoice into an order', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    $quotationId = (int) postJson("/businesses/{$business->getKey()}/sales/quotations", [
        'customer_id' => (int) $customer->getKey(),
        'branch_id' => (int) $branch->getKey(),
        'valid_until' => '2027-01-01',
        'invoice_discount_amount' => '0',
        'is_tax_inclusive' => false,
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
            'discount_percent' => '0',
            'is_tax_inclusive' => null,
        ]],
    ])->assertCreated()->json('quotation.id');

    postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/send")->assertRedirect();
    postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/accept")->assertRedirect();
    postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/convert")->assertCreated();

    postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/convert-to-order", [
        'warehouse_id' => (int) $warehouse->getKey(),
    ])->assertUnprocessable();
});

it('refuses an order for the walk-in customer', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    $walkIn = app(EnsureWalkInCustomerAction::class)($business);

    ordCreate($business, ordPayload($business, $branch, $warehouse, $walkIn, $product, $piece))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer_id');
});

it('refuses to allocate more than the unapplied deposit amount', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    [$order, $deposit] = ordConfirmedWithDeposit($business, $branch, $warehouse, $customer, $product, $piece);
    $orderId = (int) $order->getKey();
    $lineId = (int) $order->lines()->firstOrFail()->getKey();

    // The whole 40.00 deposit applies to the first fulfillment.
    $invoiceId = (int) ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '4'],
    ], 'over-apply-1')->assertCreated()->json('invoice.id');

    $payment = Payment::find((int) $deposit->payment_id);
    expect($payment->unappliedAmount())->toBe('0.0000');

    // Allocating even 10.00 more from the same payment must fail — the credit is spent.
    $failed = false;

    try {
        app(AllocateUnappliedCreditAction::class)($business, $payment, [[
            'allocatable_type' => 'sales_invoice',
            'allocatable_id' => $invoiceId,
            'allocated_amount' => '10.0000',
        ]], $owner);
    } catch (ValidationException) {
        $failed = true;
    }

    expect($failed)->toBeTrue()
        ->and($payment->fresh()->unappliedAmount())->toBe('0.0000');
});

it('lets a cashier create, confirm, fulfill and record a deposit, but not cancel; a warehouse user gets 403', function (): void {
    [$business, $owner, $cashier, $manager, $warehouseUser, $product, $piece, $branch, $warehouse, $customer, $retail] = ordBusiness();

    actingAs($warehouseUser);
    ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece))
        ->assertForbidden();

    actingAs($cashier);
    $orderId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece))
        ->assertCreated()
        ->json('order.id');

    ordConfirm($business, $orderId)->assertRedirect();

    ordDeposit(
        $business, $orderId,
        (int) ordMethod($business, 'cash')->getKey(),
        (int) ordCashbox($business)->getKey(),
        '40.0000',
    )->assertCreated();

    $lineId = (int) SalesOrder::find($orderId)->lines()->firstOrFail()->getKey();
    ordFulfill($business, $orderId, [
        ['sales_order_line_id' => $lineId, 'unit_quantity' => '10'],
    ], 'cashier-fulfill')->assertCreated();

    // The cashier cannot cancel — only owner + manager hold sales.cancel_order.
    ordCancel($business, $orderId, ['reason' => 'لا'])->assertForbidden();
});

it('downloads the order as a PDF from the same print view', function (): void {
    [$business, $owner, , , , $product, $piece, $branch, $warehouse, $customer] = ordBusiness();

    $orderId = (int) ordCreate($business, ordPayload($business, $branch, $warehouse, $customer, $product, $piece))
        ->assertCreated()
        ->json('order.id');

    $order = SalesOrder::find($orderId);

    actingAs($owner);
    $response = get("/businesses/{$business->getKey()}/sales/orders/{$orderId}/pdf");

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->headers->get('content-disposition'))->toContain($order->document_number.'.pdf');

    // The print view is the single source: the PDF carries the
    // document number and no print button.
    $html = view('sales.orders.print', [
        'business' => $business,
        'order' => $order->load('lines.product', 'lines.unit', 'customer', 'branch', 'warehouse', 'salesperson', 'deposits.payment'),
        'pdf' => true,
    ])->render();

    expect($html)->toContain($order->document_number)
        ->and($html)->not->toContain('window.print()');

    // A stranger never reaches the file.
    $stranger = createUser();
    actingAs($stranger);
    get("/businesses/{$business->getKey()}/sales/orders/{$orderId}/pdf")->assertNotFound();
});
