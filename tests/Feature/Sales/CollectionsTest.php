<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerGroup;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\CollectionNote;
use App\Modules\Sales\Models\CollectionPromise;
use App\Modules\Sales\Models\CollectionReminder;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CollectionAgingService;
use App\Modules\Sales\Services\CreditControlService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

/**
 * E9.9/E9.10 — collections. A business with one customer
 * (payment terms 30 days, credit limit 10000.00, phone
 * 01001234567), a POSTED credit invoice (10 pieces at 10.00 =
 * 100.00, tax exempt), a cashbox and an Instapay account, a
 * cashier, an accountant and a manager. The chart and the 2026
 * fiscal periods are seeded so invoices can post.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: Warehouse, 6: Customer, 7: Product, 8: Unit}
 */
function colBusiness(): array
{
    [$product, $piece] = conversionProduct();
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
    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_INSTAPAY]);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل التحصيل',
        'phone' => '01001234567',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 30,
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece];
}

/** A posted credit invoice for 10 pieces (100.00, tax exempt). */
function colPostedInvoice(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece): SalesInvoice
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
    $invoiceId = (int) $response->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A draft invoice (never posted) for 10 pieces — a credit sale: it is
 * posted with no payment, so the credit control must see the full
 * total (a cash draft would read as paid in full at posting). */
function colDraftInvoice(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'payment_type' => 'credit',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ]);
    $response->assertCreated();

    return (int) $response->json('invoice.id');
}

/** A receipt of $amount against the invoice, from the instapay account. */
function colReceive(Business $business, User $owner, Customer $customer, SalesInvoice $invoice, string $amount, string $key): void
{
    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => $amount,
    ], [[
        'payment_method_id' => (int) PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'instapay')->value('id'),
        'cash_account_id' => (int) CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_INSTAPAY)->value('id'),
        'amount' => $amount,
        'external_reference' => 'INSTAPAY-REF-1',
    ]], [[
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => $amount,
    ]], $key, $owner);
}

/**
 * Creates a promise as $user and returns its id.
 *
 * @param  array<string, mixed>  $overrides
 * @return TestResponse<JsonResponse>
 */
function colCreatePromise(Business $business, User $user, Customer $customer, array $overrides = []): TestResponse
{
    actingAs($user);

    return postJson("/businesses/{$business->getKey()}/collections/promises", array_merge([
        'customer_id' => (int) $customer->getKey(),
        'amount' => '100.0000',
        'promised_date' => now()->addDays(7)->toDateString(),
    ], $overrides));
}

/** @return array{approver_email: string, approver_password: string, reason: string} */
function colApproval(User $approver, string $reason = 'عميل موثوق'): array
{
    return [
        'approver_email' => $approver->email,
        'approver_password' => 'password',
        'reason' => $reason,
    ];
}

/**
 * @param  array{approver_email?: string, approver_password?: string, reason?: string}|null  $approval
 * @return TestResponse<JsonResponse>
 */
function colPost(Business $business, int $invoiceId, ?array $approval = null): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/post", array_filter([
        'idempotency_key' => (string) Str::uuid(),
        'approval' => $approval,
    ], fn ($value) => $value !== null));
}

it('lists the overdue customer with the right outstanding, age and bucket, and hides settled and draft invoices (E9.9)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);

    // Settled first: posted 40 days ago too, then paid in full —
    // it must be settled BEFORE the overdue invoice is backdated,
    // or the F8.6 overdue rule would refuse its checkout.
    $settled = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $settled->update(['posted_at' => now()->subDays(40)]);
    colReceive($business, $owner, $customer, $settled, '100.0000', 'col-settled-'.$settled->getKey());

    // Overdue: posted 40 days ago, terms 30 → due 10 days ago.
    $overdue = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $overdue->update(['posted_at' => now()->subDays(40)]);

    // A draft is never overdue.
    colDraftInvoice($business, $warehouse, $customer, $product, $piece);

    $response = get("/businesses/{$business->getKey()}/collections");
    $response->assertOk();

    $response->assertInertia(function ($page) {
        $page->where('rows.data.0.customer_name', 'عميل التحصيل')
            ->where('rows.data.0.outstanding', '100.0000')
            ->where('rows.data.0.max_age_days', 10)
            ->where('rows.data.0.bucket', CollectionAgingService::BUCKET_1_30)
            ->where('rows.data.0.invoice_count', 1)
            ->where('buckets.1_30.total', '100.0000')
            ->where('buckets.1_30.customers', 1)
            ->where('buckets.90_plus.total', '0.0000');
    });
});

it('narrows the worklist with the branch, salesperson and group filters (E9.9)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);

    $invoice = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $branchId = (int) $warehouse->branch_id;
    $invoice->update([
        'posted_at' => now()->subDays(40),
        'branch_id' => $branchId,
        'salesperson_id' => $owner->getKey(),
    ]);

    $group = CustomerGroup::factory()->create(['business_id' => $business->getKey()]);
    $customer->update(['group_id' => $group->getKey()]);

    get("/businesses/{$business->getKey()}/collections?branch_id={$branchId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('rows.data.0.customer_name', 'عميل التحصيل'));

    get("/businesses/{$business->getKey()}/collections?salesperson_id={$owner->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('rows.data.0.customer_name', 'عميل التحصيل'));

    get("/businesses/{$business->getKey()}/collections?group_id={$group->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('rows.data.0.customer_name', 'عميل التحصيل'));

    // A branch that owns no overdue invoice shows an empty list.
    $otherBranch = createBranch(['business_id' => $business->getKey()]);
    get("/businesses/{$business->getKey()}/collections?branch_id={$otherBranch->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('rows.data', []));

    // A salesperson who sold nothing shows an empty list.
    get("/businesses/{$business->getKey()}/collections?salesperson_id={$manager->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('rows.data', []));

    // A group the customer does not belong to shows an empty list.
    $otherGroup = CustomerGroup::factory()->create(['business_id' => $business->getKey()]);
    get("/businesses/{$business->getKey()}/collections?group_id={$otherGroup->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('rows.data', []));
});

it('narrows the worklist to customers overdue 7+ days, keeping each row’s full outstanding (F9.6 patch)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);

    // Terms 30, posted 35 days ago → due 5 days ago (age 5).
    $young = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $young->update(['posted_at' => now()->subDays(35)]);

    // Terms 0, posted 10 days ago → age 10.
    $old = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل قديم',
        'phone' => '01009876543',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);
    $oldInvoice = colPostedInvoice($business, $warehouse, $old, $product, $piece);
    $oldInvoice->update(['posted_at' => now()->subDays(10)]);

    // Unfiltered: both rows, oldest first on the outstanding tie,
    // each carrying the exact age per row and per invoice.
    get("/businesses/{$business->getKey()}/collections")
        ->assertOk()
        ->assertInertia(function ($page) {
            $page->where('rows.data.0.customer_name', 'عميل قديم')
                ->where('rows.data.0.max_age_days', 10)
                ->where('rows.data.0.invoices.0.age_days', 10)
                ->where('rows.data.1.customer_name', 'عميل التحصيل')
                ->where('rows.data.1.max_age_days', 5);
        });

    // 7+ days: only the 10-day customer remains, with its full
    // outstanding and invoice — the filter never trims a row.
    get("/businesses/{$business->getKey()}/collections?min_age_days=7")
        ->assertOk()
        ->assertInertia(function ($page) {
            $page->where('rows.data', fn ($rows) => $rows->count() === 1)
                ->where('rows.data.0.customer_name', 'عميل قديم')
                ->where('rows.data.0.max_age_days', 10)
                ->where('rows.data.0.outstanding', '100.0000')
                ->where('rows.data.0.invoices.0.age_days', 10);
        });
});

it('records a promise with the outstanding snapshot, and refuses more than the outstanding or a past date (E9.9)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);
    $invoice = colPostedInvoice($business, $warehouse, $customer, $product, $piece);

    colCreatePromise($business, $owner, $customer)->assertCreated();

    $promise = CollectionPromise::query()->latest('id')->firstOrFail();
    expect($promise->amount)->toBe('100.0000')
        ->and($promise->outstanding_at_promise)->toBe('100.0000')
        ->and($promise->status)->toBe(CollectionPromise::STATUS_PROMISED);

    // More than the outstanding is refused.
    colCreatePromise($business, $owner, $customer, ['amount' => '100.0001'])
        ->assertStatus(422)->assertJsonValidationErrors('amount');

    // A past date is refused — a promise about the past is already broken.
    colCreatePromise($business, $owner, $customer, ['promised_date' => now()->subDay()->toDateString()])
        ->assertStatus(422)->assertJsonValidationErrors('promised_date');

    // A promise linked to another customer's invoice is refused.
    $other = Customer::factory()->create(['business_id' => $business->getKey()]);
    colCreatePromise($business, $owner, $other, ['sales_invoice_id' => (int) $invoice->getKey()])
        ->assertStatus(422)->assertJsonValidationErrors('sales_invoice_id');
});

it('marks a promise kept when the customer pays at least the promised amount (E9.9)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);
    $invoice = colPostedInvoice($business, $warehouse, $customer, $product, $piece);

    colCreatePromise($business, $owner, $customer)->assertCreated();
    $promiseId = (int) CollectionPromise::query()->latest('id')->firstOrFail()->getKey();

    colReceive($business, $owner, $customer, $invoice, '100.0000', 'col-kept-'.$invoice->getKey());

    // Loading the worklist evaluates the promises.
    get("/businesses/{$business->getKey()}/collections")->assertOk();

    expect(CollectionPromise::query()->findOrFail($promiseId)->status)->toBe(CollectionPromise::STATUS_KEPT);
});

it('does not keep a promise after a partial payment (E9.9)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);
    $invoice = colPostedInvoice($business, $warehouse, $customer, $product, $piece);

    colCreatePromise($business, $owner, $customer)->assertCreated();
    $promiseId = (int) CollectionPromise::query()->latest('id')->firstOrFail()->getKey();

    colReceive($business, $owner, $customer, $invoice, '50.0000', 'col-partial-'.$invoice->getKey());

    get("/businesses/{$business->getKey()}/collections")->assertOk();

    expect(CollectionPromise::query()->findOrFail($promiseId)->status)->toBe(CollectionPromise::STATUS_PROMISED);
});

it('marks a promise broken after its date passes, and a late payment never un-breaks it (E9.9)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);
    $invoice = colPostedInvoice($business, $warehouse, $customer, $product, $piece);

    colCreatePromise($business, $owner, $customer, ['promised_date' => now()->toDateString()])->assertCreated();
    $promiseId = (int) CollectionPromise::query()->latest('id')->firstOrFail()->getKey();

    // The date passes with no payment: move the promise's date back
    // (the creation rule already proved a past date is refused).
    CollectionPromise::query()->where('id', $promiseId)->update(['promised_date' => now()->subDay()->toDateString()]);

    get("/businesses/{$business->getKey()}/collections")->assertOk();

    expect(CollectionPromise::query()->findOrFail($promiseId)->status)->toBe(CollectionPromise::STATUS_BROKEN);

    // A late payment does not rewrite history.
    colReceive($business, $owner, $customer, $invoice, '100.0000', 'col-late-'.$invoice->getKey());

    get("/businesses/{$business->getKey()}/collections")->assertOk();

    expect(CollectionPromise::query()->findOrFail($promiseId)->status)->toBe(CollectionPromise::STATUS_BROKEN);
});

it('records a call-log note with its outcome, and a note never moves money (E9.9)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);
    $invoice = colPostedInvoice($business, $warehouse, $customer, $product, $piece);

    postJson("/businesses/{$business->getKey()}/collections/notes", [
        'customer_id' => (int) $customer->getKey(),
        'sales_invoice_id' => (int) $invoice->getKey(),
        'type' => 'call',
        'note' => 'اتصلنا به ووعد بالدفع الأسبوع المقبل',
        'outcome' => 'promised',
    ])->assertCreated();

    $note = CollectionNote::query()->latest('id')->firstOrFail();
    expect($note->type)->toBe('call')
        ->and($note->outcome)->toBe('promised')
        ->and($note->note)->toBe('اتصلنا به ووعد بالدفع الأسبوع المقبل');

    // The note created no promise and moved no money.
    expect(CollectionPromise::query()->count())->toBe(0)
        ->and($invoice->fresh()->outstandingAmount())->toBe('100.0000');
});

it('renders a WhatsApp reminder with the merge fields, records it pending, and only the click moves it to clicked — never delivered (E9.9)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);
    $invoice = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $invoice->update(['posted_at' => now()->subDays(40)]);

    $response = postJson("/businesses/{$business->getKey()}/collections/reminders", [
        'customer_id' => (int) $customer->getKey(),
        'sales_invoice_id' => (int) $invoice->getKey(),
        'channel' => 'whatsapp',
        'template_key' => 'overdue',
    ]);
    $response->assertCreated();

    $reminder = CollectionReminder::query()->latest('id')->firstOrFail();
    expect($reminder->status)->toBe(CollectionReminder::STATUS_PENDING)
        ->and($reminder->rendered_text)->toContain('عميل التحصيل')
        ->and($reminder->rendered_text)->toContain('100.0000')
        ->and($reminder->rendered_text)->toContain($invoice->document_number)
        ->and($reminder->rendered_text)->toContain('10')
        ->and(preg_match('/\b\d{2}\/\d{2}\/\d{4}\b/', $reminder->rendered_text))->toBe(1)
        ->and(preg_match('/\b\d{4}-\d{2}-\d{2}\b/', $reminder->rendered_text))->toBe(0);

    $url = (string) $response->json('whatsapp_url');
    expect($url)->toStartWith('https://wa.me/01001234567?text=');

    // The click is the only move to clicked.
    postJson("/businesses/{$business->getKey()}/collections/reminders/{$reminder->getKey()}/clicked", [])
        ->assertOk();
    expect(CollectionReminder::query()->findOrFail($reminder->getKey())->status)->toBe(CollectionReminder::STATUS_CLICKED);

    // A second click is a no-op, and delivered never appears.
    postJson("/businesses/{$business->getKey()}/collections/reminders/{$reminder->getKey()}/clicked", [])
        ->assertOk();
    expect(CollectionReminder::query()->findOrFail($reminder->getKey())->status)->toBe(CollectionReminder::STATUS_CLICKED);
});

it('records an SMS reminder as not sent — there is no provider, so nothing claims it was sent (E9.9)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);
    colPostedInvoice($business, $warehouse, $customer, $product, $piece);

    postJson("/businesses/{$business->getKey()}/collections/reminders", [
        'customer_id' => (int) $customer->getKey(),
        'channel' => 'sms',
        'template_key' => 'first',
    ])->assertCreated();

    $reminder = CollectionReminder::query()->latest('id')->firstOrFail();
    expect($reminder->status)->toBe(CollectionReminder::STATUS_NOT_SENT)
        ->and($reminder->failure_reason)->toBe(CollectionReminder::FAILURE_NO_PROVIDER);
});

it('blocks a new credit sale when the oldest overdue age exceeds the configured days, and the manager override is permissioned and audited (E9.10)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);

    // Overdue 31 days: posted 61 days ago, terms 30. The amount
    // rule is silenced (threshold 1000) so only the days rule fires.
    $overdue = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $overdue->update(['posted_at' => now()->subDays(61)]);
    $business->settings->update([
        'credit_policy' => 'approval',
        'overdue_block_threshold' => '1000.0000',
        'collection_block_overdue_days' => 30,
    ]);

    actingAs($cashier);
    $draftId = colDraftInvoice($business, $warehouse, $customer, $product, $piece);

    // The days block refuses the credit sale.
    colPost($business, $draftId)->assertStatus(422)->assertJsonValidationErrors('approval');

    // A cashier cannot approve their own override.
    colPost($business, $draftId, colApproval($cashier))->assertStatus(422)->assertJsonValidationErrors('approval');

    // A manager approval overrides it, and the override is recorded.
    colPost($business, $draftId, colApproval($manager, 'سيدفع الأسبوع المقبل'))->assertStatus(302);
    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and(app(CreditControlService::class)->hasApprovedOverride($business, SalesInvoice::query()->findOrFail($draftId)))->toBeTrue();
});

it('does not block when the days rule is disabled, and never blocks a fully-paid cash sale (E9.10)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);

    $overdue = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $overdue->update(['posted_at' => now()->subDays(61)]);
    $business->settings->update([
        'credit_policy' => 'approval',
        'overdue_block_threshold' => '1000.0000',
        'collection_block_overdue_days' => null,
    ]);

    actingAs($cashier);

    // Days rule off: the credit sale posts.
    $draftId = colDraftInvoice($business, $warehouse, $customer, $product, $piece);
    colPost($business, $draftId)->assertStatus(302);
    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_POSTED);

    // Days rule on, but a fully-paid sale creates no credit.
    $business->settings->update(['collection_block_overdue_days' => 30]);
    $cashId = colDraftInvoice($business, $warehouse, $customer, $product, $piece);
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$cashId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->value('id'),
            'cash_account_id' => (int) CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_CASHBOX)->value('id'),
            'amount' => '100.0000',
        ]],
    ])->assertStatus(302);
    expect(SalesInvoice::query()->findOrFail($cashId)->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('scopes collections by permission: the cashier views but never manages, and a stranger sees nothing (E9.9)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);
    colPostedInvoice($business, $warehouse, $customer, $product, $piece);

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/collections")->assertOk();
    get("/businesses/{$business->getKey()}/collections/{$customer->getKey()}")->assertOk();
    colCreatePromise($business, $cashier, $customer)->assertForbidden();

    actingAs($accountant);
    colCreatePromise($business, $accountant, $customer)->assertCreated();

    $stranger = createUser();
    actingAs($stranger);
    get("/businesses/{$business->getKey()}/collections")->assertNotFound();
});

it('reports overdue by age and collection effectiveness from the ledger (E9.9)', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();

    actingAs($owner);
    $invoice = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $invoice->update(['posted_at' => now()->subDays(40)]);

    colCreatePromise($business, $owner, $customer)->assertCreated();
    colReceive($business, $owner, $customer, $invoice, '100.0000', 'col-report-'.$invoice->getKey());
    get("/businesses/{$business->getKey()}/collections")->assertOk();

    get("/businesses/{$business->getKey()}/collections/reports")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('overdueByAge.1_30.total', '0.0000')
            ->where('effectiveness.promises_kept', 1)
            ->where('effectiveness.promises_kept_amount', '100.0000')
            ->where('effectiveness.collected', '100.0000'));
});

it('records a collection payment allocated to the selected outstanding invoices', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();
    actingAs($owner);
    $first = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $second = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $first->update(['posted_at' => now()->subDays(40)]);
    $second->update(['posted_at' => now()->subDays(35)]);

    $methodId = (int) PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->value('id');
    $accountId = (int) CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_CASHBOX)->value('id');

    postJson("/businesses/{$business->getKey()}/collections/payments", [
        'customer_id' => (int) $customer->getKey(),
        'amount' => '150.0000',
        'payment_method_id' => $methodId,
        'cash_account_id' => $accountId,
        'allocations' => [
            ['sales_invoice_id' => (int) $first->getKey(), 'amount' => '100.0000'],
            ['sales_invoice_id' => (int) $second->getKey(), 'amount' => '50.0000'],
        ],
    ])->assertCreated();

    $payment = Payment::query()->where('business_id', $business->getKey())->latest('id')->firstOrFail();
    expect((string) $payment->total_amount)->toBe('150.0000')
        ->and($payment->allocations()->where('status', 'active')->count())->toBe(2)
        ->and(CashAccountMovement::query()->where('source_type', 'payment')
            ->where('source_id', $payment->getKey())->where('direction', 'in')->exists())->toBeTrue()
        ->and(JournalEntry::query()->where('source_type', 'payment')
            ->where('source_id', $payment->getKey())
            ->where('status', JournalEntry::STATUS_POSTED)->exists())->toBeTrue()
        ->and($first->fresh()->outstandingAmount())->toBe('0.0000')
        ->and($second->fresh()->outstandingAmount())->toBe('50.0000');
});

it('refuses a collection payment whose allocations do not sum to the amount or exceed an invoice', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();
    actingAs($owner);
    $invoice = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $methodId = (int) PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->value('id');
    $accountId = (int) CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_CASHBOX)->value('id');
    $base = [
        'customer_id' => (int) $customer->getKey(),
        'payment_method_id' => $methodId,
        'cash_account_id' => $accountId,
    ];

    postJson("/businesses/{$business->getKey()}/collections/payments", array_merge($base, [
        'amount' => '90.0000',
        'allocations' => [['sales_invoice_id' => (int) $invoice->getKey(), 'amount' => '100.0000']],
    ]))->assertStatus(422)->assertJsonValidationErrors('amount');

    postJson("/businesses/{$business->getKey()}/collections/payments", array_merge($base, [
        'amount' => '100.0100',
        'allocations' => [['sales_invoice_id' => (int) $invoice->getKey(), 'amount' => '100.0100']],
    ]))->assertStatus(422);

    expect(Payment::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('the cashier cannot record a collection payment but the accountant can', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();
    actingAs($owner);
    $invoice = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $payload = [
        'customer_id' => (int) $customer->getKey(),
        'amount' => '100.0000',
        'payment_method_id' => (int) PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->value('id'),
        'cash_account_id' => (int) CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_CASHBOX)->value('id'),
        'allocations' => [['sales_invoice_id' => (int) $invoice->getKey(), 'amount' => '100.0000']],
    ];

    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/collections/payments", $payload)->assertForbidden();

    actingAs($accountant);
    postJson("/businesses/{$business->getKey()}/collections/payments", $payload)->assertCreated();
});

it('searches the collections worklist by customer and paginates it', function () {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece] = colBusiness();
    actingAs($owner);
    $invoice = colPostedInvoice($business, $warehouse, $customer, $product, $piece);
    $invoice->update(['posted_at' => now()->subDays(40)]);

    get("/businesses/{$business->getKey()}/collections?q=".urlencode('التحصيل'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('rows.data', 1)->has('rows.links')
            ->where('canManage', true)->where('currency', (string) $business->base_currency));
    get("/businesses/{$business->getKey()}/collections?q=no-such-customer")->assertOk()
        ->assertInertia(fn ($page) => $page->has('rows.data', 0));

    get("/businesses/{$business->getKey()}/collections/reports")->assertOk()
        ->assertInertia(fn ($page) => $page->has('promises.data')->has('promises.links'));
});
