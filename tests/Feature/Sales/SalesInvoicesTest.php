<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\CloseAccountingPeriodAction;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Actions\CreateCableRollAction;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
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
use App\Modules\Sales\Actions\UpdateSalesInvoiceAction;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\withSession;

/**
 * The F8.2 POS setup (same business):
 * a standard-class product priced 10.00
 * a piece in the seeded Retail list, 100
 * pieces on hand at 6.00 average cost, a
 * 14% tax rate, cash/instapay/vodafone
 * accounts, the default payment methods,
 * a regular customer and a meter product.
 *
 * @return array{0: Business, 1: User, 2: Product, 3: Unit, 4: Unit, 5: Warehouse, 6: Customer, 7: Product, 8: Unit}
 */
function invBusiness(): array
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
    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_INSTAPAY]);
    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_VODAFONE_CASH]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    [$meterProduct, $meter] = invMeterProduct($business, $retail);

    return [$business, $owner, $product, $piece, $carton, $warehouse, $customer, $meterProduct, $meter];
}

/** @return array{0: Product, 1: Unit} */
function invMeterProduct(Business $business, PriceList $list): array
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

function invCashbox(Business $business): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->firstOrFail();
}

function invAccount(Business $business, string $type): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', $type)
        ->firstOrFail();
}

function invMethod(Business $business, string $code): PaymentMethod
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
function invDraftPayload(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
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
function invCheckoutPayload(array $splits, array $overrides = []): array
{
    return array_merge([
        'idempotency_key' => (string) Str::uuid(),
        'splits' => $splits,
    ], $overrides);
}

/** @param array<string, mixed> $payload */
function invCreateDraft(Business $business, array $payload): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", $payload);
    $response->assertCreated();

    return (int) $response->json('invoice.id');
}

function invOnHand(Business $business, Warehouse $warehouse, Product $product): string
{
    $balance = StockBalance::balanceFor(
        (int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null,
    );

    return (string) $balance->on_hand;
}

it('creates a standalone draft with notes and a salesperson, and redirects to the invoice', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    get("/businesses/{$business->getKey()}/sales/invoices/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesInvoiceForm')
            ->where('invoice', null)
            ->has('customers')
            ->has('salespeople'));

    $response = post("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'salesperson_id' => (int) $owner->getKey(),
        'notes' => 'فاتورة آجلة للعميل',
    ]));
    $response->assertStatus(302);

    $invoice = SalesInvoice::query()->orderByDesc('id')->firstOrFail();
    $response->assertRedirect("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}");

    expect($invoice->status)->toBe(SalesInvoice::STATUS_DRAFT)
        ->and($invoice->document_number)->toStartWith('INV-')
        ->and((int) $invoice->salesperson_id)->toBe((int) $owner->getKey())
        ->and($invoice->notes)->toBe('فاتورة آجلة للعميل')
        ->and($invoice->total_amount)->toBe('22.8000');

    // The show page carries the salesperson
    // and the notes (F8.3 UI).
    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesInvoiceShow')
            ->where('invoice.salesperson.name', $owner->name)
            ->where('invoice.notes', 'فاتورة آجلة للعميل'));
});

it('edits a draft notes, salesperson and lines and re-prices it, and keeps the salesperson when the POS updates it', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $salesperson = createUser();
    addMemberWithRole($salesperson, $business, RoleTemplates::TEMPLATE_CASHIER);

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'salesperson_id' => (int) $owner->getKey(),
        'notes' => 'قبل التعديل',
    ]));

    // The draft edit form renders with the
    // stored invoice (F8.3).
    get("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesInvoiceForm')
            ->where('invoice.id', $draftId)
            ->where('invoice.salesperson_id', (int) $owner->getKey()));

    putJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}", invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'salesperson_id' => (int) $salesperson->getKey(),
        'notes' => 'بعد التعديل',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ]))->assertOk();

    // 1 × 10.00 = 10.00 net, 14% VAT 1.40,
    // total 11.40 — re-priced by the engine.
    $draft = SalesInvoice::query()->findOrFail($draftId);
    expect($draft->status)->toBe(SalesInvoice::STATUS_DRAFT)
        ->and((int) $draft->salesperson_id)->toBe((int) $salesperson->getKey())
        ->and($draft->notes)->toBe('بعد التعديل')
        ->and($draft->total_amount)->toBe('11.4000');

    // A POS-style update (no salesperson
    // field) keeps the draft's salesperson.
    putJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}", invDraftPayload($business, $warehouse, $customer, $product, $piece))
        ->assertOk();

    expect(SalesInvoice::query()->findOrFail($draftId)->salesperson_id)->toBe((int) $salesperson->getKey());
});

it('checks out a standalone draft with split payments (E8.5)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    // The checkout posts + pays in one
    // transaction (F8.2 design): a draft
    // goes straight to checkout. A
    // separately-posted invoice is paid via
    // the Payments module (F5.6), not via
    // checkout with a new key — that is a
    // post_conflict by design.
    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'salesperson_id' => (int) $owner->getKey(),
    ]));

    $cashbox = invCashbox($business);
    $instapay = invAccount($business, CashAccount::TYPE_INSTAPAY);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", invCheckoutPayload([
        ['payment_method_id' => (int) invMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) $cashbox->getKey(), 'amount' => '10.0000'],
        ['payment_method_id' => (int) invMethod($business, 'instapay')->getKey(), 'cash_account_id' => (int) $instapay->getKey(), 'amount' => '12.8000', 'external_reference' => 'TXN-1'],
    ]))->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->outstandingAmount())->toBe('0.0000')
        ->and(invOnHand($business, $warehouse, $product))->toBe('98.000');

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($payment->total_amount)->toBe('22.8000')
        ->and($payment->splits()->count())->toBe(2);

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
});

it('checks out partially and leaves the exact outstanding (E8.5)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece));

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", invCheckoutPayload([
        ['payment_method_id' => (int) invMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) invCashbox($business)->getKey(), 'amount' => '10.0000'],
    ]))->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->allocatedAmount())->toBe('10.0000')
        ->and($invoice->outstandingAmount())->toBe('12.8000');
});

it('posts a credit sale with no splits and the full outstanding (E8.5)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece));

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", invCheckoutPayload([]))
        ->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->outstandingAmount())->toBe('22.8000');
    expect(Payment::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('records change due without posting it as a payment (E8.5)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece));
    $cashbox = invCashbox($business);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", invCheckoutPayload([
        ['payment_method_id' => (int) invMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) $cashbox->getKey(), 'amount' => '22.8000'],
    ], ['cash_tendered' => '100.0000']))->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->cash_tendered)->toBe('100.0000')
        ->and($invoice->change_due)->toBe('77.2000');

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();
    $movement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $payment->getKey())
        ->firstOrFail();
    expect((string) $movement->signed_amount)->toBe('22.8000');
});

it('numbers drafts sequentially with distinct numbers across branches', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $first = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece));
    $second = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece));

    // Numbers are allocated at creation
    // (F8.3 plan adjustment §1): two
    // creates on the same branch sequence.
    expect(SalesInvoice::query()->findOrFail($first)->document_number)->toBe('INV-0001')
        ->and(SalesInvoice::query()->findOrFail($second)->document_number)->toBe('INV-0002');

    // Another branch continues the business sequence (fix-v2
    // item 11): numbers are distinct across branch scopes, never
    // a second INV-0001 under a different scope.
    $otherBranch = createBranch(['business_id' => $business->getKey()]);
    $third = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'branch_id' => (int) $otherBranch->getKey(),
    ]));

    expect(SalesInvoice::query()->findOrFail($third)->document_number)->toBe('INV-0003');
});

it('replays a post with the same key and refuses a different key', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece));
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

it('refuses any edit of a posted invoice at the action layer and over HTTP (E8.16)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'notes' => 'الأصلية',
    ]));

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/post", ['idempotency_key' => (string) Str::uuid()])
        ->assertStatus(302);

    // The draft-only guard refuses the edit.
    // Over HTTP the policy answers first
    // (403 — a posted invoice is not
    // editable); the action layer refuses
    // with sales.not_draft (422) when
    // called directly.
    putJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}", invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'notes' => 'معدّلة',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ]))->assertForbidden();

    $failed = false;

    try {
        app(UpdateSalesInvoiceAction::class)(
            $business,
            SalesInvoice::query()->findOrFail($draftId),
            invDraftPayload($business, $warehouse, $customer, $product, $piece, [
                'notes' => 'معدّلة',
            ]),
            $owner,
        );
    } catch (ValidationException $exception) {
        $failed = true;
        expect($exception->errors())->toHaveKey('invoice')
            ->and($exception->errors()['invoice'][0])->toBe(trans('sales.not_draft'));
    }

    expect($failed)->toBeTrue();

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->notes)->toBe('الأصلية')
        ->and($invoice->total_amount)->toBe('22.8000')
        ->and($invoice->lines()->count())->toBe(1);

    // The edit form refuses a posted invoice
    // too (the policy requires a draft).
    get("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/edit")->assertForbidden();
});

it('refuses to delete an invoice (E8.16)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece));

    // No delete route exists at all.
    deleteJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}")->assertStatus(405);

    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_DRAFT);
});

it('refuses to post into the closed current period (E8.16)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece));

    // The journal date is always today, so
    // the closed-period proof closes the
    // period containing today (F8.3 plan
    // adjustment §3).
    $period = AccountingPeriod::query()
        ->where('business_id', $business->getKey())
        ->whereDate('period_start', '<=', now()->toDateString())
        ->whereDate('period_end', '>=', now()->toDateString())
        ->firstOrFail();
    app(CloseAccountingPeriodAction::class)($period, $owner);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/post", ['idempotency_key' => (string) Str::uuid()])
        ->assertStatus(422)
        ->assertJsonValidationErrors('period');

    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_DRAFT);
    expect(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'sales_invoice')->count())->toBe(0);
});

it('refuses a salesperson from another business and a suspended member', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $outsider = createUser();
    postJson("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'salesperson_id' => (int) $outsider->getKey(),
    ]))->assertStatus(422)->assertJsonValidationErrors('salesperson_id');

    $suspended = createUser();
    $member = addMemberWithRole($suspended, $business, RoleTemplates::TEMPLATE_CASHIER);
    $member->update(['status' => BusinessMember::STATUS_SUSPENDED]);

    postJson("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'salesperson_id' => (int) $suspended->getKey(),
    ]))->assertStatus(422)->assertJsonValidationErrors('salesperson_id');

    expect(SalesInvoice::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('lists and filters invoices by number, salesperson, branch, date and outstanding', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer, $meterProduct, $meter] = invBusiness();

    $otherBranch = createBranch(['business_id' => $business->getKey()]);

    // The partial is created first (INV-0001);
    // the draft lives on the other branch
    // (INV-0002 — numbers are distinct across
    // branch scopes, fix-v2 item 11); the paid
    // invoice is INV-0003.
    $partialId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece));
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$partialId}/checkout", invCheckoutPayload([
        ['payment_method_id' => (int) invMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) invCashbox($business)->getKey(), 'amount' => '10.0000'],
    ]))->assertStatus(302);

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'branch_id' => (int) $otherBranch->getKey(),
        'salesperson_id' => (int) $owner->getKey(),
        'notes' => 'مسودة',
    ]));
    $draft = SalesInvoice::query()->findOrFail($draftId);

    $paidId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece));
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$paidId}/checkout", invCheckoutPayload([
        ['payment_method_id' => (int) invMethod($business, 'cash')->getKey(), 'cash_account_id' => (int) invCashbox($business)->getKey(), 'amount' => '22.8000'],
    ]))->assertStatus(302);

    $list = "/businesses/{$business->getKey()}/sales/invoices";

    get($list)->assertOk()->assertInertia(fn ($page) => $page->has('invoices.data', 3));

    // Every number is unique across branch
    // scopes now (fix-v2 item 11), so each
    // number search matches exactly one row.
    $paid = SalesInvoice::query()->findOrFail($paidId);

    get($list.'?q='.$paid->document_number)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $paidId)
            ->where('invoices.data.0.outstanding_amount', '0.0000'));

    get($list.'?q='.$draft->document_number)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices.data', 1));

    get($list.'?salesperson_id='.(int) $owner->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $draftId)
            ->where('invoices.data.0.salesperson.name', $owner->name)
            ->where('invoices.data.0.notes', 'مسودة')
            ->where('invoices.data.0.outstanding_amount', '22.8000'));

    get($list.'?branch_id='.(int) $otherBranch->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices.data', 1)->where('invoices.data.0.id', $draftId));

    get($list.'?status=posted')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices.data', 2));

    // Outstanding = POSTED invoices with a
    // remaining balance (owner decision,
    // 2 Dec 2026): the posted partial only.
    // The draft is excluded even though its
    // full total is unpaid, and the fully
    // paid one is out.
    get($list.'?outstanding=yes')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $partialId)
            ->where('invoices.data.0.outstanding_amount', '12.8000'));

    get($list.'?date_from='.now()->toDateString())
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices.data', 3));

    get($list.'?date_to='.now()->subDay()->toDateString())
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices.data', 0));

    // A filter value from another business
    // returns nothing — it never leaks
    // existence (F2.3 pattern). The actor
    // stays this business's owner; only the
    // filter values are foreign.
    $otherOwner = actingAsOwner();
    $otherBusiness = createBusinessFor($otherOwner);
    $otherCustomer = Customer::factory()->create(['business_id' => $otherBusiness->getKey()]);
    actingAs($owner);

    get($list.'?salesperson_id='.(int) $otherOwner->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices.data', 0));

    get($list.'?customer_id='.(int) $otherCustomer->getKey())
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices.data', 0));
});

it('renders a variant line with its real name on the show page', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    $variant = ProductVariant::factory()->create([
        'product_id' => $product->getKey(),
        'sku' => 'V-RED',
        'name' => 'أحمر',
    ]);
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => $variant->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => (int) $variant->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ]));

    // product_variants has no name_ar
    // column: selecting it returns the
    // literal 'name_ar' on SQLite and 1054
    // on MySQL — the show page must read
    // the real `name`.
    get("/businesses/{$business->getKey()}/sales/invoices/{$draftId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('invoice.lines.0.variant.name', 'أحمر'));
});

it('lists cuttable cable rolls for the form picker', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer, $meterProduct, $meter] = invBusiness();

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

    // The factory's default branch_id is a literal 1 that may
    // not exist on MySQL (auto-increment survives rolled-back
    // test transactions — CI #15: 1452). Use the fixture's real
    // branch, in this business.
    $otherWarehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
    ]);
    $otherRoll = app(CreateCableRollAction::class)($business, $meterProduct, [
        'original_length_m' => '50',
        'total_cost' => '250.0000',
        'warehouse_id' => (int) $otherWarehouse->getKey(),
    ], $owner);

    $spent = app(CreateCableRollAction::class)($business, $meterProduct, [
        'original_length_m' => '10',
        'total_cost' => '50.0000',
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);
    $spent->update(['status' => CableRoll::STATUS_DEPLETED, 'remaining_length_m' => '0']);

    $base = "/businesses/{$business->getKey()}/sales/cable-rolls?product_id=".(int) $meterProduct->getKey();

    getJson($base.'&warehouse_id='.(int) $warehouse->getKey())
        ->assertOk()
        ->assertJsonPath('rolls.0.id', $roll->getKey())
        ->assertJsonPath('rolls.0.roll_code', $roll->roll_code)
        ->assertJsonCount(1, 'rolls');

    // Without a warehouse, both warehouses'
    // cuttable rolls come back.
    getJson($base)
        ->assertOk()
        ->assertJsonCount(2, 'rolls');

    getJson("/businesses/{$business->getKey()}/sales/cable-rolls")
        ->assertOk()
        ->assertJsonPath('rolls', []);
});

it('lets a cashier use the form and forbids a warehouse user', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece));

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/sales/invoices/create")->assertOk();
    get("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/edit")->assertOk();

    $warehouseUser = createUser();
    addMemberWithRole($warehouseUser, $business, RoleTemplates::TEMPLATE_WAREHOUSE);
    actingAs($warehouseUser);

    get("/businesses/{$business->getKey()}/sales/invoices/create")->assertForbidden();
    get("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/edit")->assertForbidden();
    postJson("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload($business, $warehouse, $customer, $product, $piece))
        ->assertForbidden();
});

it('posts a cash invoice from the form in one submit and records the receipt', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $cashbox = CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_CASHBOX)->firstOrFail();
    $cashMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();

    $response = post("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'payment_type' => 'cash',
        'submit_action' => 'post',
        'cash_account_id' => (int) $cashbox->getKey(),
        'payment_method_id' => (int) $cashMethod->getKey(),
    ]));
    $response->assertStatus(302);

    $invoice = SalesInvoice::query()->orderByDesc('id')->firstOrFail();
    $response->assertRedirect("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}");

    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->payment_type)->toBe('cash')
        ->and($invoice->total_amount)->toBe('22.8000')
        ->and($invoice->outstandingAmount())->toBe('0.0000');
});

it('rolls back the draft and its audit entry when a combined create and post is refused', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();
    $url = "/businesses/{$business->getKey()}/sales/invoices";

    foreach (range(1, 5) as $attempt) {
        postJson($url, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
            'warehouse_id' => null,
            'payment_type' => 'credit',
            'submit_action' => 'post',
        ]))->assertUnprocessable()->assertJsonValidationErrors('warehouse_id');
    }

    expect(SalesInvoice::query()->where('business_id', $business->getKey())->count())->toBe(0)
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'sales.invoice_created')->count())->toBe(0);
});

it('posts a partial invoice from the form and leaves the remainder outstanding', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $cashbox = CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_CASHBOX)->firstOrFail();
    $cashMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();

    post("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'payment_type' => 'partial',
        'paid_amount' => '10.0000',
        'submit_action' => 'post',
        'cash_account_id' => (int) $cashbox->getKey(),
        'payment_method_id' => (int) $cashMethod->getKey(),
    ]))->assertStatus(302);

    $invoice = SalesInvoice::query()->orderByDesc('id')->firstOrFail();

    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->payment_type)->toBe('partial')
        ->and($invoice->paid_amount)->toBe('10.0000')
        ->and($invoice->total_amount)->toBe('22.8000')
        ->and($invoice->outstandingAmount())->toBe('12.8000');
});

it('posts a credit invoice from the form with no payment', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    post("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'payment_type' => 'credit',
        'submit_action' => 'post',
    ]))->assertStatus(302);

    $invoice = SalesInvoice::query()->orderByDesc('id')->firstOrFail();

    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->payment_type)->toBe('credit')
        ->and($invoice->paid_amount)->toBe('0.0000')
        ->and($invoice->outstandingAmount())->toBe('22.8000');
});

it('refuses a partial payment that covers the full total (that is a cash sale)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    postJson("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'payment_type' => 'partial',
        'paid_amount' => '22.8000',
    ]))->assertStatus(422)->assertJsonValidationErrors('paid_amount');

    expect(SalesInvoice::query()->count())->toBe(0);
});

it('refuses a credit or partial invoice for the walk-in customer at creation', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();
    $walkIn = app(EnsureWalkInCustomerAction::class)($business);

    postJson("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload($business, $warehouse, $walkIn, $product, $piece, [
        'payment_type' => 'credit',
    ]))->assertStatus(422)->assertJsonValidationErrors('customer_id');

    postJson("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload($business, $warehouse, $walkIn, $product, $piece, [
        'payment_type' => 'partial',
        'paid_amount' => '10.0000',
    ]))->assertStatus(422)->assertJsonValidationErrors('customer_id');

    expect(SalesInvoice::query()->count())->toBe(0);
});

it('gives a new customer the business default credit limit unless one is given', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    // The setting default is 50000.
    postJson("/businesses/{$business->getKey()}/parties/customers", ['name' => 'عميل جديد'])
        ->assertCreated()
        ->assertJsonPath('credit_limit', '50000.0000');

    // An explicit limit wins — including an explicit zero.
    postJson("/businesses/{$business->getKey()}/parties/customers", ['name' => 'عميل صفر', 'credit_limit' => '0'])
        ->assertCreated()
        ->assertJsonPath('credit_limit', '0.0000');

    // Changing the setting changes the default for the next customer.
    $business->settings->update(['default_customer_credit_limit' => '75000.0000']);

    postJson("/businesses/{$business->getKey()}/parties/customers", ['name' => 'عميل ثالث'])
        ->assertCreated()
        ->assertJsonPath('credit_limit', '75000.0000');

    // The customer form carries the default for pre-filling.
    get("/businesses/{$business->getKey()}/parties/customers/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('default_credit_limit', '75000.0000'));
});

it('stores an edited unit price for the owner and the manager, and refuses it for the cashier', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $overrideLine = [[
        'product_id' => (int) $product->getKey(),
        'unit_id' => (int) $piece->getKey(),
        'unit_quantity' => '2',
        'unit_price_override' => '12.0000',
    ]];

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => $overrideLine,
    ]));

    $line = SalesInvoice::query()->findOrFail($draftId)->lines()->firstOrFail();
    expect($line->unit_price)->toBe('12.0000')
        ->and($line->unit_price_override)->toBe('12.0000');

    // 2 × 12.00 = 24.00 net, 14% VAT 3.36, total 27.36.
    expect(SalesInvoice::query()->findOrFail($draftId)->total_amount)->toBe('27.3600');

    // A manager has sales.edit_price too.
    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);
    actingAs($manager);

    invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => $overrideLine,
    ]));

    // A cashier does not — neither in the
    // store nor in the preview.
    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    postJson("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => $overrideLine,
    ]))->assertStatus(422)->assertJsonValidationErrors('lines');

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => $overrideLine,
    ]))->assertStatus(422)->assertJsonValidationErrors('lines');
});

it('still requires a manager approval when an edited price is below cost', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();
    $business->settings->update(['below_cost_policy' => 'approval']);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    // The average cost is 6.00; an override of 5.00 is below cost.
    $payload = invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
            'unit_price_override' => '5.0000',
        ]],
    ]);

    postJson("/businesses/{$business->getKey()}/sales/invoices", $payload)
        ->assertStatus(422)->assertJsonValidationErrors('approval');

    $draftId = invCreateDraft($business, array_merge($payload, ['approval' => [
        'approver_email' => $manager->email,
        'approver_password' => 'password',
        'reason' => 'بيع تصفية',
    ]]));

    expect(SalesInvoice::query()->findOrFail($draftId)->lines()->firstOrFail()->unit_price)->toBe('5.0000');
});

it('stores a fixed line discount and derives its percent', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
            'discount_type' => 'amount',
            'discount_amount' => '5.0000',
        ]],
    ]));

    $line = SalesInvoice::query()->findOrFail($draftId)->lines()->firstOrFail();

    // 2 × 10.00 = 20.00 gross, 5.00 off = 15.00 net, 14% VAT 2.10.
    expect($line->discount_type)->toBe('amount')
        ->and($line->discount_amount)->toBe('5.0000')
        ->and($line->discount_percent)->toBe('25.0000')
        ->and($line->line_total)->toBe('17.1000')
        ->and(SalesInvoice::query()->findOrFail($draftId)->total_amount)->toBe('17.1000');
});

it('stores an invoice percent discount from the type/value pair', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'invoice_discount_type' => 'percent',
        'invoice_discount_value' => '10',
    ]));

    $invoice = SalesInvoice::query()->findOrFail($draftId);

    // 2 × 10.00 = 20.00 gross, 10% off = 2.00, net 18.00, 14% VAT 2.52.
    expect($invoice->invoice_discount_type)->toBe('percent')
        ->and($invoice->invoice_discount_value)->toBe('10.0000')
        ->and($invoice->discount_amount)->toBe('2.0000')
        ->and($invoice->total_amount)->toBe('20.5200');
});

it('exposes the invoice form props: price permission, customer phones, cash accounts and payment methods', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    get("/businesses/{$business->getKey()}/sales/invoices/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesInvoiceForm')
            ->where('canEditPrice', true)
            ->has('customers.0.phone')
            ->has('cashAccounts')
            ->has('paymentMethods'));

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/sales/invoices/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canEditPrice', false));
});

it('looks a product up by barcode with its base price and on-hand', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    getJson("/businesses/{$business->getKey()}/sales/invoices/product-lookup?q={$product->barcode}&warehouse_id={$warehouse->getKey()}")
        ->assertOk()
        ->assertJsonPath('products.0.id', $product->getKey())
        ->assertJsonPath('products.0.unit_price', '10.0000')
        ->assertJsonPath('products.0.available_qty', '100.000')
        ->assertJsonPath('products.0.unit_id', $piece->getKey())
        ->assertJsonPath('products.0.unit_name', 'قطعة');

    getJson("/businesses/{$business->getKey()}/sales/invoices/product-lookup?q=UNKNOWN-999")
        ->assertOk()
        ->assertJsonPath('products', []);
});

/**
 * The exact payload shape the rebuilt form
 * sends (Phase B1 regression): the invoice
 * discount as type + value ONLY (no legacy
 * amount/percent keys — the requests prohibit
 * them together, which used to 422 every
 * submit), and the line discount as
 * discount_type + discount_amount (the old
 * discount_value key was silently dropped).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function invFormShapedPayload(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
{
    return array_merge([
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'branch_id' => null,
        'salesperson_id' => null,
        'payment_type' => 'cash',
        'paid_amount' => null,
        'cash_account_id' => (int) invCashbox($business)->getKey(),
        'payment_method_id' => (int) invMethod($business, 'cash')->getKey(),
        'invoice_discount_type' => 'percent',
        'invoice_discount_value' => '10',
        'is_tax_inclusive' => false,
        'currency' => 'EGP',
        'exchange_rate' => null,
        'notes' => '',
        'submit_action' => 'draft',
        'approval' => null,
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $unit->getKey(),
            'unit_quantity' => '2',
            'discount_type' => 'amount',
            'discount_amount' => '5',
            'unit_price_override' => null,
            'is_tax_inclusive' => null,
            'cable_roll_id' => null,
            'use_last_price' => false,
        ]],
    ], $overrides);
}

it('previews and stores the exact form-shaped payload (invoice discount type+value, line discount amount)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $payload = invFormShapedPayload($business, $warehouse, $customer, $product, $piece);

    // 2 x 10.00 = 20.00 gross, 5.00 line discount = 15.00,
    // 10% invoice discount = 1.50, net 13.50, 14% VAT 1.89.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", $payload)
        ->assertOk()
        ->assertJsonPath('gross_total', '20.0000')
        ->assertJsonPath('line_discount_total', '5.0000')
        ->assertJsonPath('invoice_discount_total', '1.5000')
        ->assertJsonPath('net_total', '13.5000')
        ->assertJsonPath('tax_total', '1.8900')
        ->assertJsonPath('total', '15.3900');

    $draftId = invCreateDraft($business, $payload);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    $line = $invoice->lines()->firstOrFail();

    expect($invoice->status)->toBe(SalesInvoice::STATUS_DRAFT)
        ->and($invoice->invoice_discount_type)->toBe('percent')
        ->and($invoice->invoice_discount_value)->toBe('10.0000')
        ->and($invoice->discount_amount)->toBe('1.5000')
        ->and($invoice->total_amount)->toBe('15.3900')
        ->and($line->discount_type)->toBe('amount')
        ->and($line->discount_amount)->toBe('5.0000')
        ->and($line->discount_percent)->toBe('25.0000');
});

it('posts an edited draft in the same submit (edit-mode save and post)', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invFormShapedPayload($business, $warehouse, $customer, $product, $piece));

    putJson(
        "/businesses/{$business->getKey()}/sales/invoices/{$draftId}",
        invFormShapedPayload($business, $warehouse, $customer, $product, $piece, [
            'submit_action' => 'post',
        ]),
    )->assertOk()->assertJsonPath('invoice.status', SalesInvoice::STATUS_POSTED);

    $invoice = SalesInvoice::query()->findOrFail($draftId);

    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->total_amount)->toBe('15.3900')
        ->and($invoice->outstandingAmount())->toBe('0.0000');
});

it('posts an edited credit draft in the same submit with no payment', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invFormShapedPayload($business, $warehouse, $customer, $product, $piece, [
        'payment_type' => 'credit',
        'paid_amount' => '0',
    ]));

    putJson(
        "/businesses/{$business->getKey()}/sales/invoices/{$draftId}",
        invFormShapedPayload($business, $warehouse, $customer, $product, $piece, [
            'payment_type' => 'credit',
            'paid_amount' => '0',
            'submit_action' => 'post',
        ]),
    )->assertOk()->assertJsonPath('invoice.status', SalesInvoice::STATUS_POSTED);

    expect(SalesInvoice::query()->findOrFail($draftId)->outstandingAmount())->toBe('15.3900');
});

it('sends the business default customer credit limit to the invoice form', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();
    $business->settings->update(['default_customer_credit_limit' => '75000.0000']);

    get("/businesses/{$business->getKey()}/sales/invoices/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesInvoiceForm')
            ->where('default_customer_credit_limit', '75000.0000'));

    $draftId = invCreateDraft($business, invFormShapedPayload($business, $warehouse, $customer, $product, $piece));

    get("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesInvoiceForm')
            ->where('default_customer_credit_limit', '75000.0000'));
});

it('reports sales validation errors in Arabic with Arabic attribute names', function () {
    withSession(['locale' => 'ar']);
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    // The legacy amount key alongside type+value is prohibited —
    // the message must be Arabic, not the English framework text.
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", invFormShapedPayload(
        $business, $warehouse, $customer, $product, $piece,
        ['invoice_discount_amount' => '1.5000'],
    ));
    $response->assertStatus(422);

    /** @var array<string, list<string>> $errors */
    $errors = $response->json('errors') ?? [];
    $messages = collect($errors)->flatten()->implode(' ');
    expect($messages)->toContain('خصم الفاتورة')
        ->and($messages)->not->toContain('prohibits');

    // A discount type without its value: required_with in Arabic.
    $payload = invFormShapedPayload($business, $warehouse, $customer, $product, $piece);
    unset($payload['invoice_discount_value']);

    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", $payload);
    $response->assertStatus(422)->assertJsonValidationErrors('invoice_discount_value');

    /** @var array<string, list<string>> $errors */
    $errors = $response->json('errors') ?? [];
    $messages = collect($errors)->flatten()->implode(' ');
    expect($messages)->toContain('قيمة خصم الفاتورة')
        ->and($messages)->not->toContain('required when');
});

it('adds a line addition percent on top of the net before tax', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
            'discount_type' => 'percent',
            'discount_percent' => '10',
            'adjustment_direction' => 'addition',
        ]],
    ]));

    $invoice = SalesInvoice::query()->with('lines')->findOrFail($draftId);
    // Gross 20 + 10% addition = 22 net, 14% tax = 3.08.
    expect((string) $invoice->subtotal_amount)->toBe('22.0000')
        ->and((string) $invoice->tax_amount)->toBe('3.0800')
        ->and((string) $invoice->total_amount)->toBe('25.0800')
        ->and((string) $invoice->lines[0]->discount_amount)->toBe('-2.0000')
        ->and($invoice->lines[0]->adjustment_direction)->toBe('addition');
});

it('adds an invoice addition amount and allocates it signed', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'invoice_discount_type' => 'amount',
        'invoice_discount_value' => '5',
        'invoice_adjustment_direction' => 'addition',
    ]));

    $invoice = SalesInvoice::query()->with('lines')->findOrFail($draftId);
    // Gross 20 + 5 addition = 25 net, 14% tax = 3.50.
    expect((string) $invoice->discount_amount)->toBe('-5.0000')
        ->and($invoice->invoice_adjustment_direction)->toBe('addition')
        ->and((string) $invoice->subtotal_amount)->toBe('25.0000')
        ->and((string) $invoice->total_amount)->toBe('28.5000')
        ->and((string) $invoice->lines[0]->allocated_discount_amount)->toBe('-5.0000');
});

it('keeps additions through an edit round trip', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $payload = invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'invoice_discount_type' => 'percent',
        'invoice_discount_value' => '10',
        'invoice_adjustment_direction' => 'addition',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
            'discount_type' => 'amount',
            'discount_amount' => '3',
            'adjustment_direction' => 'addition',
        ]],
    ]);
    $draftId = invCreateDraft($business, $payload);
    $before = SalesInvoice::query()->findOrFail($draftId);

    putJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}", $payload)->assertOk();

    $after = SalesInvoice::query()->with('lines')->findOrFail($draftId);
    expect((string) $after->total_amount)->toBe((string) $before->total_amount)
        ->and($after->invoice_adjustment_direction)->toBe('addition')
        ->and($after->lines[0]->adjustment_direction)->toBe('addition')
        ->and((string) $after->lines[0]->discount_amount)->toBe('-3.0000');
});

it('refuses a discount percent over 100 but allows an addition percent over 100', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $line = [
        'product_id' => (int) $product->getKey(),
        'unit_id' => (int) $piece->getKey(),
        'unit_quantity' => '2',
        'discount_type' => 'percent',
        'discount_percent' => '150',
    ];

    postJson("/businesses/{$business->getKey()}/sales/invoices", invDraftPayload(
        $business, $warehouse, $customer, $product, $piece, ['lines' => [$line]],
    ))->assertStatus(422);

    $draftId = invCreateDraft($business, invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'lines' => [$line + ['adjustment_direction' => 'addition']],
    ]));

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    // Gross 20 + 150% = 50 net before tax.
    expect((string) $invoice->subtotal_amount)->toBe('50.0000');
});

it('previews additions consistently with the saved invoice', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();

    $response = postJson("/businesses/{$business->getKey()}/sales/pricing/preview", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'invoice_discount_type' => 'amount',
        'invoice_discount_value' => '5',
        'invoice_adjustment_direction' => 'addition',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2',
            'discount_type' => 'percent',
            'discount_percent' => '10',
            'adjustment_direction' => 'addition',
        ]],
    ]);

    $response->assertOk();
    // Gross 20 + 2 line addition + 5 invoice addition = 27 net.
    expect($response->json('net_total'))->toBe('27.0000')
        ->and($response->json('line_discount_total'))->toBe('-2.0000')
        ->and($response->json('invoice_discount_total'))->toBe('-5.0000')
        ->and($response->json('lines.0.adjustment_direction'))->toBe('addition');
});

it('posts a sales invoice paid by split payments and round-trips draft splits', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();
    $cashMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $instapayMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'instapay')->firstOrFail();
    $cashbox = CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_CASHBOX)->firstOrFail();
    $instapay = CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_INSTAPAY)->firstOrFail();

    $payload = [
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'payment_type' => 'partial',
        'paid_amount' => '2000',
        'is_tax_inclusive' => true,
        'splits' => [
            ['payment_method_id' => $cashMethod->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '1000'],
            ['payment_method_id' => $instapayMethod->getKey(), 'cash_account_id' => $instapay->getKey(), 'amount' => '1000', 'external_reference' => 'IP-123'],
        ],
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '2',
            'unit_price_override' => '1000',
            'is_tax_inclusive' => true,
        ]],
    ];

    // Draft first: splits round-trip on the stored draft.
    postJson("/businesses/{$business->getKey()}/sales/invoices", $payload)->assertCreated();
    $draft = SalesInvoice::query()->latest('id')->firstOrFail();
    expect($draft->payment_type)->toBe('cash')
        ->and($draft->payment_splits)->toHaveCount(2)
        ->and($draft->payment_splits[1]['external_reference'])->toBe('IP-123');

    // Edit keeps splits, then post records ONE payment with 2 splits.
    putJson("/businesses/{$business->getKey()}/sales/invoices/{$draft->getKey()}", $payload)->assertOk();
    post("/businesses/{$business->getKey()}/sales/invoices/{$draft->getKey()}/post", [
        'idempotency_key' => 'split-post-1',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($payment->splits)->toHaveCount(2)
        ->and($payment->total_amount)->toBe('2000.0000')
        ->and($draft->fresh()->outstandingAmount())->toBe('0.0000');
});

it('lets a walk-in customer pay by partial legs covering the total, never on credit', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse] = invBusiness();
    $walkIn = app(EnsureWalkInCustomerAction::class)($business);
    $cashMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $instapayMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'instapay')->firstOrFail();
    $cashbox = CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_CASHBOX)->firstOrFail();
    $instapay = CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_INSTAPAY)->firstOrFail();

    $base = [
        'customer_id' => $walkIn->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'payment_type' => 'partial',
        'is_tax_inclusive' => true,
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '2',
            'unit_price_override' => '1000',
            'is_tax_inclusive' => true,
        ]],
    ];

    // Partial tab, several legs, remainder zero: accepted.
    postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge($base, [
        'paid_amount' => '2000',
        'splits' => [
            ['payment_method_id' => $cashMethod->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '1000'],
            ['payment_method_id' => $instapayMethod->getKey(), 'cash_account_id' => $instapay->getKey(), 'amount' => '1000', 'external_reference' => 'IP-9'],
        ],
    ]))->assertCreated();
    expect(SalesInvoice::query()->latest('id')->firstOrFail()->payment_type)->toBe('cash');

    // Legs leaving a remainder are credit: refused.
    postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge($base, [
        'paid_amount' => '1000',
        'splits' => [
            ['payment_method_id' => $cashMethod->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '1000'],
        ],
    ]))->assertStatus(422)->assertJsonValidationErrors('customer_id');

    // Plain credit stays refused for the walk-in customer.
    postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge($base, [
        'payment_type' => 'credit',
    ]))->assertStatus(422)->assertJsonValidationErrors('customer_id');
});

it('refuses split payments whose sum mismatches or account is foreign or reference missing', function () {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();
    $instapayMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'instapay')->firstOrFail();
    $instapay = CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_INSTAPAY)->firstOrFail();
    $foreign = CashAccount::factory()->create(['type' => CashAccount::TYPE_INSTAPAY]);

    $base = [
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'is_tax_inclusive' => true,
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '1',
            'unit_price_override' => '200',
            'is_tax_inclusive' => true,
        ]],
    ];

    postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge($base, [
        'paid_amount' => '200',
        'splits' => [['payment_method_id' => $instapayMethod->getKey(), 'cash_account_id' => $instapay->getKey(), 'amount' => '100', 'external_reference' => 'IP-1']],
    ]))->assertStatus(422)->assertJsonValidationErrors('splits');

    postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge($base, [
        'splits' => [['payment_method_id' => $instapayMethod->getKey(), 'cash_account_id' => $foreign->getKey(), 'amount' => '100', 'external_reference' => 'IP-1']],
    ]))->assertStatus(422)->assertJsonValidationErrors('splits');

    // InstaPay requires a reference: posting without one
    // errors on the reference field itself.
    postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge($base, [
        'submit_action' => 'post',
        'splits' => [['payment_method_id' => $instapayMethod->getKey(), 'cash_account_id' => $instapay->getKey(), 'amount' => '200']],
    ]))->assertStatus(422)->assertJsonValidationErrors('splits.0.external_reference');
});

it('explains that a fully discounted cash sale cannot post and leaves no failed draft', function (int $n) {
    [$business, $owner, $product, $piece, $carton, $warehouse, $customer] = invBusiness();
    $url = "/businesses/{$business->getKey()}/sales/invoices";
    $payload = invDraftPayload($business, $warehouse, $customer, $product, $piece, [
        'invoice_discount_type' => 'percent',
        'invoice_discount_value' => '100',
        'payment_type' => 'cash',
        'submit_action' => 'post',
        'cash_account_id' => invCashbox($business)->id,
        'payment_method_id' => PaymentMethod::query()->where('business_id', $business->id)->where('code', 'cash')->firstOrFail()->id,
        'notes' => 'QA attempt '.$n,
    ]);

    postJson($url, $payload)->assertUnprocessable()
        ->assertJsonValidationErrors('splits')
        ->assertJsonPath('errors.splits.0', trans('sales.checkout_zero_total'));
    expect(SalesInvoice::query()->where('business_id', $business->id)->count())->toBe(0)
        ->and(Payment::query()->where('business_id', $business->id)->count())->toBe(0)
        ->and(invOnHand($business, $warehouse, $product))->toBe('100.000');
})->with([1, 2, 3, 4, 5]);

/**
 * The list filter searches customers on the server: shipping the whole
 * book to fill one dropdown was 2.7 MB of a 3.8 MB page on a shop with
 * 30,000 customers, 149 MB of memory and ~4.8 s to build.
 */
it('searches customers for the list filter on the server', function () {
    [$business] = invBusiness();

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'مؤسسة النور للتجارة',
        'code' => 'CUS-NOOR',
        'phone' => '+201112223334',
    ]);

    Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل تاني',
        'code' => 'CUS-OTHER',
    ]);

    // By name, by code and by phone: the three fields the dropdown
    // matched in the browser.
    foreach (['النور', 'CUS-NOOR', '0111222'] as $term) {
        $found = getJson("/businesses/{$business->getKey()}/sales/invoices/customer-lookup?q=".urlencode($term))
            ->assertOk()
            ->json('customers');

        expect(collect((array) $found)->pluck('id')->all())->toContain($customer->getKey());
    }

    // Another shop's customer is invisible, and an empty term asks for
    // nothing.
    $other = Customer::factory()->create(['name' => 'مؤسسة النور للتجارة']);
    expect(getJson("/businesses/{$business->getKey()}/sales/invoices/customer-lookup?q=".urlencode('النور'))->json('customers'))
        ->not->toContain(['id' => $other->getKey()]);
    expect(getJson("/businesses/{$business->getKey()}/sales/invoices/customer-lookup?q=")->json('customers'))->toBe([]);
});

it('sends only the selected customer with the invoice list', function () {
    [$business, , , , , , $customer] = invBusiness();

    $page = get("/businesses/{$business->getKey()}/sales/invoices")
        ->assertOk()
        ->viewData('page');

    expect($page['props']['customers'])->toBe([]);

    $filtered = get("/businesses/{$business->getKey()}/sales/invoices?customer_id={$customer->getKey()}")
        ->assertOk()
        ->viewData('page');

    expect($filtered['props']['customers'])->toHaveCount(1)
        ->and($filtered['props']['customers'][0]['id'])->toBe($customer->getKey());
});

/**
 * The same server-side picker on the other sales lists: they used to
 * carry the whole customer book too (and at 30,000 customers the
 * request did not finish at all).
 */
it('searches customers for the order, quotation and return lists', function (string $segment) {
    [$business] = invBusiness();

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'مؤسسة الفجر',
        'code' => 'CUS-FAGR',
        'phone' => '+201234567890',
    ]);

    $found = getJson("/businesses/{$business->getKey()}/sales/{$segment}/customer-lookup?q=".urlencode('الفجر'))
        ->assertOk()
        ->json('customers');

    expect(collect((array) $found)->pluck('id')->all())->toContain($customer->getKey());

    // The list ships the selected customer only.
    $page = get("/businesses/{$business->getKey()}/sales/{$segment}")
        ->assertOk()
        ->viewData('page');

    expect($page['props']['customers'])->toBe([]);
})->with(['orders', 'quotations', 'returns']);
