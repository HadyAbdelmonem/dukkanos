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
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\patch;
use function Pest\Laravel\postJson;

/**
 * A business with TWO standard-class products priced 10.00 a piece
 * in the seeded Retail list, 100 pieces on hand each at 6.00 average
 * cost, a 14% tax rate, cash + the default payment methods, one
 * regular customer, a cashier and a manager. Product A is the
 * floored product (its floor is set by the tests that need it);
 * product B has no floor, so the below-cost and discount paths can
 * be exercised without the floor blocking first.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: Product, 5: Product, 6: Unit, 7: Warehouse, 8: Customer, 9: PriceList}
 */
function protBusiness(): array
{
    [$productA, $piece, $carton] = conversionProduct();
    $business = $productA->business;
    $owner = auth()->user();

    $productA->update(['tax_class' => 'standard', 'barcode' => '6221234567890']);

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
        'product_id' => $productA->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);

    $category = $productA->category;
    $productB = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'tax_class' => 'standard',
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

    return [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function protDraftPayload(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
{
    return array_merge([
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $unit->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '0',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function protPreviewPayload(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $unit, array $overrides = []): array
{
    return array_merge([
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $unit->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '0',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ], $overrides);
}

function protSetFloor(Business $business, PriceList $list, Product $product, Unit $unit, string $floor): void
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

function protSetPrice(Business $business, PriceList $list, Product $product, Unit $unit, string $price): void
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
function protApproval(User $approver, string $reason = 'عميل مهم — اعتماد خصم'): array
{
    return [
        'approver_email' => $approver->email,
        'approver_password' => 'password',
        'reason' => $reason,
    ];
}

/** @param array<string, mixed> $payload */
function protCreateDraft(Business $business, array $payload): int
{
    return (int) postJson("/businesses/{$business->getKey()}/sales/invoices", $payload)
        ->assertCreated()
        ->json('invoice.id');
}

function protCashbox(Business $business): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->firstOrFail();
}

function protMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

it('blocks a sale below the price floor, even by a crafted request (E8.6)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail] = protBusiness();
    protSetFloor($business, $retail, $productA, $piece, '9.0000');

    actingAs($cashier);

    // 2 x 10.00 at 50% off = 5.00 a piece: below the 9.00 floor.
    postJson("/businesses/{$business->getKey()}/sales/invoices", protDraftPayload($business, $warehouse, $customer, $productA, $piece, [
        'lines' => [[
            'product_id' => (int) $productA->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '50',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]))->assertStatus(422)->assertJsonValidationErrors('lines');

    // The preview refuses the same line, and a 5% discount
    // (9.50 a piece) is above the floor and saves.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", protPreviewPayload($business, $warehouse, $customer, $productA, $piece, [
        'lines' => [[
            'product_id' => (int) $productA->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '50',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]))->assertStatus(422);

    $draftId = protCreateDraft($business, protDraftPayload($business, $warehouse, $customer, $productA, $piece, [
        'lines' => [[
            'product_id' => (int) $productA->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '5',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]));

    expect(SalesInvoice::query()->find($draftId))->not->toBeNull();
});

it('allows a below-cost sale when the policy is allow, with no warning (E8.6)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail] = protBusiness();
    $business->settings->update(['below_cost_policy' => 'allow']);

    actingAs($owner);

    // 2 x 10.00 at 50% off = 5.00 a piece: below the 6.00 average cost.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", protPreviewPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '50',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]))->assertOk()->assertJsonPath('warnings', []);

    protCreateDraft($business, protDraftPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '50',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]));
});

it('warns on a below-cost sale but still saves it when the policy is warn (E8.6)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail] = protBusiness();
    // The factory default is warn.

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", protPreviewPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '50',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]))->assertOk()
        ->assertJsonPath('warnings.0.type', 'below_cost')
        ->assertJsonPath('warnings.0.average_cost', '6.0000');

    // A 10% discount (9.00 a piece) is above
    // the cost: no warning at all.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", protPreviewPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '10',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]))->assertOk()->assertJsonPath('warnings', []);

    protCreateDraft($business, protDraftPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '50',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]));
});

it('blocks a below-cost sale when the policy is block (E8.6)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail] = protBusiness();
    $business->settings->update(['below_cost_policy' => 'block']);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/sales/invoices", protDraftPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '50',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]))->assertStatus(422)->assertJsonValidationErrors('lines');

    expect(SalesInvoice::query()->count())->toBe(0);
});

it('requires a manager approval for a below-cost sale when the policy is approval, and the approval lets the draft post (E8.6/E8.7)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail] = protBusiness();
    $business->settings->update(['below_cost_policy' => 'approval']);

    actingAs($owner);

    $payload = protDraftPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '50',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]);

    // No approval: refused.
    postJson("/businesses/{$business->getKey()}/sales/invoices", $payload)
        ->assertStatus(422)->assertJsonValidationErrors('approval');

    // With the manager's approval: saved, and the
    // approval is recorded with approver + reason.
    $draftId = protCreateDraft($business, array_merge($payload, ['approval' => protApproval($manager, 'بيع تصفية')]));
    $draft = SalesInvoice::query()->findOrFail($draftId);

    $request = ApprovalRequest::query()
        ->where('business_id', $business->getKey())
        ->where('action', 'price_override')
        ->where('approvable_type', SalesInvoice::class)
        ->where('approvable_id', $draftId)
        ->firstOrFail();

    expect($request->status)->toBe(ApprovalRequest::STATUS_APPROVED)
        ->and((int) $request->checker_user_id)->toBe((int) $manager->getKey())
        ->and($request->reason)->toBe('بيع تصفية')
        ->and($request->decided_at)->not->toBeNull();

    // The recorded approval lets the post succeed
    // without a fresh approval.
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/post", [
        'idempotency_key' => 'prot-post-1',
    ])->assertStatus(302);

    expect($draft->fresh()->status)->toBe(SalesInvoice::STATUS_POSTED);
});

it('refuses a discount above the cashier limit without approval, and accepts it with a manager approval (E8.7)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail] = protBusiness();

    actingAs($cashier);

    // A 10% line discount is above the
    // cashier's 5% limit (and above cost, so
    // only the discount rule fires).
    $payload = protDraftPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '10',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", protPreviewPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '10',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]))->assertOk()
        ->assertJsonPath('violations.0.type', 'discount_limit')
        ->assertJsonPath('violations.0.limit', '5.0000');

    postJson("/businesses/{$business->getKey()}/sales/invoices", $payload)
        ->assertStatus(422)->assertJsonValidationErrors('approval');

    // A 5% discount is inside the limit and saves.
    protCreateDraft($business, protDraftPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '5',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]));

    // With the manager's approval the 10% sale saves.
    protCreateDraft($business, array_merge($payload, ['approval' => protApproval($manager)]));
});

it('rejects unauthorized approvals: self-approval, a wrong password, a non-manager approver, and a missing reason (E8.7)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail] = protBusiness();

    actingAs($cashier);

    $payload = protDraftPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '10',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]);

    // The cashier approving their own sale.
    postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge($payload, [
        'approval' => protApproval($cashier),
    ]))->assertStatus(422)->assertJsonValidationErrors('approval');

    // A wrong password.
    postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge($payload, [
        'approval' => [
            'approver_email' => $manager->email,
            'approver_password' => 'wrong-password',
            'reason' => 'عميل مهم',
        ],
    ]))->assertStatus(422)->assertJsonValidationErrors('approval');

    // Another cashier is not a manager.
    $otherCashier = createUser();
    addMemberWithRole($otherCashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge($payload, [
        'approval' => protApproval($otherCashier),
    ]))->assertStatus(422)->assertJsonValidationErrors('approval');

    // A missing reason — the Form Request
    // refuses it before the action's own
    // incomplete-approval check ever runs.
    postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge($payload, [
        'approval' => [
            'approver_email' => $manager->email,
            'approver_password' => 'password',
            'reason' => '',
        ],
    ]))->assertStatus(422)->assertJsonValidationErrors('approval.reason');

    expect(SalesInvoice::query()->count())->toBe(0);
});

it('catches an invoice-level discount that smuggles a line past its limit (E8.6)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail] = protBusiness();

    actingAs($cashier);

    // No line discount at all — but a 50%
    // invoice discount makes the effective
    // discount 50%, far above the 5% limit.
    postJson("/businesses/{$business->getKey()}/sales/invoices", protDraftPayload($business, $warehouse, $customer, $productB, $piece, [
        'invoice_discount_percent' => '50',
    ]))->assertStatus(422)->assertJsonValidationErrors('approval');

    protCreateDraft($business, array_merge(
        protDraftPayload($business, $warehouse, $customer, $productB, $piece, ['invoice_discount_percent' => '50']),
        ['approval' => protApproval($manager)],
    ));
});

it('refuses an applied last price that falls below the floor (E8.6)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail] = protBusiness();

    // Seed a last price of 8.00 for A while
    // there is no floor: sell 2 pieces at
    // 8.00 and check the sale out.
    protSetPrice($business, $retail, $productA, $piece, '8.0000');

    actingAs($cashier);
    $draftId = protCreateDraft($business, protDraftPayload($business, $warehouse, $customer, $productA, $piece));
    $draft = SalesInvoice::query()->findOrFail($draftId);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", [
        'idempotency_key' => 'prot-seed-1',
        'splits' => [[
            'payment_method_id' => (int) protMethod($business, 'cash')->getKey(),
            'cash_account_id' => (int) protCashbox($business)->getKey(),
            'amount' => (string) $draft->total_amount,
        ]],
    ])->assertStatus(302);

    // Now the list is back at 10.00 with a
    // 9.00 floor — and the customer's last
    // price is 8.00, below it.
    protSetPrice($business, $retail, $productA, $piece, '10.0000');
    protSetFloor($business, $retail, $productA, $piece, '9.0000');

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", protPreviewPayload($business, $warehouse, $customer, $productA, $piece, [
        'lines' => [[
            'product_id' => (int) $productA->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '0',
            'is_tax_inclusive' => false,
            'use_last_price' => true,
        ]],
    ]))->assertStatus(422)->assertJsonValidationErrors('lines');
});

it('makes a manager exceed their own limit only with another approver, and lets the owner sell without one (E8.7)', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail] = protBusiness();

    // The manager's limit is 20%: 30% needs
    // an approval from someone else.
    actingAs($manager);

    $payload = protDraftPayload($business, $warehouse, $customer, $productB, $piece, [
        'lines' => [[
            'product_id' => (int) $productB->getKey(),
            'variant_id' => null,
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '2.000',
            'discount_percent' => '30',
            'is_tax_inclusive' => false,
            'use_last_price' => false,
        ]],
    ]);

    postJson("/businesses/{$business->getKey()}/sales/invoices", $payload)
        ->assertStatus(422)->assertJsonValidationErrors('approval');

    // Self-approval is refused even for a manager.
    postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge($payload, [
        'approval' => protApproval($manager),
    ]))->assertStatus(422)->assertJsonValidationErrors('approval');

    // The owner approves the manager's sale.
    protCreateDraft($business, array_merge($payload, ['approval' => protApproval($owner)]));

    // The owner has no limit at all.
    actingAs($owner);
    protCreateDraft($business, $payload);
});

it('lets the owner change the below-cost policy and the discount limits from the settings page', function () {
    [$business, $owner, $cashier, $manager, $productA, $productB, $piece, $warehouse, $customer, $retail] = protBusiness();

    actingAs($owner);

    patch("/businesses/{$business->getKey()}/settings", [
        'below_cost_policy' => 'block',
        'discount_limits' => ['cashier' => '10', 'manager' => '25'],
    ])->assertStatus(302);

    $settings = $business->settings()->firstOrFail();
    expect($settings->below_cost_policy)->toBe('block')
        ->and($settings->discount_limits)->toBe(['cashier' => '10', 'manager' => '25']);

    // A partial map merges instead of wiping
    // the key it does not mention.
    patch("/businesses/{$business->getKey()}/settings", [
        'discount_limits' => ['cashier' => '8'],
    ])->assertStatus(302);

    expect($business->settings()->firstOrFail()->discount_limits)->toBe(['cashier' => '8', 'manager' => '25']);
});
