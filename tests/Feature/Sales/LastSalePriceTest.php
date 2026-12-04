<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Actions\EnsureWalkInCustomerAction;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * A business with a standard-class product
 * priced 10.00 a piece in the seeded Retail
 * list, 100 pieces on hand, a 14% tax rate,
 * cash + the default payment methods, and
 * two regular customers (A and B).
 *
 * @return array{0: Business, 1: User, 2: Product, 3: Unit, 4: Unit, 5: Warehouse, 6: Customer, 7: Customer, 8: PriceList}
 */
function lastBusiness(): array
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

    $customerA = Customer::factory()->create(['business_id' => $business->getKey()]);
    $customerB = Customer::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $product, $piece, $carton, $warehouse, $customerA, $customerB, $retail];
}

function lastCashbox(Business $business): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->firstOrFail();
}

function lastMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

function lastSetPrice(Business $business, PriceList $list, Product $product, Unit $unit, string $price, ?int $variantId = null): void
{
    ProductPrice::query()->updateOrCreate(
        [
            'business_id' => $business->getKey(),
            'price_list_id' => $list->getKey(),
            'product_id' => $product->getKey(),
            'variant_id' => $variantId,
            'unit_id' => $unit->getKey(),
        ],
        ['price' => $price, 'min_quantity' => 1],
    );
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function lastDraftPayload(Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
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
 * Create a draft and check it out in full
 * (cash), so the invoice is POSTED. Returns
 * the invoice id.
 *
 * @param  array<string, mixed>  $overrides
 */
function lastPost(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): int
{
    $draft = postJson("/businesses/{$business->getKey()}/sales/invoices", lastDraftPayload($warehouse, $customer, $product, $unit, $overrides));
    $draft->assertCreated();

    $invoiceId = (int) $draft->json('invoice.id');
    $total = (string) $draft->json('invoice.total_amount');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) lastMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) lastCashbox($business)->getKey(),
            'amount' => $total,
        ]],
    ])->assertStatus(302);

    return $invoiceId;
}

/**
 * Three posted sales for customer A on the
 * piece unit: 2 × 10.00, then 3 × 9.00,
 * then 1 × 8.00 (the list price is moved
 * between sales, the way prices change
 * over time). The last price is 8.0000,
 * the average of the last three 9.0000.
 */
function lastSeedHistory(Business $business, PriceList $list, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece): void
{
    lastSetPrice($business, $list, $product, $piece, '10.0000');
    lastPost($business, $warehouse, $customer, $product, $piece);

    lastSetPrice($business, $list, $product, $piece, '9.0000');
    $third = lastDraftPayload($warehouse, $customer, $product, $piece);
    $third['lines'][0]['unit_quantity'] = '3';
    $draft = postJson("/businesses/{$business->getKey()}/sales/invoices", $third);
    $draft->assertCreated();
    $id = (int) $draft->json('invoice.id');
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$id}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) lastMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) lastCashbox($business)->getKey(),
            'amount' => (string) $draft->json('invoice.total_amount'),
        ]],
    ])->assertStatus(302);

    lastSetPrice($business, $list, $product, $piece, '8.0000');
    $last = lastDraftPayload($warehouse, $customer, $product, $piece);
    $last['lines'][0]['unit_quantity'] = '1';
    $draft = postJson("/businesses/{$business->getKey()}/sales/invoices", $last);
    $draft->assertCreated();
    $id = (int) $draft->json('invoice.id');
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$id}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) lastMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) lastCashbox($business)->getKey(),
            'amount' => (string) $draft->json('invoice.total_amount'),
        ]],
    ])->assertStatus(302);
}

function lastHistoryUrl(Business $business, Customer $customer, Product $product, Unit $unit, ?int $variantId = null): string
{
    $params = http_build_query(array_filter([
        'customer_id' => $customer->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => $variantId,
        'unit_id' => $unit->getKey(),
    ], fn ($value) => $value !== null));

    return "/businesses/{$business->getKey()}/sales/last-price?{$params}";
}

it('shows the last price, date, quantity, average and last three for the same product and unit (E8.9)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customerA, $customerB, $retail] = lastBusiness();

    lastSeedHistory($business, $retail, $warehouse, $customerA, $product, $piece);

    getJson(lastHistoryUrl($business, $customerA, $product, $piece))
        ->assertOk()
        ->assertJsonPath('last.unit_price', '8.0000')
        ->assertJsonPath('last.unit_quantity', '1.000')
        ->assertJsonPath('last.date', now()->toDateString())
        ->assertJsonPath('last.document_number', 'INV-0003')
        ->assertJsonPath('average', '9.0000')
        ->assertJsonPath('last_three.0.unit_price', '8.0000')
        ->assertJsonPath('last_three.0.unit_quantity', '1.000')
        ->assertJsonPath('last_three.0.document_number', 'INV-0003')
        ->assertJsonPath('last_three.1.unit_price', '9.0000')
        ->assertJsonPath('last_three.1.unit_quantity', '3.000')
        ->assertJsonPath('last_three.1.document_number', 'INV-0002')
        ->assertJsonPath('last_three.2.unit_price', '10.0000')
        ->assertJsonPath('last_three.2.unit_quantity', '2.000')
        ->assertJsonPath('last_three.2.document_number', 'INV-0001');
});

it('does not leak another customer history (E8.9)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customerA, $customerB, $retail] = lastBusiness();

    lastSeedHistory($business, $retail, $warehouse, $customerA, $product, $piece);

    // B has no sales yet: an empty
    // history, not A's prices.
    getJson(lastHistoryUrl($business, $customerB, $product, $piece))
        ->assertOk()
        ->assertJsonPath('last', null)
        ->assertJsonPath('average', null)
        ->assertJsonPath('last_three', []);

    // B buys once at 7.00 — A's history
    // is untouched, B's shows only 7.00.
    lastSetPrice($business, $retail, $product, $piece, '7.0000');
    lastPost($business, $warehouse, $customerB, $product, $piece);

    getJson(lastHistoryUrl($business, $customerA, $product, $piece))
        ->assertOk()
        ->assertJsonPath('last.unit_price', '8.0000')
        ->assertJsonPath('average', '9.0000');

    getJson(lastHistoryUrl($business, $customerB, $product, $piece))
        ->assertOk()
        ->assertJsonPath('last.unit_price', '7.0000')
        ->assertJsonPath('average', '7.0000')
        ->assertJsonPath('last_three.0.document_number', 'INV-0004');
});

it('keeps variant and unit histories separate', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customerA, $customerB, $retail] = lastBusiness();

    lastSeedHistory($business, $retail, $warehouse, $customerA, $product, $piece);

    // A variant of the same product, priced
    // 15.00 a piece, with its own stock.
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->getKey(),
        'sku' => 'V-1',
        'name' => 'أحمر',
    ]);
    lastSetPrice($business, $retail, $product, $piece, '15.0000', (int) $variant->getKey());

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'variant_id' => (int) $variant->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0002',
        'unit_quantity' => '10.000',
        'unit_cost' => '6.0000',
    ], $owner);

    $payload = lastDraftPayload($warehouse, $customerA, $product, $piece);
    $payload['lines'][0]['variant_id'] = (int) $variant->getKey();
    lastPost($business, $warehouse, $customerA, $product, $piece, $payload);

    // The base product's history is
    // untouched; the variant has its own.
    getJson(lastHistoryUrl($business, $customerA, $product, $piece))
        ->assertOk()
        ->assertJsonPath('last.unit_price', '8.0000');

    getJson(lastHistoryUrl($business, $customerA, $product, $piece, (int) $variant->getKey()))
        ->assertOk()
        ->assertJsonPath('last.unit_price', '15.0000')
        ->assertJsonPath('average', '15.0000');

    // One carton at 100.00: the piece
    // history is untouched, the carton has
    // its own.
    lastSetPrice($business, $retail, $product, $carton, '100.0000');
    $cartonPayload = lastDraftPayload($warehouse, $customerA, $product, $carton);
    $cartonPayload['lines'][0]['unit_quantity'] = '1';
    lastPost($business, $warehouse, $customerA, $product, $carton, $cartonPayload);

    getJson(lastHistoryUrl($business, $customerA, $product, $piece))
        ->assertOk()
        ->assertJsonPath('last.unit_price', '8.0000');

    getJson(lastHistoryUrl($business, $customerA, $product, $carton))
        ->assertOk()
        ->assertJsonPath('last.unit_price', '100.0000')
        ->assertJsonPath('last.unit_quantity', '1.000');
});

it('never feeds history from a draft', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customerA, $customerB, $retail] = lastBusiness();

    lastSeedHistory($business, $retail, $warehouse, $customerA, $product, $piece);

    // The list moves to 5.00 and a draft
    // is written at that price — but it is
    // never posted, so history stands.
    lastSetPrice($business, $retail, $product, $piece, '5.0000');
    $draft = postJson("/businesses/{$business->getKey()}/sales/invoices", lastDraftPayload($warehouse, $customerA, $product, $piece));
    $draft->assertCreated();

    expect(SalesInvoice::query()->findOrFail((int) $draft->json('invoice.id'))->status)
        ->toBe(SalesInvoice::STATUS_DRAFT);

    getJson(lastHistoryUrl($business, $customerA, $product, $piece))
        ->assertOk()
        ->assertJsonPath('last.unit_price', '8.0000')
        ->assertJsonPath('average', '9.0000');
});

it('gives the walk-in customer no history', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customerA, $customerB, $retail] = lastBusiness();

    $walkIn = app(EnsureWalkInCustomerAction::class)($business);

    lastSetPrice($business, $retail, $product, $piece, '10.0000');
    lastPost($business, $warehouse, $walkIn, $product, $piece);

    // Even after a real walk-in sale, the
    // shared anonymous record shows nothing
    // — its "last price" would leak one
    // customer's price into another's sale.
    getJson(lastHistoryUrl($business, $walkIn, $product, $piece))
        ->assertOk()
        ->assertJsonPath('last', null)
        ->assertJsonPath('average', null)
        ->assertJsonPath('last_three', []);
});

it('applies the last price in the preview and in a draft, and it survives posting', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customerA, $customerB, $retail] = lastBusiness();

    lastSeedHistory($business, $retail, $warehouse, $customerA, $product, $piece);

    // The list has moved on to 12.00 — the
    // applied price is the last sale's 8.00,
    // not the list price.
    lastSetPrice($business, $retail, $product, $piece, '12.0000');

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", [
        'customer_id' => (int) $customerA->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
            'use_last_price' => true,
        ]],
    ])->assertOk()->assertJsonPath('lines.0.unit_price', '8.0000');

    // No customer, no history to apply.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
            'use_last_price' => true,
        ]],
    ])->assertStatus(422)->assertJsonValidationErrors('lines');

    // A customer with no history refuses
    // the same way.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", [
        'customer_id' => (int) $customerB->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
            'use_last_price' => true,
        ]],
    ])->assertStatus(422)->assertJsonValidationErrors('lines');

    // The draft stores the applied price
    // (2 × 8.00 net 16.00, tax 2.24, total
    // 18.24) and the flag; posting does NOT
    // revert it to the 12.00 list price.
    $payload = lastDraftPayload($warehouse, $customerA, $product, $piece);
    $payload['lines'][0]['use_last_price'] = true;
    $draft = postJson("/businesses/{$business->getKey()}/sales/invoices", $payload);
    $draft->assertCreated()->assertJsonPath('invoice.total_amount', '18.2400');

    $invoiceId = (int) $draft->json('invoice.id');
    $line = SalesInvoiceLine::query()->where('sales_invoice_id', $invoiceId)->firstOrFail();

    expect($line->unit_price)->toBe('8.0000')->and((bool) $line->use_last_price)->toBeTrue();

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) lastMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) lastCashbox($business)->getKey(),
            'amount' => '18.2400',
        ]],
    ])->assertStatus(302);

    $posted = SalesInvoice::query()->findOrFail($invoiceId);

    expect($posted->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($posted->total_amount)->toBe('18.2400')
        ->and($posted->lines()->firstOrFail()->unit_price)->toBe('8.0000');
});

it('returns 404 for foreign ids and 422 for an unassigned unit', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customerA, $customerB, $retail] = lastBusiness();

    $otherOwner = actingAsOwner();
    $otherBusiness = createBusinessFor($otherOwner);
    $otherCustomer = Customer::factory()->create(['business_id' => $otherBusiness->getKey()]);
    $otherProduct = createProduct(['business_id' => $otherBusiness->getKey()]);

    // actingAsOwner() re-authenticates as the
    // other owner — come back to this
    // business's owner, or every request
    // 404s at accessibleBusiness.
    actingAs($owner);

    // A customer or product from another
    // business never leaks existence.
    getJson(lastHistoryUrl($business, $otherCustomer, $product, $piece))->assertStatus(404);
    getJson(lastHistoryUrl($business, $customerA, $otherProduct, $piece))->assertStatus(404);

    // A unit from another product is not
    // assigned to this one.
    $foreignUnit = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'وحدة غريبة']);
    getJson(lastHistoryUrl($business, $customerA, $product, $foreignUnit))->assertStatus(422);

    // And a foreign business is 404 on the
    // whole endpoint.
    actingAs($otherOwner);
    getJson(lastHistoryUrl($business, $customerA, $product, $piece))->assertStatus(404);
});

it('allows the cashier and refuses the warehouse user', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customerA, $customerB, $retail] = lastBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);
    getJson(lastHistoryUrl($business, $customerA, $product, $piece))->assertOk();

    $warehouseUser = createUser();
    addMemberWithRole($warehouseUser, $business, RoleTemplates::TEMPLATE_WAREHOUSE);
    actingAs($warehouseUser);
    getJson(lastHistoryUrl($business, $customerA, $product, $piece))->assertStatus(403);
});
