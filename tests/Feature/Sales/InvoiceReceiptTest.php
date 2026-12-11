<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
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
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/**
 * Item 3 (v3): the draft-invoice receipt must stay inside the app
 * (redirect to the invoice with an Arabic flash error), never the
 * raw Laravel abort page — and a posted invoice must still print.
 *
 * Setup mirrors the proven SalesInvoicesTest F8.2 business: a
 * standard-class product priced 10.00 a piece in the seeded Retail
 * list, 100 pieces on hand at 6.00 average cost, a 14% tax rate,
 * cash accounts, the default payment methods and a regular customer.
 *
 * @return array{0: Business, 1: User, 2: Product, 3: Unit, 4: Warehouse, 5: Customer}
 */
function irtBusiness(): array
{
    [$product, $piece] = conversionProduct();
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

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $product, $piece, $warehouse, $customer];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function irtDraftPayload(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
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

/** @param array<string, mixed> $payload */
function irtCreateDraft(Business $business, array $payload): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", $payload);
    $response->assertCreated();

    return (int) $response->json('invoice.id');
}

function irtReceiptUrl(Business $business, int $invoiceId): string
{
    return "/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/receipt";
}

it('redirects a draft invoice receipt to the invoice with an Arabic flash error, not a raw error page', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer] = irtBusiness();

    $draftId = irtCreateDraft($business, irtDraftPayload($business, $warehouse, $customer, $product, $piece));

    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_DRAFT);

    get(irtReceiptUrl($business, $draftId))
        ->assertRedirect("/businesses/{$business->getKey()}/sales/invoices/{$draftId}")
        ->assertSessionHas('error', __('sales.receipt_draft_refused'));

    // The refused message itself is Arabic (from lang/ar).
    expect(__('sales.receipt_draft_refused'))->toContain('مسودة');
});

it('still prints the receipt for a posted invoice', function (): void {
    [$business, $owner, $product, $piece, $warehouse, $customer] = irtBusiness();

    post("/businesses/{$business->getKey()}/sales/invoices", irtDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'payment_type' => 'credit',
        'submit_action' => 'post',
    ]))->assertStatus(302);

    $invoice = SalesInvoice::query()->orderByDesc('id')->firstOrFail();

    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED);

    get(irtReceiptUrl($business, (int) $invoice->getKey()))
        ->assertOk()
        ->assertSee($invoice->document_number)
        ->assertDontSee('Stack trace');
});
