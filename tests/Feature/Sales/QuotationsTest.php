<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationRevision;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/**
 * Quotations (F8.7, E8.10): draft → sent → accepted/expired/rejected, revisions preserved,
 * conversion to a draft invoice without duplicating quantities, prices or discounts.
 */
beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with TWO EXEMPT products priced 10.00 a piece in the
 * seeded Retail list (so totals are round: 10 pieces = 100.00),
 * one regular customer, a cashier and a manager. The products are
 * exempt so the quotation math is exact — no tax enters the totals.
 * Quotations hold no stock, so nothing is stocked here.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: Product, 5: Product, 6: Unit, 7: Branch, 8: Warehouse, 9: Customer, 10: PriceList}
 */
function quoBusiness(): array
{
    [$productA, $piece, $carton] = conversionProduct();
    $business = $productA->business;
    $owner = auth()->user();

    $productA->update(['tax_class' => 'exempt', 'barcode' => '6221234567890']);

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $productA->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);

    $category = $productA->category;
    $productB = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'tax_class' => 'exempt',
    ]);
    assignUnit($productB, $piece, 'base', '1');
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $productB->getKey(),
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

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $branch, $warehouse, $customer, $retail];
}

/**
 * A valid quotation payload for one 10-piece line.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function quoPayload(Business $business, Branch $branch, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
{
    return array_merge([
        'customer_id' => (int) $customer->getKey(),
        'branch_id' => (int) $branch->getKey(),
        'valid_until' => '2027-01-01',
        'invoice_discount_amount' => '0',
        'is_tax_inclusive' => false,
        'notes' => 'A test quotation',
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

function quoSetFloor(Business $business, PriceList $list, Product $product, Unit $unit, string $floor): void
{
    ProductPrice::query()->updateOrCreate(
        [
            'business_id' => $business->getKey(),
            'price_list_id' => $list->getKey(),
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => $unit->getKey(),
        ],
        ['price' => '10.0000', 'min_quantity' => 1, 'minimum_price' => $floor],
    );
}

function quoSetPrice(Business $business, PriceList $list, Product $product, Unit $unit, string $price): void
{
    ProductPrice::query()->updateOrCreate(
        [
            'business_id' => $business->getKey(),
            'price_list_id' => $list->getKey(),
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => $unit->getKey(),
        ],
        ['price' => $price, 'min_quantity' => 1],
    );
}

/** @return array<string, mixed> */
function quoApproval(User $approver, string $reason = 'عميل مهم — اعتماد خصم'): array
{
    return [
        'approver_email' => $approver->email,
        'approver_password' => 'password',
        'reason' => $reason,
    ];
}

/**
 * Create a quotation.
 *
 * @param  array<string, mixed>  $payload
 * @return TestResponse<JsonResponse>
 */
function quoCreate(Business $business, array $payload): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/quotations", $payload);
}

/** @return TestResponse<RedirectResponse> */
function quoSend(Business $business, int $quotationId): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/send");
}

/** @return TestResponse<RedirectResponse> */
function quoAccept(Business $business, int $quotationId): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/accept");
}

/** @return TestResponse<RedirectResponse> */
function quoReject(Business $business, int $quotationId): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/reject");
}

/**
 * @param  array<string, mixed>  $payload
 * @return TestResponse<JsonResponse>
 */
function quoConvert(Business $business, int $quotationId, array $payload = []): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/convert", $payload);
}

it('runs the lifecycle draft → sent → accepted and converts to a draft invoice', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece))
        ->assertCreated()
        ->json('quotation.id');

    $quotation = Quotation::find($quotationId);
    expect($quotation->document_number)->toBe('QTN-0001')
        ->and($quotation->status)->toBe('draft')
        ->and($quotation->version)->toBe(1)
        ->and($quotation->total_amount)->toBe('100.0000');

    quoSend($business, $quotationId)->assertRedirect();
    expect($quotation->fresh()->status)->toBe('sent');

    quoAccept($business, $quotationId)->assertRedirect();
    $quotation->refresh();
    expect($quotation->status)->toBe('accepted')
        ->and($quotation->accepted_at)->not->toBeNull();

    $invoiceId = (int) quoConvert($business, $quotationId)
        ->assertCreated()
        ->json('invoice.id');

    $invoice = SalesInvoice::find($invoiceId);
    expect($invoice->status)->toBe('draft')
        ->and($invoice->total_amount)->toBe('100.0000')
        ->and($invoice->lines)->toHaveCount(1)
        ->and($invoice->lines->first()->unit_quantity)->toBe('10.000')
        ->and($invoice->lines->first()->unit_price)->toBe('10.0000');

    expect($quotation->fresh()->converted_invoice_id)->toBe($invoiceId);

    // A second conversion is refused — the quotation converts exactly once.
    quoConvert($business, $quotationId)->assertUnprocessable();
});

it('rejects a sent quotation and refuses to accept a rejected one', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece))
        ->assertCreated()
        ->json('quotation.id');

    quoAccept($business, $quotationId)->assertUnprocessable();

    quoSend($business, $quotationId)->assertRedirect();
    quoReject($business, $quotationId)->assertRedirect();
    expect(Quotation::find($quotationId)->status)->toBe('rejected');

    quoAccept($business, $quotationId)->assertUnprocessable();
});

it('expires a sent quotation lazily once its validity date has passed', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece))
        ->assertCreated()
        ->json('quotation.id');

    quoSend($business, $quotationId)->assertRedirect();

    // The validity date passes: the next list view flips it to expired.
    Quotation::find($quotationId)->update(['valid_until' => '2026-12-01']);

    get("/businesses/{$business->getKey()}/sales/quotations")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('quotations.data', 1)
            ->where('quotations.data.0.status', 'expired'));

    expect(Quotation::find($quotationId)->status)->toBe('expired');
    quoAccept($business, $quotationId)->assertUnprocessable();
});

it('refuses to send a quotation whose validity date is already past', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece))
        ->assertCreated()
        ->json('quotation.id');

    Quotation::find($quotationId)->update(['valid_until' => '2026-12-01']);

    quoSend($business, $quotationId)->assertUnprocessable();
});

it('preserves the replaced state as a revision when a sent quotation is edited', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece))
        ->assertCreated()
        ->json('quotation.id');

    quoSend($business, $quotationId)->assertRedirect();

    $payload = quoPayload($business, $branch, $customer, $product, $piece, [
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '5',
                'discount_percent' => '0',
                'is_tax_inclusive' => null,
            ],
        ],
    ]);

    putJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}", $payload)
        ->assertOk();

    $quotation = Quotation::find($quotationId);
    expect($quotation->status)->toBe('draft')
        ->and($quotation->version)->toBe(2)
        ->and($quotation->total_amount)->toBe('50.0000')
        ->and($quotation->lines)->toHaveCount(1);

    $revision = QuotationRevision::where('quotation_id', $quotationId)->first();
    expect($revision)->not->toBeNull()
        ->and($revision->version)->toBe(1)
        ->and($revision->snapshot['total_amount'])->toBe('100.0000')
        ->and($revision->snapshot['lines'])->toHaveCount(1);
});

it('converts without duplicating quantities, prices or discounts', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    quoSetPrice($business, $retail, $second, $piece, '20.00');

    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece, [
        'invoice_discount_amount' => '5',
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '10',
                'discount_percent' => '10',
                'is_tax_inclusive' => null,
            ],
            [
                'product_id' => (int) $second->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '5',
                'discount_percent' => '0',
                'is_tax_inclusive' => null,
            ],
        ],
    ]))->assertCreated()->json('quotation.id');

    $quotation = Quotation::find($quotationId);
    expect($quotation->total_amount)->toBe('185.0000');

    quoSend($business, $quotationId)->assertRedirect();
    quoAccept($business, $quotationId)->assertRedirect();

    $invoiceId = (int) quoConvert($business, $quotationId, ['warehouse_id' => (int) $warehouse->getKey()])
        ->assertCreated()
        ->json('invoice.id');

    $invoice = SalesInvoice::find($invoiceId);
    expect($invoice->total_amount)->toBe($quotation->total_amount)
        ->and($invoice->discount_amount)->toBe('5.0000')
        ->and($invoice->lines)->toHaveCount(2);

    // The invoice discount is allocated pro-rata across the lines
    // (F8.1) and each line's taxable base is rounded to 2dp (Section
    // 2): 90.00 − 5.00 × 90/190 = 87.6316 → 87.63, 100.00 − 5.00 ×
    // 100/190 = 97.3684 → 97.37. The converted lines carry exactly
    // the quotation's computed lines — same quantities, prices,
    // discount percents and allocated totals — so nothing is priced
    // or discounted twice.
    $quotationLines = $quotation->lines->keyBy('product_id');

    $firstLine = $invoice->lines->firstWhere('product_id', $product->getKey());
    expect($firstLine->unit_quantity)->toBe('10.000')
        ->and($firstLine->unit_price)->toBe('10.0000')
        ->and($firstLine->discount_percent)->toBe('10.0000')
        ->and($firstLine->line_total)->toBe('87.6300')
        ->and($firstLine->line_total)->toBe($quotationLines[$product->getKey()]->line_total);

    $secondLine = $invoice->lines->firstWhere('product_id', $second->getKey());
    expect($secondLine->unit_quantity)->toBe('5.000')
        ->and($secondLine->unit_price)->toBe('20.0000')
        ->and($secondLine->line_total)->toBe('97.3700')
        ->and($secondLine->line_total)->toBe($quotationLines[$second->getKey()]->line_total);
});

it('refuses to convert an accepted quotation whose validity date has passed', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece))
        ->assertCreated()
        ->json('quotation.id');

    quoSend($business, $quotationId)->assertRedirect();
    quoAccept($business, $quotationId)->assertRedirect();

    Quotation::find($quotationId)->update(['valid_until' => '2026-12-01']);

    quoConvert($business, $quotationId)->assertUnprocessable();
});

it('refuses a quotation with a price below the floor, even with a manager approval', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    quoSetFloor($business, $retail, $product, $piece, '9.00');

    $payload = quoPayload($business, $branch, $customer, $product, $piece, [
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '10',
                'discount_percent' => '50',
                'is_tax_inclusive' => null,
            ],
        ],
    ]);

    // A 50% discount takes the 10.00 price to 5.00 — below the 9.00
    // floor, and the floor is a hard block for everyone (F8.5).
    quoCreate($business, $payload)->assertUnprocessable();

    $payload['approval'] = quoApproval($manager);
    quoCreate($business, $payload)->assertUnprocessable();
});

it('accepts a discount above the maker limit on a quotation with a manager approval', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    actingAs($cashier);

    $payload = quoPayload($business, $branch, $customer, $product, $piece, [
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '10',
                'discount_percent' => '10',
                'is_tax_inclusive' => null,
            ],
        ],
    ]);

    // A 10% discount is above the cashier's 5% limit.
    quoCreate($business, $payload)->assertUnprocessable();

    $payload['approval'] = quoApproval($manager);
    quoCreate($business, $payload)->assertCreated();
});

it('renders the print view and a WhatsApp share link for the customer', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece))
        ->assertCreated()
        ->json('quotation.id');

    get("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('quotation.document_number', 'QTN-0001')
            ->where('whatsappUrl', fn ($url) => is_string($url) && str_contains($url, 'wa.me')));

    get("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/print")
        ->assertOk()
        ->assertSee('QTN-0001');
});

it('returns no WhatsApp link when the customer has no phone', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $phoneless = Customer::factory()->create(['business_id' => $business->getKey(), 'phone' => null]);

    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $phoneless, $product, $piece))
        ->assertCreated()
        ->json('quotation.id');

    get("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('whatsappUrl', null));
});

it('refuses quotation work to a user without the sales permission', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $warehouseUser = createUser();
    addMemberWithRole(
        $warehouseUser,
        $business,
        RoleTemplates::TEMPLATE_WAREHOUSE,
        branchId: (int) $branch->getKey(),
        warehouseId: (int) $warehouse->getKey(),
    );
    actingAs($warehouseUser);

    quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece))
        ->assertForbidden();
});

it('saves a negotiated unit price and an amount line discount, and edits them back', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    // List price is 10.00; quote 8.00 a piece × 10 = 80.00, minus a
    // fixed 8.00 line discount = 72.00.
    $payload = quoPayload($business, $branch, $customer, $product, $piece, [
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '10',
                'discount_type' => 'amount',
                'discount_amount' => '8',
                'unit_price_override' => '8',
                'is_tax_inclusive' => null,
            ],
        ],
    ]);

    $quotationId = (int) quoCreate($business, $payload)->assertCreated()->json('quotation.id');

    $line = Quotation::find($quotationId)->lines->first();
    expect($line->unit_price)->toBe('8.0000')
        ->and($line->unit_price_override)->toBe('8.0000')
        ->and($line->discount_type)->toBe('amount')
        ->and($line->discount_amount)->toBe('8.0000')
        ->and(Quotation::find($quotationId)->total_amount)->toBe('72.0000');

    // Edit prefill carries the override + discount mode back.
    get("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canEditPrice', true)
            ->where('quotation.lines.0.unit_price_override', '8.0000')
            ->where('quotation.lines.0.discount_type', 'amount'));

    // Re-saving the same payload keeps the negotiated price.
    putJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}", $payload)->assertOk();
    expect(Quotation::find($quotationId)->total_amount)->toBe('72.0000')
        ->and(Quotation::find($quotationId)->lines->first()->unit_price_override)->toBe('8.0000');
});

it('refuses a negotiated unit price to a user without sales.edit_price', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    actingAs($cashier);

    quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece, [
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '10',
                'discount_percent' => '0',
                'unit_price_override' => '8',
                'is_tax_inclusive' => null,
            ],
        ],
    ]))->assertUnprocessable()->assertJsonValidationErrors('lines');

    expect(Quotation::query()->count())->toBe(0);
});

it('accepts the invoice discount as type + value and stores the entered choice', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $payload = quoPayload($business, $branch, $customer, $product, $piece);
    unset($payload['invoice_discount_amount']);
    $payload['invoice_discount_type'] = 'percent';
    $payload['invoice_discount_value'] = '10';

    $quotationId = (int) quoCreate($business, $payload)->assertCreated()->json('quotation.id');

    $quotation = Quotation::find($quotationId);
    expect($quotation->discount_amount)->toBe('10.0000')
        ->and($quotation->invoice_discount_type)->toBe('percent')
        ->and($quotation->invoice_discount_value)->toBe('10.0000')
        ->and($quotation->total_amount)->toBe('90.0000');
});

it('carries the negotiated price into the converted invoice even after the list price moves', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece, [
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '10',
                'discount_type' => 'amount',
                'discount_amount' => '8',
                'unit_price_override' => '8',
                'is_tax_inclusive' => null,
            ],
            [
                'product_id' => (int) $second->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '5',
                'discount_percent' => '0',
                'is_tax_inclusive' => null,
            ],
        ],
    ]))->assertCreated()->json('quotation.id');

    quoSend($business, $quotationId)->assertRedirect();
    quoAccept($business, $quotationId)->assertRedirect();

    // The list moves after acceptance: the negotiated line must
    // keep 8.00, the plain line re-prices to the new list.
    quoSetPrice($business, $retail, $product, $piece, '12.00');
    quoSetPrice($business, $retail, $second, $piece, '20.00');

    $invoiceId = (int) quoConvert($business, $quotationId, ['warehouse_id' => (int) $warehouse->getKey()])
        ->assertCreated()
        ->json('invoice.id');

    $invoice = SalesInvoice::find($invoiceId);
    $negotiated = $invoice->lines->firstWhere('product_id', $product->getKey());
    expect($negotiated->unit_price)->toBe('8.0000')
        ->and($negotiated->unit_price_override)->toBe('8.0000')
        ->and($negotiated->discount_type)->toBe('amount')
        ->and($negotiated->discount_amount)->toBe('8.0000')
        ->and($negotiated->line_total)->toBe('72.0000');

    $plain = $invoice->lines->firstWhere('product_id', $second->getKey());
    expect($plain->unit_price)->toBe('20.0000')
        ->and($plain->unit_price_override)->toBeNull();
});

it('carries the negotiated price into a converted sales order', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece, [
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '10',
                'discount_percent' => '0',
                'unit_price_override' => '8',
                'is_tax_inclusive' => null,
            ],
        ],
    ]))->assertCreated()->json('quotation.id');

    quoSend($business, $quotationId)->assertRedirect();
    quoAccept($business, $quotationId)->assertRedirect();

    quoSetPrice($business, $retail, $product, $piece, '12.00');

    $orderId = (int) postJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/convert-to-order", [
        'warehouse_id' => (int) $warehouse->getKey(),
    ])->assertCreated()->json('order.id');

    $orderLine = SalesOrder::find($orderId)->lines->first();
    expect($orderLine->unit_price)->toBe('8.0000')
        ->and($orderLine->unit_price_override)->toBe('8.0000')
        ->and(SalesOrder::find($orderId)->total_amount)->toBe('80.0000');
});

it('adds a line addition percent on top of the net and deducts no stock and collects no payment', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $balancesBefore = StockBalance::query()->count();
    $movementsBefore = StockMovement::query()->count();
    $paymentsBefore = Payment::query()->count();

    // Gross 10 × 10 = 100; +10% line addition = 110 (exempt).
    $quotationId = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece, [
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '10',
                'discount_type' => 'percent',
                'discount_percent' => '10',
                'adjustment_direction' => 'addition',
                'is_tax_inclusive' => null,
            ],
        ],
    ]))->assertCreated()->json('quotation.id');

    $quotation = Quotation::find($quotationId);
    expect($quotation->total_amount)->toBe('110.0000')
        ->and($quotation->lines->first()->discount_amount)->toBe('-10.0000')
        ->and($quotation->lines->first()->adjustment_direction)->toBe('addition')
        ->and($quotation->invoice_adjustment_direction)->toBe('discount');

    // Send + accept still move no stock and take no payment:
    // a quotation is an offer, never an issue or a collection.
    quoSend($business, $quotationId)->assertRedirect();
    quoAccept($business, $quotationId)->assertRedirect();

    expect(StockBalance::query()->count())->toBe($balancesBefore)
        ->and(StockMovement::query()->count())->toBe($movementsBefore)
        ->and(Payment::query()->count())->toBe($paymentsBefore);
});

it('adds a quotation addition amount and allocates it signed', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $payload = quoPayload($business, $branch, $customer, $product, $piece);
    unset($payload['invoice_discount_amount']);
    $payload['invoice_discount_type'] = 'amount';
    $payload['invoice_discount_value'] = '5';
    $payload['invoice_adjustment_direction'] = 'addition';

    $quotationId = (int) quoCreate($business, $payload)->assertCreated()->json('quotation.id');

    $quotation = Quotation::find($quotationId);
    // Gross 100 + 5 quotation addition = 105.
    expect($quotation->discount_amount)->toBe('-5.0000')
        ->and($quotation->invoice_adjustment_direction)->toBe('addition')
        ->and($quotation->invoice_discount_type)->toBe('amount')
        ->and($quotation->invoice_discount_value)->toBe('5.0000')
        ->and($quotation->total_amount)->toBe('105.0000')
        ->and($quotation->lines->first()->allocated_discount_amount)->toBe('-5.0000');
});

it('keeps line and quotation additions through an edit round trip', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $payload = quoPayload($business, $branch, $customer, $product, $piece, [
        'lines' => [
            [
                'product_id' => (int) $product->getKey(),
                'variant_id' => null,
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '10',
                'discount_type' => 'percent',
                'discount_percent' => '10',
                'adjustment_direction' => 'addition',
                'is_tax_inclusive' => null,
            ],
        ],
    ]);
    unset($payload['invoice_discount_amount']);
    $payload['invoice_discount_type'] = 'amount';
    $payload['invoice_discount_value'] = '5';
    $payload['invoice_adjustment_direction'] = 'addition';

    // Gross 100 + 10 line addition + 5 quotation addition = 115.
    $quotationId = (int) quoCreate($business, $payload)->assertCreated()->json('quotation.id');
    expect(Quotation::find($quotationId)->total_amount)->toBe('115.0000');

    // Edit prefill carries both directions back.
    get("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('quotation.invoice_adjustment_direction', 'addition')
            ->where('quotation.lines.0.adjustment_direction', 'addition'));

    putJson("/businesses/{$business->getKey()}/sales/quotations/{$quotationId}", $payload)->assertOk();

    $after = Quotation::find($quotationId);
    expect($after->total_amount)->toBe('115.0000')
        ->and($after->discount_amount)->toBe('-5.0000')
        ->and($after->invoice_adjustment_direction)->toBe('addition')
        ->and($after->lines->first()->discount_amount)->toBe('-10.0000')
        ->and($after->lines->first()->adjustment_direction)->toBe('addition');
});

it('carries additions and the negotiated price into the converted invoice and order', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $makeQuotation = function () use ($business, $branch, $customer, $product, $piece): int {
        $payload = quoPayload($business, $branch, $customer, $product, $piece, [
            'lines' => [
                [
                    'product_id' => (int) $product->getKey(),
                    'variant_id' => null,
                    'unit_id' => (int) $piece->getKey(),
                    'unit_quantity' => '10',
                    'discount_type' => 'amount',
                    'discount_amount' => '8',
                    'adjustment_direction' => 'addition',
                    'unit_price_override' => '8',
                    'is_tax_inclusive' => null,
                ],
            ],
        ]);
        unset($payload['invoice_discount_amount']);
        $payload['invoice_discount_type'] = 'amount';
        $payload['invoice_discount_value'] = '2';
        $payload['invoice_adjustment_direction'] = 'addition';

        // Negotiated 8 × 10 = 80 + 8 line addition + 2 quotation
        // addition = 90.
        $quotationId = (int) quoCreate($business, $payload)->assertCreated()->json('quotation.id');
        expect(Quotation::find($quotationId)->total_amount)->toBe('90.0000');
        quoSend($business, $quotationId)->assertRedirect();
        quoAccept($business, $quotationId)->assertRedirect();

        return $quotationId;
    };

    $invoiceQuotationId = $makeQuotation();
    $orderQuotationId = $makeQuotation();

    // The list moves after acceptance: the negotiated price and
    // both additions must survive conversion unchanged.
    quoSetPrice($business, $retail, $product, $piece, '12.00');

    $invoiceId = (int) quoConvert($business, $invoiceQuotationId, ['warehouse_id' => (int) $warehouse->getKey()])
        ->assertCreated()
        ->json('invoice.id');

    $invoice = SalesInvoice::find($invoiceId);
    expect($invoice->total_amount)->toBe('90.0000')
        ->and($invoice->discount_amount)->toBe('-2.0000')
        ->and($invoice->invoice_adjustment_direction)->toBe('addition')
        ->and($invoice->lines->first()->unit_price_override)->toBe('8.0000')
        ->and($invoice->lines->first()->discount_amount)->toBe('-8.0000')
        ->and($invoice->lines->first()->adjustment_direction)->toBe('addition');

    $orderId = (int) postJson("/businesses/{$business->getKey()}/sales/quotations/{$orderQuotationId}/convert-to-order", [
        'warehouse_id' => (int) $warehouse->getKey(),
    ])->assertCreated()->json('order.id');

    $order = SalesOrder::find($orderId);
    expect($order->total_amount)->toBe('90.0000')
        ->and($order->discount_amount)->toBe('-2.0000')
        ->and($order->invoice_adjustment_direction)->toBe('addition')
        ->and($order->lines->first()->unit_price_override)->toBe('8.0000')
        ->and($order->lines->first()->discount_amount)->toBe('-8.0000')
        ->and($order->lines->first()->adjustment_direction)->toBe('addition');
});

it('refuses adjustment percents over their caps but allows an addition over 100', function (): void {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer, $retail] = quoBusiness();

    $line = fn (array $overrides): array => quoPayload($business, $branch, $customer, $product, $piece, [
        'lines' => [array_merge([
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
            'discount_type' => 'percent',
            'is_tax_inclusive' => null,
        ], $overrides)],
    ]);

    // Line discount percent over 100.
    quoCreate($business, $line(['discount_percent' => '101']))->assertStatus(422);

    // Line addition percent over 1000.
    quoCreate($business, $line([
        'discount_percent' => '1001',
        'adjustment_direction' => 'addition',
    ]))->assertStatus(422);

    // Quotation discount percent over 100.
    $payload = quoPayload($business, $branch, $customer, $product, $piece);
    unset($payload['invoice_discount_amount']);
    $payload['invoice_discount_type'] = 'percent';
    $payload['invoice_discount_value'] = '101';
    quoCreate($business, $payload)->assertStatus(422);

    // Quotation addition percent over 1000.
    $payload['invoice_discount_value'] = '1001';
    $payload['invoice_adjustment_direction'] = 'addition';
    quoCreate($business, $payload)->assertStatus(422);

    // An addition percent over 100 is allowed: 100 + 150% = 250.
    $quotationId = (int) quoCreate($business, $line([
        'discount_percent' => '150',
        'adjustment_direction' => 'addition',
    ]))->assertCreated()->json('quotation.id');
    expect(Quotation::find($quotationId)->total_amount)->toBe('250.0000');
});

it('defaults a converted quotation to the active sellable warehouse in its own branch', function (int $attempt) {
    [$business, $owner, $cashier, $manager, $product, $second, $piece, $branch, $warehouse, $customer] = quoBusiness();
    $warehouse->update(['warehouse_type' => Warehouse::TYPE_QUARANTINE]);
    $other = createBranch(['business_id' => $business->id]);
    Warehouse::factory()->create(['business_id' => $business->id, 'branch_id' => $other->id, 'warehouse_type' => Warehouse::TYPE_SELLABLE]);
    $right = Warehouse::factory()->create(['business_id' => $business->id, 'branch_id' => $branch->id, 'warehouse_type' => Warehouse::TYPE_SELLABLE]);
    $id = (int) quoCreate($business, quoPayload($business, $branch, $customer, $product, $piece))->assertCreated()->json('quotation.id');
    quoSend($business, $id)->assertRedirect();
    quoAccept($business, $id)->assertRedirect();
    quoConvert($business, $id)->assertCreated()->assertJsonPath('invoice.warehouse_id', $right->id);
})->with([1, 2, 3, 4, 5]);
