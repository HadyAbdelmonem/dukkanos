<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\ApprovalRequest;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\patch;
use function Pest\Laravel\postJson;

/**
 * A business with TWO EXEMPT products priced 10.00 a piece in the
 * seeded Retail list (so totals are round: 10 pieces = 100.00),
 * 100 pieces on hand each, cash + the default payment methods, one
 * regular customer, a cashier and a manager. The products are
 * exempt so the credit math is exact — no tax enters the totals.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: Product, 5: Product, 6: Unit, 7: Warehouse, 8: Customer}
 */
function credBusiness(): array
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

    foreach ([$productA, $productB] as $product) {
        app(RecordStockMovementAction::class)($business, [
            'warehouse_id' => (int) $warehouse->getKey(),
            'product_id' => (int) $product->getKey(),
            'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
            'source_type' => 'purchase_receipt',
            'source_number' => 'PUR-0001',
            'unit_quantity' => '100.000',
            'unit_cost' => '6.0000',
        ], $owner);
    }

    app(SeedDefaultPaymentMethodsAction::class)($business);

    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function credDraftPayload(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, string $quantity = '10', array $overrides = []): array
{
    return array_merge([
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        // These are credit sales: the draft is
        // posted with no payment, so the credit
        // control must see the full total
        // (a cash draft would read as paid in
        // full at posting).
        'payment_type' => 'credit',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $unit->getKey(),
            'unit_quantity' => $quantity,
        ]],
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function credPreviewPayload(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, string $quantity = '10', array $overrides = []): array
{
    return array_merge([
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $unit->getKey(),
            'unit_quantity' => $quantity,
        ]],
    ], $overrides);
}

/**
 * @return array{approver_email: string, approver_password: string, reason: string}
 */
function credApproval(User $approver, string $reason = 'عميل موثوق'): array
{
    return [
        'approver_email' => $approver->email,
        'approver_password' => 'password',
        'reason' => $reason,
    ];
}

/** @param array<string, mixed> $payload */
function credCreateDraft(Business $business, array $payload): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", $payload);
    $response->assertStatus(201);

    return (int) $response->json('invoice.id');
}

/**
 * @param  array{approver_email?: string, approver_password?: string, reason?: string}|null  $approval
 * @return TestResponse<JsonResponse>
 */
function credPost(Business $business, int $invoiceId, ?array $approval = null): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/post", array_filter([
        'idempotency_key' => (string) Str::uuid(),
        'approval' => $approval,
    ], fn ($value) => $value !== null));
}

/**
 * @param  list<array<string, mixed>>  $splits
 * @param  array{approver_email?: string, approver_password?: string, reason?: string}|null  $approval
 * @return TestResponse<JsonResponse>
 */
function credCheckout(Business $business, int $invoiceId, array $splits, ?array $approval = null): TestResponse
{
    return postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", array_filter([
        'idempotency_key' => (string) Str::uuid(),
        'splits' => $splits,
        'approval' => $approval,
    ], fn ($value) => $value !== null));
}

/** @return list<array<string, mixed>> */
function credCashSplit(Business $business, string $amount): array
{
    return [[
        'payment_method_id' => (int) PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->value('id'),
        'cash_account_id' => (int) CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_CASHBOX)->value('id'),
        'amount' => $amount,
    ]];
}

/**
 * Seeds a posted invoice (a real outstanding balance) for the
 * customer: a draft of $quantity pieces posted with no payment.
 */
function credSeedOutstanding(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, string $quantity = '5'): SalesInvoice
{
    $draftId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $product, $unit, $quantity));

    credPost($business, $draftId)->assertStatus(302);

    return SalesInvoice::query()->findOrFail($draftId);
}

it('warns on a credit-limit breach but still posts when the policy is warn (E8.8)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();
    $customer->update(['credit_limit' => '50.0000']);

    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", credPreviewPayload($business, $warehouse, $customer, $productA, $piece))
        ->assertOk()
        ->assertJsonPath('credit.outstanding', '0.0000')
        ->assertJsonPath('credit.limit', '50.0000')
        ->assertJsonPath('credit.would_exceed_limit', true)
        ->assertJsonPath('credit.needs_approval', false);

    $draftId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productA, $piece));

    credPost($business, $draftId)->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->outstandingAmount())->toBe('100.0000');
});

it('blocks a credit-limit breach when the policy is block (E8.8)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();
    $customer->update(['credit_limit' => '50.0000']);
    $business->settings->update(['credit_policy' => 'block']);

    actingAs($cashier);
    $draftId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productA, $piece));

    credPost($business, $draftId)->assertStatus(422)->assertJsonValidationErrors('customer_id');

    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_DRAFT);
});

it('requires a manager approval for a credit-limit breach when the policy is approval, and the approval covers one posting only (E8.8)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();
    $customer->update(['credit_limit' => '50.0000']);
    $business->settings->update(['credit_policy' => 'approval']);

    actingAs($cashier);
    $draftId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productA, $piece));

    credPost($business, $draftId)->assertStatus(422)->assertJsonValidationErrors('approval');

    credPost($business, $draftId, credApproval($manager))->assertStatus(302);

    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_POSTED);

    $request = ApprovalRequest::query()
        ->where('business_id', $business->getKey())
        ->where('action', 'credit_override')
        ->where('approvable_type', SalesInvoice::class)
        ->where('approvable_id', $draftId)
        ->firstOrFail();

    expect($request->status)->toBe(ApprovalRequest::STATUS_APPROVED)
        ->and((int) $request->checker_user_id)->toBe((int) $manager->getKey())
        ->and($request->reason)->toBe('عميل موثوق')
        ->and($request->decided_at)->not->toBeNull();

    // The approval covered ONE posting: a second draft for the same
    // customer (now 100.00 over a 50.00 limit) needs a fresh one.
    $secondId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productB, $piece, '1'));
    credPost($business, $secondId)->assertStatus(422)->assertJsonValidationErrors('approval');
    expect(SalesInvoice::query()->findOrFail($secondId)->status)->toBe(SalesInvoice::STATUS_DRAFT);
});

it('needs no credit approval when the checkout pays the invoice in full', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();
    $customer->update(['credit_limit' => '50.0000']);
    $business->settings->update(['credit_policy' => 'approval']);

    actingAs($cashier);
    $draftId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productA, $piece));

    credCheckout($business, $draftId, credCashSplit($business, '100.0000'))->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($draftId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_POSTED)
        ->and($invoice->outstandingAmount())->toBe('0.0000');
});

it('checks the NET credit at checkout: the amount paid in the same operation does not count (E8.8)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();
    $customer->update(['credit_limit' => '50.0000']);
    $business->settings->update(['credit_policy' => 'block']);

    actingAs($cashier);

    // 100.00 total, 60.00 paid now: the new credit is 40.00, under
    // the 50.00 limit — the checkout succeeds.
    $paidId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productA, $piece));
    credCheckout($business, $paidId, credCashSplit($business, '60.0000'))->assertStatus(302);

    // 100.00 total, 40.00 paid now: the new credit is 60.00, over
    // the limit — the checkout is refused and the draft survives.
    $refusedId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productB, $piece));
    credCheckout($business, $refusedId, credCashSplit($business, '40.0000'))->assertStatus(422);
    expect(SalesInvoice::query()->findOrFail($refusedId)->status)->toBe(SalesInvoice::STATUS_DRAFT);
});

it('blocks a new credit sale while the customer has an overdue balance, and the threshold gates it (E8.8)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();
    $customer->update(['credit_limit' => '10000.0000', 'payment_terms_days' => 0]);
    $business->settings->update(['credit_policy' => 'approval']);

    actingAs($cashier);

    // An overdue balance of 50.00: posted 5 days ago, terms 0.
    $overdue = credSeedOutstanding($business, $warehouse, $customer, $productA, $piece, '5');
    $overdue->update(['posted_at' => now()->subDays(5)]);

    $draftId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productB, $piece, '1'));

    // The default threshold is 0: any overdue balance blocks.
    credPost($business, $draftId)->assertStatus(422)->assertJsonValidationErrors('approval');

    // A manager approval overrides the overdue block.
    credPost($business, $draftId, credApproval($manager, 'سيدفع الأسبوع المقبل'))->assertStatus(302);
    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_POSTED);

    // With the threshold raised to 100.00, the same 50.00 overdue
    // balance no longer blocks a new credit sale.
    $business->settings->update(['overdue_block_threshold' => '100.0000']);
    $secondId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productB, $piece, '1'));
    credPost($business, $secondId)->assertStatus(302);
    expect(SalesInvoice::query()->findOrFail($secondId)->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('refuses a credit sale to the walk-in customer at creation, and a short checkout at posting (E8.8)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();

    actingAs($cashier);
    $walkIn = app(EnsureWalkInCustomerAction::class)($business);

    // A credit draft for the walk-in is
    // refused at creation, before anything
    // is written — and a partial one too
    // (it always leaves an unpaid remainder).
    postJson("/businesses/{$business->getKey()}/sales/invoices", credDraftPayload($business, $warehouse, $walkIn, $productA, $piece))
        ->assertStatus(422)->assertJsonValidationErrors('customer_id');

    postJson("/businesses/{$business->getKey()}/sales/invoices", credDraftPayload($business, $warehouse, $walkIn, $productA, $piece, '10', [
        'payment_type' => 'partial',
        'paid_amount' => '10.0000',
    ]))->assertStatus(422)->assertJsonValidationErrors('customer_id');

    expect(SalesInvoice::query()->where('business_id', $business->getKey())->count())->toBe(0);

    // A cash draft for the walk-in is fine —
    // but checking it out short is refused
    // at posting (the walk-in is cash-only).
    $draftId = credCreateDraft($business, credDraftPayload($business, $warehouse, $walkIn, $productA, $piece, '10', [
        'payment_type' => 'cash',
    ]));

    credCheckout($business, $draftId, credCashSplit($business, '60.0000'))->assertStatus(422);
    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_DRAFT);
});

it('refuses a self-approval for a credit sale (E8.8)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();
    $customer->update(['credit_limit' => '50.0000']);
    $business->settings->update(['credit_policy' => 'approval']);

    actingAs($cashier);
    $draftId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productA, $piece));

    credPost($business, $draftId, credApproval($cashier))->assertStatus(422)->assertJsonValidationErrors('approval');

    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_DRAFT);
});

it('lets the owner change the credit policy and the overdue threshold from the settings page', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();

    actingAs($owner);
    patch("/businesses/{$business->getKey()}/settings", [
        'credit_policy' => 'block',
        'overdue_block_threshold' => '100.0000',
    ])->assertStatus(302);

    $settings = $business->settings()->firstOrFail();
    expect($settings->credit_policy)->toBe('block')
        ->and((string) $settings->overdue_block_threshold)->toBe('100.0000');
});

it('does not count a cash sale against the credit limit in the preview (cash pays now)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();
    // The factory customer has a zero limit — the bug Hady hit: a
    // cash sale to them read as "over the limit".
    actingAs($cashier);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", credPreviewPayload($business, $warehouse, $customer, $productA, $piece, '10', [
        'payment_type' => 'cash',
    ]))
        ->assertOk()
        ->assertJsonPath('credit.outstanding', '0.0000')
        ->assertJsonPath('credit.limit', '0.0000')
        ->assertJsonPath('credit.unpaid_amount', '0.0000')
        ->assertJsonPath('credit.would_exceed_limit', false);

    // The same sale on credit counts the full total.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", credPreviewPayload($business, $warehouse, $customer, $productA, $piece, '10', [
        'payment_type' => 'credit',
    ]))
        ->assertOk()
        ->assertJsonPath('credit.unpaid_amount', '100.0000')
        ->assertJsonPath('credit.would_exceed_limit', true);

    // A partial sale counts only the remainder: 60 paid now leaves
    // 40 unpaid, under the 50 limit — 40 paid leaves 60, over it.
    $customer->update(['credit_limit' => '50.0000']);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", credPreviewPayload($business, $warehouse, $customer, $productA, $piece, '10', [
        'payment_type' => 'partial',
        'paid_amount' => '60.0000',
    ]))
        ->assertOk()
        ->assertJsonPath('credit.unpaid_amount', '40.0000')
        ->assertJsonPath('credit.would_exceed_limit', false);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", credPreviewPayload($business, $warehouse, $customer, $productA, $piece, '10', [
        'payment_type' => 'partial',
        'paid_amount' => '40.0000',
    ]))
        ->assertOk()
        ->assertJsonPath('credit.unpaid_amount', '60.0000')
        ->assertJsonPath('credit.would_exceed_limit', true);
});

it('lets a credit sale post when the balance after it exactly equals the limit (strict greater-than)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();
    $customer->update(['credit_limit' => '100.0000']);
    $business->settings->update(['credit_policy' => 'block']);

    actingAs($cashier);
    $draftId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productA, $piece));

    credPost($business, $draftId)->assertStatus(302);

    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('posts a cash draft without a credit check (its payment type says it is paid in full)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer] = credBusiness();
    $customer->update(['credit_limit' => '50.0000']);
    $business->settings->update(['credit_policy' => 'block']);

    actingAs($cashier);
    $draftId = credCreateDraft($business, credDraftPayload($business, $warehouse, $customer, $productA, $piece, '10', [
        'payment_type' => 'cash',
    ]));

    credPost($business, $draftId)->assertStatus(302);

    expect(SalesInvoice::query()->findOrFail($draftId)->status)->toBe(SalesInvoice::STATUS_POSTED);
});
