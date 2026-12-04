<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/**
 * Minimal POS setup (same shape as the F8.2 fixture): a standard-class
 * product priced 10.00 a piece in the seeded Retail list, 100 pieces on
 * hand at 6.00 average cost, a 14% tax rate, cash/instapay accounts,
 * the default payment methods, a regular customer.
 *
 * @return array{0: Business, 1: User, 2: Product, 3: Unit, 4: Warehouse, 5: Customer}
 */
function chkBusiness(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['tax_class' => 'standard']);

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

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $product, $piece, $warehouse, $customer];
}

function chkCashbox(Business $business): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->firstOrFail();
}

function chkMethod(Business $business, string $code): PaymentMethod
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
function chkDraftPayload(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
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
 * @param  array<int, array<string, mixed>>  $splits
 * @return array<string, mixed>
 */
function chkCheckoutPayload(array $splits, string $key): array
{
    return [
        'idempotency_key' => $key,
        'splits' => $splits,
    ];
}

it('replays a checkout with the same idempotency key instead of double-posting', function () {
    [$business, $owner, $product, $piece, $warehouse, $customer] = chkBusiness();

    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", chkDraftPayload($business, $warehouse, $customer, $product, $piece));
    $response->assertCreated();
    $draftId = (int) $response->json('invoice.id');

    // 2 pieces at 10.00 + 14% tax = 22.80 total.
    $key = (string) Str::uuid();
    $splits = [[
        'payment_method_id' => (int) chkMethod($business, 'cash')->getKey(),
        'cash_account_id' => (int) chkCashbox($business)->getKey(),
        'amount' => '22.8000',
    ]];

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", chkCheckoutPayload($splits, $key))
        ->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and(JournalEntry::query()->where('source_type', 'sales_invoice')->where('source_id', $draftId)->count())->toBe(1)
        ->and(Payment::query()->where('business_id', $business->getKey())->count())->toBe(1);

    // The retry after a lost response: the same key returns the posted
    // sale instead of posting again.
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", chkCheckoutPayload($splits, $key))
        ->assertStatus(302);

    expect(JournalEntry::query()->where('source_type', 'sales_invoice')->where('source_id', $draftId)->count())->toBe(1)
        ->and(Payment::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('refuses a checkout with a different idempotency key after posting', function () {
    [$business, $owner, $product, $piece, $warehouse, $customer] = chkBusiness();

    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", chkDraftPayload($business, $warehouse, $customer, $product, $piece));
    $response->assertCreated();
    $draftId = (int) $response->json('invoice.id');

    $splits = [[
        'payment_method_id' => (int) chkMethod($business, 'cash')->getKey(),
        'cash_account_id' => (int) chkCashbox($business)->getKey(),
        'amount' => '22.8000',
    ]];

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", chkCheckoutPayload($splits, (string) Str::uuid()))
        ->assertStatus(302);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", chkCheckoutPayload($splits, (string) Str::uuid()))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['idempotency_key']);
});

it('retries a draft save against the same draft instead of duplicating it', function () {
    [$business, $owner, $product, $piece, $warehouse, $customer] = chkBusiness();

    $payload = chkDraftPayload($business, $warehouse, $customer, $product, $piece);

    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", $payload);
    $response->assertCreated();
    $draftId = (int) $response->json('invoice.id');

    // The save response is lost; the POS re-sends the same draft as a
    // PUT against the same id. It must update, not duplicate.
    putJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}", $payload)
        ->assertOk();

    expect(SalesInvoice::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(SalesInvoice::query()->findOrFail($draftId)->lines()->count())->toBe(1);
});

it('keeps the checkout idempotency key stable per draft and shows the offline states', function () {
    $pos = (string) file_get_contents(base_path('resources/js/Pages/Business/Sales/Pos.vue'));

    // The key is minted when the checkout opens for a draft — never
    // inside confirmCheckout, where a retry would mint a new one and
    // turn the safe replay into a post_conflict.
    $confirmStart = strpos($pos, 'function confirmCheckout');
    expect($confirmStart)->not->toBeFalse();
    $confirm = substr($pos, $confirmStart, 1200);
    expect($confirm)->not->toContain('randomUUID')
        ->and($pos)->toContain('checkoutDraftId')
        ->and($pos)->toContain('onNetworkError')
        // The dialog shows the pending state, the failed state with a
        // retry button, and the "not confirmed yet" message.
        ->and($pos)->toContain('connectivity.checkout_pending')
        ->and($pos)->toContain('connectivity.checkout_failed')
        ->and($pos)->toContain('connectivity.retry_checkout')
        ->and($pos)->toContain('connectivity.not_posted_yet')
        // The shell mounts the connectivity banner on every page.
        ->and((string) file_get_contents(base_path('resources/js/Layouts/AppLayout.vue')))->toContain('ConnectivityBanner')
        // The composable reports the browser's connectivity and
        // listens for both transitions.
        ->and((string) file_get_contents(base_path('resources/js/composables/useConnectivity.ts')))->toContain('navigator.onLine')
        ->and((string) file_get_contents(base_path('resources/js/composables/useConnectivity.ts')))->toContain('addEventListener("online"')
        ->and((string) file_get_contents(base_path('resources/js/composables/useConnectivity.ts')))->toContain('addEventListener("offline"');
});
