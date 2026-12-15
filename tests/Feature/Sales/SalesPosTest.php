<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Support\AccountMappingResolver;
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
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/**
 * A business with a standard-class product
 * priced 10.00 a piece in the seeded Retail
 * list, 100 pieces on hand at 6.00 average
 * cost, a 14% tax rate, cash/instapay/
 * vodafone accounts, the default payment
 * methods, a regular customer, a scale
 * product and a meter product.
 *
 * @return array{0: Business, 1: User, 2: Product, 3: Unit, 4: Unit, 5: Warehouse, 6: Customer, 7: Product, 8: Product, 9: Unit}
 */
function posBusiness(): array
{
    [$product, $piece, $carton] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    // The factory leaves the barcode null;
    // the lookup test needs a real one.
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
    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_INSTAPAY]);
    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_VODAFONE_CASH]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    $scaleProduct = createProduct([
        'business_id' => $business->getKey(),
        'name_ar' => 'سلك نحاس 2.5 مم',
        'sku' => 'WIRE-2.5',
        'scale_item_code' => '00123',
    ]);

    // The scale parse returns the product's
    // base unit — attach one (kilogram,
    // precision 3) so the parse can.
    $kilogram = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'كيلو', 'precision' => 3]);
    assignUnit($scaleProduct, $kilogram, 'base', '1');

    [$meterProduct, $meter] = posMeterProduct($business, $retail);

    return [$business, $owner, $product, $piece, $carton, $warehouse, $customer, $scaleProduct, $meterProduct, $meter];
}

/** @return array{0: Product, 1: Unit} */
function posMeterProduct(Business $business, PriceList $list): array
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

function posCashbox(Business $business): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->firstOrFail();
}

function posAccount(Business $business, string $type): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', $type)
        ->firstOrFail();
}

function posMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function posDraftPayload(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
{
    return array_merge([
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $unit->getKey(),
            'unit_quantity' => '2',
        ]],
    ], $overrides);
}

/**
 * @param  array<int, array{payment_method_id: int, cash_account_id?: int, amount: string, external_reference?: string|null}>  $splits
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function posCheckoutPayload(array $splits, array $overrides = []): array
{
    return array_merge([
        'idempotency_key' => (string) Str::uuid(),
        'splits' => $splits,
    ], $overrides);
}

/** @param array<string, mixed> $payload */
function posCreateDraft(Business $business, array $payload): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", $payload);
    $response->assertCreated();

    return (int) $response->json('invoice.id');
}

function posOnHand(Business $business, Warehouse $warehouse, Product $product): string
{
    $balance = StockBalance::balanceFor(
        (int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null,
    );

    // balanceFor never returns null (it
    // builds an unsaved row at 0.000).
    return (string) $balance->on_hand;
}

it('finds a product by barcode and by Arabic text, and returns nothing for an unknown scan', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse] = posBusiness();

    getJson("/businesses/{$business->getKey()}/sales/pos/lookup?q={$product->barcode}&warehouse_id={$warehouse->getKey()}")
        ->assertOk()
        ->assertJsonPath('products.0.id', $product->getKey())
        ->assertJsonPath('products.0.on_hand', '100.000')
        ->assertJsonPath('products.0.units.0.unit_role', 'base');

    getJson("/businesses/{$business->getKey()}/sales/pos/lookup?q=".urlencode('سلك')."&warehouse_id={$warehouse->getKey()}")
        ->assertOk()
        ->assertJsonPath('products.0.name_ar', 'سلك نحاس 2.5 مم');

    getJson("/businesses/{$business->getKey()}/sales/pos/lookup?q=UNKNOWN-999&warehouse_id={$warehouse->getKey()}")
        ->assertOk()
        ->assertJsonPath('products', []);
});

it('parses a valid scale barcode and refuses an invalid one', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer, $scaleProduct] = posBusiness();

    getJson("/businesses/{$business->getKey()}/sales/pos/scale-barcode?barcode=2100123012503")
        ->assertOk()
        ->assertJsonPath('product_id', $scaleProduct->getKey())
        ->assertJsonPath('quantity', '1.250')
        ->assertJsonPath('unit_id', $scaleProduct->productUnits()->where('unit_role', 'base')->first()->unit_id);

    getJson("/businesses/{$business->getKey()}/sales/pos/scale-barcode?barcode=9900123012503")
        ->assertStatus(422);
});

it('creates a draft cart priced by the engine and lists held carts on the POS', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $first = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece));
    $second = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ]));

    // 2 × 10.00 = 20.00 net, 14% VAT 2.80, total 22.80.
    $draft = SalesInvoice::query()->findOrFail($first);
    expect($draft->status)->toBe(SalesInvoice::STATUS_DRAFT)
        ->and($draft->document_number)->toStartWith('INV-')
        ->and($draft->subtotal_amount)->toBe('20.0000')
        ->and($draft->tax_amount)->toBe('2.8000')
        ->and($draft->total_amount)->toBe('22.8000')
        ->and($draft->customer_id)->toBe((int) $customer->getKey());

    $secondDraft = SalesInvoice::query()->findOrFail($second);
    expect($secondDraft->total_amount)->toBe('11.4000');

    get("/businesses/{$business->getKey()}/sales/pos")
        ->assertOk()
        ->assertSee($draft->document_number)
        ->assertSee($secondDraft->document_number);
});

it('re-prices the draft when the customer changes', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $wholesale = createPriceList(['business_id' => $business->getKey(), 'name' => 'Wholesale']);
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $wholesale->getKey(),
        'price' => '8.0000',
    ]);
    $other = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'default_price_list_id' => $wholesale->getKey(),
    ]);

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece));

    putJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}", posDraftPayload($business, $warehouse, $other, $product, $piece))
        ->assertOk();

    // 2 × 8.00 = 16.00 net, 14% VAT 2.24, total 18.24.
    $draft = SalesInvoice::query()->findOrFail($draftId);
    expect($draft->customer_id)->toBe((int) $other->getKey())
        ->and($draft->total_amount)->toBe('18.2400');
});

it('sells a fractional quantity by the meter', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer, $scaleProduct, $meterProduct, $meter] = posBusiness();

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $meterProduct, $meter, [
        'lines' => [[
            'product_id' => (int) $meterProduct->getKey(),
            'unit_id' => (int) $meter->getKey(),
            'unit_quantity' => '2.500',
        ]],
    ]));

    $draft = SalesInvoice::query()->findOrFail($draftId);
    $line = $draft->lines()->firstOrFail();

    // 2.500 × 12.00 = 30.00 net, 14% VAT 4.20, total 34.20.
    expect($line->base_quantity)->toBe('2.500')
        ->and($draft->total_amount)->toBe('34.2000');
});

it('refuses a split without a destination account', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece));

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", posCheckoutPayload([
        ['payment_method_id' => (int) posMethod($business, 'cash')->getKey(), 'amount' => '22.8000'],
    ]))->assertStatus(422)->assertJsonValidationErrors('splits.0.cash_account_id');

    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_DRAFT);
});

it('checks out with split payments and lands each split in its own account', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece));
    $cashbox = posCashbox($business);
    $instapay = posAccount($business, CashAccount::TYPE_INSTAPAY);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", posCheckoutPayload([
        ['payment_method_id' => (int) posMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) $cashbox->getKey(), 'amount' => '10.0000'],
        ['payment_method_id' => (int) posMethod($business, 'instapay')->getKey(), 'cash_account_id' => (int) $instapay->getKey(), 'amount' => '12.8000', 'external_reference' => 'TXN-1'],
    ]))->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->outstandingAmount())->toBe('0.0000')
        ->and(posOnHand($business, $warehouse, $product))->toBe('98.000');

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($payment->total_amount)->toBe('22.8000')
        ->and($payment->splits()->count())->toBe(2);

    // Each split lands in ITS account — the
    // wallet receipt never silently defaults
    // to the physical cashbox.
    $cashMovement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $payment->getKey())
        ->where('cash_account_id', $cashbox->getKey())
        ->firstOrFail();
    $instaMovement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $payment->getKey())
        ->where('cash_account_id', $instapay->getKey())
        ->firstOrFail();
    expect((string) $cashMovement->signed_amount)->toBe('10.0000')
        ->and((string) $instaMovement->signed_amount)->toBe('12.8000');

    // The stock issue carries the average cost.
    $movement = StockMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_invoice')
        ->where('source_id', $draftId)
        ->firstOrFail();
    expect($movement->movement_type)->toBe(StockMovement::TYPE_SALE_ISSUE)
        ->and((string) $movement->unit_quantity)->toBe('-2.000')
        ->and((string) $movement->unit_cost)->toBe('6.0000');

    // The journal balances: Dr receivables
    // 22.80 / Cr sales 20.00 + Cr VAT 2.80;
    // Dr COGS 12.00 / Cr inventory 12.00.
    $entry = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_invoice')
        ->where('source_id', $draftId)
        ->firstOrFail();
    $debit = $entry->lines()->sum('debit');
    $credit = $entry->lines()->sum('credit');
    expect(BigDecimal::of((string) $debit)->toScale(4)->__toString())
        ->toBe(BigDecimal::of((string) $credit)->toScale(4)->__toString());
    $cogs = AccountMappingResolver::accountFor($business, 'cogs');
    // sum() returns an engine-typed number
    // (12 on SQLite) — normalise it before
    // comparing (the F7.9 pattern).
    expect(BigDecimal::of((string) $entry->lines()->where('gl_account_id', $cogs->getKey())->sum('debit'))->toScale(4)->__toString())->toBe('12.0000');

    // The receipt shows the method, the amount
    // and the receiving account name per split.
    // (assertSee cannot see Arabic in an Inertia
    // page — the props JSON escapes it as
    // \uXXXX — so assert on the props.)
    get("/businesses/{$business->getKey()}/sales/invoices/{$draftId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesInvoiceShow')
            ->has('payments', 1)
            ->has('payments.0.splits', 2)
            ->where('payments.0.splits.0.method.name_ar', 'نقدي')
            ->where('payments.0.splits.1.method.name_ar', 'إنستا باي')
            ->where('payments.0.splits.1.account.name_ar', $instapay->name_ar));
});

it('checks out partially and leaves the rest as a receivable', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece));

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", posCheckoutPayload([
        ['payment_method_id' => (int) posMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) posCashbox($business)->getKey(), 'amount' => '10.0000'],
    ]))->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->allocatedAmount())->toBe('10.0000')
        ->and($invoice->outstandingAmount())->toBe('12.8000');
});

it('posts a credit sale with no splits and the full outstanding', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece));

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", posCheckoutPayload([]))
        ->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->outstandingAmount())->toBe('22.8000');
    expect(Payment::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('records change due without posting it as a payment', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece));
    $cashbox = posCashbox($business);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", posCheckoutPayload([
        ['payment_method_id' => (int) posMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) $cashbox->getKey(), 'amount' => '22.8000'],
    ], ['cash_tendered' => '100.0000']))->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->cash_tendered)->toBe('100.0000')
        ->and($invoice->change_due)->toBe('77.2000');

    // The cashbox received 22.80 — the 77.20
    // of change never entered the ledger.
    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();
    $movement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $payment->getKey())
        ->firstOrFail();
    expect((string) $movement->signed_amount)->toBe('22.8000');
});

it('refuses a credit sale to the walk-in customer', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $walkIn = app(EnsureWalkInCustomerAction::class)($business);
    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $walkIn, $product, $piece));

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", posCheckoutPayload([
        ['payment_method_id' => (int) posMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) posCashbox($business)->getKey(), 'amount' => '10.0000'],
    ]))->assertStatus(422);

    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_DRAFT);
});

it('refuses the second checkout when the stock is gone', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $first = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '100',
        ]],
    ]));
    $second = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ]));

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$first}/checkout", posCheckoutPayload([
        ['payment_method_id' => (int) posMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) posCashbox($business)->getKey(), 'amount' => '1140.0000'],
    ]))->assertStatus(302);

    expect(posOnHand($business, $warehouse, $product))->toBe('0.000');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$second}/checkout", posCheckoutPayload([
        ['payment_method_id' => (int) posMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) posCashbox($business)->getKey(), 'amount' => '11.4000'],
    ]))->assertStatus(422);

    expect(SalesInvoice::query()->findOrFail($second)->status)->toBe(SalesInvoice::STATUS_DRAFT);
    expect(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'sales_invoice')->where('source_id', $second)->count())->toBe(0);
});

it('replays a post with the same key and refuses a different key', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece));
    $key = (string) Str::uuid();

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/post", ['idempotency_key' => $key])
        ->assertStatus(302);
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/post", ['idempotency_key' => $key])
        ->assertStatus(302);

    expect(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'sales_invoice')->where('source_id', $draftId)->count())->toBe(1);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/post", ['idempotency_key' => (string) Str::uuid()])
        ->assertStatus(422);

    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('rolls the whole checkout back when the payment is refused', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece));
    $credit = posMethod($business, 'customer_credit');

    // customer_credit is not split-eligible:
    // two splits refuse inside the payment
    // engine, AFTER the invoice posted — the
    // whole transaction must roll back.
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", posCheckoutPayload([
        ['payment_method_id' => (int) $credit->getKey(), 'cash_account_id' => (int) posCashbox($business)->getKey(), 'amount' => '10.0000'],
        ['payment_method_id' => (int) $credit->getKey(), 'cash_account_id' => (int) posCashbox($business)->getKey(), 'amount' => '12.8000'],
    ]))->assertStatus(422);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_DRAFT)
        ->and(posOnHand($business, $warehouse, $product))->toBe('100.000');
    expect(StockMovement::query()->where('business_id', $business->getKey())->where('source_type', 'sales_invoice')->count())->toBe(0);
    expect(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'sales_invoice')->count())->toBe(0);
    expect(Payment::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('cuts a cable roll for a cable line and links the movement to the roll', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer, $scaleProduct, $meterProduct, $meter] = posBusiness();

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

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $meterProduct, $meter, [
        'lines' => [[
            'product_id' => (int) $meterProduct->getKey(),
            'unit_id' => (int) $meter->getKey(),
            'unit_quantity' => '15.000',
            'cable_roll_id' => (int) $roll->getKey(),
        ]],
    ]));

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", posCheckoutPayload([
        ['payment_method_id' => (int) posMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) posCashbox($business)->getKey(), 'amount' => '205.2000'],
    ]))->assertStatus(302);

    $roll->refresh();
    expect($roll->remaining_length_m)->toBe('85.000')
        ->and(posOnHand($business, $warehouse, $meterProduct))->toBe('85.000');

    $movement = StockMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_invoice')
        ->where('source_id', $draftId)
        ->firstOrFail();
    expect((int) $movement->cable_roll_id)->toBe((int) $roll->getKey())
        ->and((string) $movement->unit_cost)->toBe('5.0000');
});

it('keeps another business out of the invoice', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece));

    $otherOwner = actingAsOwner();
    $otherBusiness = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get("/businesses/{$business->getKey()}/sales/invoices/{$draftId}")->assertNotFound();
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", posCheckoutPayload([]))
        ->assertNotFound();
});

it('lets a cashier check out and forbids a warehouse user', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = posBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    $draftId = posCreateDraft($business, posDraftPayload($business, $warehouse, $customer, $product, $piece));

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", posCheckoutPayload([
        ['payment_method_id' => (int) posMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) posCashbox($business)->getKey(), 'amount' => '22.8000'],
    ]))->assertStatus(302);

    $warehouseUser = createUser();
    addMemberWithRole($warehouseUser, $business, RoleTemplates::TEMPLATE_WAREHOUSE);
    actingAs($warehouseUser);

    postJson("/businesses/{$business->getKey()}/sales/invoices", posDraftPayload($business, $warehouse, $customer, $product, $piece))
        ->assertForbidden();
});
