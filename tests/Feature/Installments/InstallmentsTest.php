<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Alert;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Services\AlertEvaluationService;
use App\Modules\Business\Services\ReportService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Installments\Models\InstallmentPlan;
use App\Modules\Installments\Models\InstallmentRow;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/**
 * Customer installments (F15.1): the plan on a posted invoice,
 * the schedule (last row absorbs the remainder), the down
 * payment receipt, payments allocating to rows, the late fee
 * (assess once, waive reverses), early settlement, the
 * restructure, the ageing report, the contract print, the
 * `installments.manage` gate, tenant isolation, and the GL
 * reconciliation (receivable = invoice total − payments).
 */
beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-05 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with one product priced 10.00 a piece in the seeded
 * Retail list, the default payment methods, a funded cashbox and
 * instapay account, a regular customer, a cashier and a manager.
 * The product has NO tax class and NO tax rate exists, so a
 * posted invoice of 10 pieces is exactly 100.00.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: Product, 5: Unit, 6: Warehouse, 7: Customer}
 */
function insBusiness(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['barcode' => '6221234567890']);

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

    app(SeedDefaultPaymentMethodsAction::class)($business);

    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_INSTAPAY,
        'opening_balance' => '1000.0000',
    ]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer];
}

/** Buys 100 pieces at 6.00 (exactly 600.00, no VAT) via a purchase invoice. */
function insBuy(Business $business, User $owner, Warehouse $warehouse, Product $product, Unit $piece): void
{
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'freight_amount' => '0',
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '100',
            'unit_cost' => '6.0000',
        ]],
    ], $owner);

    app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'ins-buy-'.$invoice->getKey(), $owner);
}

function insMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

function insAccount(Business $business, string $type): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', $type)
        ->firstOrFail();
}

/** A posted invoice for 10 pieces (exactly 100.00, no tax), nothing paid. */
function insPostedInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece): SalesInvoice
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

/** @param array<string, mixed> $overrides */
function insCreatePlan(Business $business, SalesInvoice $invoice, array $overrides = []): InstallmentPlan
{
    $response = post("/businesses/{$business->getKey()}/installments", array_merge([
        'sales_invoice_id' => (int) $invoice->getKey(),
        'down_payment_amount' => '0',
        'installment_count' => 4,
        'interval' => 'monthly',
        'start_date' => '2026-12-01',
    ], $overrides));
    $response->assertRedirect();

    return InstallmentPlan::query()
        ->where('business_id', $business->getKey())
        ->where('sales_invoice_id', $invoice->getKey())
        ->where('status', InstallmentPlan::STATUS_ACTIVE)
        ->firstOrFail();
}

/** A receipt of $amount against one installment row, from the instapay account. */
function insReceiveRow(Business $business, User $owner, Customer $customer, InstallmentRow $row, string $amount, string $key): void
{
    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => $amount,
    ], [[
        'payment_method_id' => insMethod($business, 'instapay')->getKey(),
        'cash_account_id' => insAccount($business, CashAccount::TYPE_INSTAPAY)->getKey(),
        'amount' => $amount,
        'external_reference' => 'INSTAPAY-REF-1',
    ]], [[
        'allocatable_type' => 'installment',
        'allocatable_id' => $row->getKey(),
        'allocated_amount' => $amount,
    ]], $key, $owner);
}

test('the schedule splits the contract balance into equal rows and the last absorbs the remainder', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);

    // 100.00 / 3 = 33.3333 + 33.3333 + 33.3334.
    $plan = insCreatePlan($business, $invoice, [
        'installment_count' => 3,
        'start_date' => '2026-12-01',
    ]);

    $rows = $plan->rows()->orderBy('number')->get();
    expect($rows)->toHaveCount(3);
    expect((string) $rows[0]->amount)->toBe('33.3333');
    expect((string) $rows[1]->amount)->toBe('33.3333');
    expect((string) $rows[2]->amount)->toBe('33.3334');
    $sum = $rows->reduce(
        fn (BigDecimal $carry, InstallmentRow $row): BigDecimal => $carry->plus(BigDecimal::of((string) $row->amount)),
        BigDecimal::zero(),
    );
    expect((string) $sum->toScale(4, RoundingMode::HalfUp))->toBe('100.0000');
    expect($rows[0]->due_date->toDateString())->toBe('2027-01-01');
    expect($rows[1]->due_date->toDateString())->toBe('2027-02-01');
    expect($rows[2]->due_date->toDateString())->toBe('2027-03-01');
    expect((string) $plan->total_amount)->toBe('100.0000');
});

test('the weekly schedule steps by weeks from the start date', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);

    $plan = insCreatePlan($business, $invoice, [
        'installment_count' => 2,
        'interval' => 'weekly',
        'start_date' => '2026-12-01',
    ]);

    $rows = $plan->rows()->orderBy('number')->get();
    expect((string) $rows[0]->amount)->toBe('50.0000');
    expect($rows[0]->due_date->toDateString())->toBe('2026-12-08');
    expect($rows[1]->due_date->toDateString())->toBe('2026-12-15');
});

test('the down payment posts a receipt on the invoice and the plan covers the remainder', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);

    $plan = insCreatePlan($business, $invoice, [
        'down_payment_amount' => '10.00',
        'payment_method_id' => insMethod($business, 'cash')->getKey(),
        'cash_account_id' => insAccount($business, CashAccount::TYPE_CASHBOX)->getKey(),
        'installment_count' => 3,
        'start_date' => '2026-12-01',
    ]);

    expect((string) $plan->down_payment_amount)->toBe('10.0000');
    expect((string) $plan->total_amount)->toBe('90.0000');
    expect($plan->rows()->orderBy('number')->get()->map(fn (InstallmentRow $row): string => (string) $row->amount)->all())
        ->toBe(['30.0000', '30.0000', '30.0000']);

    $downPayment = Payment::query()->findOrFail($plan->down_payment_payment_id);
    expect((string) $downPayment->total_amount)->toBe('10.0000');
    expect($downPayment->allocations()->where('allocatable_type', 'sales_invoice')->where('allocatable_id', (string) $invoice->getKey())->count())->toBe(1);

    // The receivable is the invoice total minus the down payment.
    $receivable = AccountMappingResolver::accountFor($business, 'receivables');
    $balance = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('status', JournalEntry::STATUS_POSTED)
        ->whereHas('lines', fn ($query) => $query->where('gl_account_id', $receivable->getKey()))
        ->with('lines')
        ->get()
        ->flatMap(fn (JournalEntry $entry) => $entry->lines)
        ->where('gl_account_id', $receivable->getKey())
        ->sum(fn ($line): float => (float) $line->base_debit - (float) $line->base_credit);
    expect($balance)->toBe(90.0);
});

test('a payment allocates to one row and a partial payment leaves it partial', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice, ['installment_count' => 4, 'start_date' => '2026-12-01']);

    $rows = $plan->rows()->orderBy('number')->get();
    insReceiveRow($business, $owner, $customer, $rows[0], '25.00', 'ins-row-1-'.$plan->getKey());
    insReceiveRow($business, $owner, $customer, $rows[1], '10.00', 'ins-row-2-'.$plan->getKey());

    $show = get("/businesses/{$business->getKey()}/installments/{$plan->getKey()}")->assertOk();
    $show->assertInertia(fn ($page) => $page
        ->component('Business/Installments/Show')
        ->where('rows.0.status', 'paid')
        ->where('rows.1.status', 'partial')
        ->where('rows.1.outstanding_amount', '15.0000')
        ->where('plan.remaining_amount', '65.0000'));
});

test('a payment can allocate to two rows at once', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice, ['installment_count' => 4, 'start_date' => '2026-12-01']);

    $rows = $plan->rows()->orderBy('number')->get();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => '50.00',
    ], [[
        'payment_method_id' => insMethod($business, 'instapay')->getKey(),
        'cash_account_id' => insAccount($business, CashAccount::TYPE_INSTAPAY)->getKey(),
        'amount' => '50.00',
        'external_reference' => 'INSTAPAY-REF-2',
    ]], [
        ['allocatable_type' => 'installment', 'allocatable_id' => $rows[0]->getKey(), 'allocated_amount' => '25.00'],
        ['allocatable_type' => 'installment', 'allocatable_id' => $rows[1]->getKey(), 'allocated_amount' => '25.00'],
    ], 'ins-two-rows-'.$plan->getKey(), $owner);

    get("/businesses/{$business->getKey()}/installments/{$plan->getKey()}")->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'paid')
            ->where('rows.1.status', 'paid')
            ->where('plan.remaining_amount', '50.0000'));
});

test('over-allocation to a row is refused', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice, ['installment_count' => 4, 'start_date' => '2026-12-01']);

    $row = $plan->rows()->orderBy('number')->firstOrFail();

    expect(fn () => insReceiveRow($business, $owner, $customer, $row, '25.01', 'ins-over-'.$plan->getKey()))
        ->toThrow(ValidationException::class);
});

test('a second active plan on the same invoice is refused, but a draft invoice cannot start a plan', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    insCreatePlan($business, $invoice);

    postJson("/businesses/{$business->getKey()}/installments", [
        'sales_invoice_id' => (int) $invoice->getKey(),
        'down_payment_amount' => '0',
        'installment_count' => 4,
        'interval' => 'monthly',
        'start_date' => '2026-12-01',
    ])->assertStatus(422);

    // A draft invoice: create it and do not checkout.
    $draft = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ])->assertCreated()->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/installments", [
        'sales_invoice_id' => (int) $draft,
        'down_payment_amount' => '0',
        'installment_count' => 4,
        'interval' => 'monthly',
        'start_date' => '2026-12-01',
    ])->assertStatus(422);
});

test('the late fee is assessed once after the grace, posted, and the waiver reverses it', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    $business->settings()->update(['late_fee_percent' => '5.00', 'late_fee_grace_days' => 7]);
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);

    // Rows of 25.00 due 2026-11-01, 2026-12-01, 2027-01-01,
    // 2027-02-01. Today is 2026-12-05: row 1 is 34 days past
    // due (grace 7), row 2 is 4 days past due (inside grace).
    $plan = insCreatePlan($business, $invoice, [
        'installment_count' => 4,
        'start_date' => '2026-10-01',
    ]);
    $rows = $plan->rows()->orderBy('number')->get();

    postJson("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/rows/{$rows[1]->getKey()}/assess")
        ->assertStatus(422);

    post("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/rows/{$rows[0]->getKey()}/assess")
        ->assertRedirect();

    $row = $rows[0]->fresh();
    expect((string) $row->fee_amount)->toBe('1.2500');
    expect($row->fee_journal_entry_id)->not->toBeNull();

    $feeJournal = JournalEntry::query()->findOrFail($row->fee_journal_entry_id);
    expect($feeJournal->source_type)->toBe('installment_late_fee');
    $otherIncome = AccountMappingResolver::accountFor($business, 'other_income');
    expect((float) $feeJournal->lines()->where('gl_account_id', $otherIncome->getKey())->sum('credit'))->toBe(1.25);

    // A second assessment on the same row is refused.
    postJson("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/rows/{$rows[0]->getKey()}/assess")
        ->assertStatus(422);

    // The waiver reverses the fee journal.
    post("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/rows/{$rows[0]->getKey()}/waive")
        ->assertRedirect();

    $row = $rows[0]->fresh();
    expect((string) $row->waived_fee_amount)->toBe('1.2500');
    expect(JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'installment_late_fee_waiver')
        ->where('source_id', $rows[0]->getKey())
        ->count())->toBe(1);
});

test('early settlement pays the full remaining balance and completes the plan', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice, ['installment_count' => 4, 'start_date' => '2026-12-01']);

    $rows = $plan->rows()->orderBy('number')->get();
    insReceiveRow($business, $owner, $customer, $rows[0], '25.00', 'ins-settle-pre-'.$plan->getKey());

    post("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/settle", [
        'payment_method_id' => insMethod($business, 'cash')->getKey(),
        'cash_account_id' => insAccount($business, CashAccount::TYPE_CASHBOX)->getKey(),
    ])->assertRedirect();

    $plan = $plan->fresh();
    expect($plan->status)->toBe(InstallmentPlan::STATUS_COMPLETED);
    expect($plan->rows()->whereIn('status', [
        InstallmentRow::STATUS_PENDING,
        InstallmentRow::STATUS_DUE,
        InstallmentRow::STATUS_OVERDUE,
        InstallmentRow::STATUS_PARTIAL,
    ])->count())->toBe(0);

    // The receivable is fully settled: invoice total minus everything paid.
    $receivable = AccountMappingResolver::accountFor($business, 'receivables');
    $balance = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('status', JournalEntry::STATUS_POSTED)
        ->whereHas('lines', fn ($query) => $query->where('gl_account_id', $receivable->getKey()))
        ->with('lines')
        ->get()
        ->flatMap(fn (JournalEntry $entry) => $entry->lines)
        ->where('gl_account_id', $receivable->getKey())
        ->sum(fn ($line): float => (float) $line->base_debit - (float) $line->base_credit);
    expect($balance)->toBe(0.0);
});

test('the restructure regenerates the schedule from the remaining balance and keeps the old rows', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice, ['installment_count' => 4, 'start_date' => '2026-12-01']);

    $rows = $plan->rows()->orderBy('number')->get();
    insReceiveRow($business, $owner, $customer, $rows[0], '25.00', 'ins-restr-pre-'.$plan->getKey());

    patch("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/restructure", [
        'installment_count' => 3,
        'interval' => 'monthly',
        'start_date' => '2026-12-05',
        'notes' => 'rescheduled',
    ])->assertRedirect();

    $plan = $plan->fresh();
    expect($plan->status)->toBe(InstallmentPlan::STATUS_ACTIVE);
    expect((int) $plan->restructure_count)->toBe(1);
    expect((int) $plan->installment_count)->toBe(3);

    $all = $plan->rows()->orderBy('number')->get();
    expect($all)->toHaveCount(7);
    expect($all->where('status', InstallmentRow::STATUS_RESTRUCTURED))->toHaveCount(3);
    $new = $all->where('number', '>', 4)->values();
    expect($new->map(fn (InstallmentRow $row): string => (string) $row->amount)->all())
        ->toBe(['25.0000', '25.0000', '25.0000']);
    expect($new[0]->due_date->toDateString())->toBe('2027-01-05');
});

test('cancelling a plan with no payments cancels the open rows and leaves the invoice untouched', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice, ['installment_count' => 4, 'start_date' => '2026-12-01']);

    patch("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/cancel")
        ->assertRedirect();

    $plan = $plan->fresh();
    expect($plan->status)->toBe(InstallmentPlan::STATUS_CANCELLED);
    expect($plan->rows()->where('status', InstallmentRow::STATUS_CANCELLED)->count())->toBe(4);
    expect($invoice->fresh()->status)->toBe(SalesInvoice::STATUS_POSTED);

    // A new plan can be created on the same invoice after the cancel.
    $replanned = insCreatePlan($business, $invoice, ['installment_count' => 2, 'start_date' => '2026-12-01']);
    expect($replanned->status)->toBe(InstallmentPlan::STATUS_ACTIVE);
});

test('cancelling a plan with a paid row is refused', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice, ['installment_count' => 4, 'start_date' => '2026-12-01']);

    $row = $plan->rows()->orderBy('number')->firstOrFail();
    insReceiveRow($business, $owner, $customer, $row, '10.00', 'ins-cancel-pre-'.$plan->getKey());

    patchJson("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/cancel")
        ->assertStatus(422);
    expect($plan->fresh()->status)->toBe(InstallmentPlan::STATUS_ACTIVE);
});

test('the ageing report buckets open rows by days past due, per customer and currency', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);

    // Rows of 25.00 due 2026-11-01 (34 days overdue),
    // 2026-12-01 (4 days), 2027-01-01 and 2027-02-01 (current).
    insCreatePlan($business, $invoice, [
        'installment_count' => 4,
        'start_date' => '2026-10-01',
    ]);

    $result = app(ReportService::class)->run($business, 'installment_ageing', '2026-12-01', '2026-12-31', null, $owner);

    expect($result['rows'])->toHaveCount(1);
    $row = $result['rows'][0];
    expect($row['name'])->toBe((string) $customer->name);
    expect($row['currency'])->toBe('EGP');
    expect($row['current'])->toBe('50.0000');
    expect($row['bucket_1_30'])->toBe('25.0000');
    expect($row['bucket_31_60'])->toBe('25.0000');
    expect($row['bucket_61_90'])->toBe('0.0000');
    expect($row['bucket_90_plus'])->toBe('0.0000');
    expect($row['total'])->toBe('100.0000');
    expect($row['total_base'])->toBe('100.0000');
    expect($result['totals']['bucket_1_30'])->toBe('25.0000');
    expect($result['totals']['bucket_31_60'])->toBe('25.0000');
    expect($result['totals']['total_base'])->toBe('100.0000');
});

test('the contract print renders the guarantor and the schedule', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice, [
        'installment_count' => 2,
        'start_date' => '2026-12-01',
        'guarantor_name' => 'الضامن أحمد',
        'guarantor_phone' => '01000000000',
    ]);

    get("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/contract")->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Installments/Contract')
            ->where('plan.guarantor_name', 'الضامن أحمد')
            ->where('plan.document_number', (string) $invoice->document_number)
            ->has('rows', 2));
});

test('the alert engine flags overdue rows and rows due within three days, and resolves them when paid', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);

    // Rows of 25.00 due 2026-11-01 and 2026-12-01 (overdue),
    // 2027-01-01 and 2027-02-01 (current). Today is 2026-12-05.
    $plan = insCreatePlan($business, $invoice, [
        'installment_count' => 4,
        'start_date' => '2026-10-01',
    ]);

    // A weekly plan whose first row is due today (2026-12-05).
    $secondInvoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    insCreatePlan($business, $secondInvoice, [
        'installment_count' => 2,
        'interval' => 'weekly',
        'start_date' => '2026-11-28',
    ]);

    app(AlertEvaluationService::class)->evaluate($business);

    expect(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'installment_overdue')->where('status', Alert::STATUS_OPEN)->count())->toBe(2);
    expect(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'installment_due')->where('status', Alert::STATUS_OPEN)->count())->toBe(1);

    // Paying the oldest overdue row resolves its alert; the
    // other overdue row stays open.
    $oldest = $plan->rows()->orderBy('number')->firstOrFail();
    insReceiveRow($business, $owner, $customer, $oldest, '25.00', 'ins-alert-pay-'.$plan->getKey());
    app(AlertEvaluationService::class)->evaluate($business);

    expect(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'installment_overdue')->where('status', Alert::STATUS_OPEN)->count())->toBe(1);
    expect(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'installment_overdue')->where('status', Alert::STATUS_RESOLVED)->count())->toBe(1);
});

test('the installments gate blocks the cashier and tenant isolation holds', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);

    actingAs($cashier);
    post("/businesses/{$business->getKey()}/installments", [
        'sales_invoice_id' => (int) $invoice->getKey(),
        'down_payment_amount' => '0',
        'installment_count' => 4,
        'interval' => 'monthly',
        'start_date' => '2026-12-01',
    ])->assertForbidden();
    get("/businesses/{$business->getKey()}/installments")->assertForbidden();

    // The manager can create the plan.
    actingAs($manager);
    $plan = insCreatePlan($business, $invoice);

    // Another business's owner sees nothing here.
    actingAsOwner();
    get("/businesses/{$business->getKey()}/installments/{$plan->getKey()}")->assertNotFound();
});

test('collecting one installment row posts a payment, movement and journal and updates balances', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice, ['installment_count' => 4, 'start_date' => '2026-12-01']);
    $row = $plan->rows()->orderBy('number')->firstOrFail();
    $account = insAccount($business, CashAccount::TYPE_CASHBOX);

    post("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/rows/{$row->getKey()}/collect", [
        'amount' => '25.0000',
        'payment_method_id' => insMethod($business, 'cash')->getKey(),
        'cash_account_id' => $account->getKey(),
    ])->assertRedirect();

    $payment = Payment::query()->where('business_id', $business->getKey())->latest('id')->firstOrFail();
    expect((string) $payment->total_amount)->toBe('25.0000')
        ->and($payment->allocations()->where('allocatable_type', 'installment')
            ->where('allocatable_id', (string) $row->getKey())
            ->where('status', 'active')->exists())->toBeTrue()
        ->and(CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('cash_account_id', $account->getKey())
            ->where('source_type', 'payment')
            ->where('source_id', $payment->getKey())
            ->where('direction', 'in')->exists())->toBeTrue()
        ->and(JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'payment')
            ->where('source_id', $payment->getKey())
            ->where('status', JournalEntry::STATUS_POSTED)->exists())->toBeTrue()
        ->and((string) CashAccountMovement::query()
            ->where('source_type', 'payment')->where('source_id', $payment->getKey())
            ->value('signed_amount'))->toBe('25.0000')
        ->and($row->fresh()->status)->toBe(InstallmentRow::STATUS_PAID);

    get("/businesses/{$business->getKey()}/installments/{$plan->getKey()}")->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.status', 'paid')
            ->where('rows.0.paid_amount', '25.0000')
            ->where('rows.0.outstanding_amount', '0.0000')
            ->where('plan.remaining_amount', '75.0000'));
});

test('partial collection of one installment row leaves it partial', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice, ['installment_count' => 4, 'start_date' => '2026-12-01']);
    $row = $plan->rows()->orderBy('number')->firstOrFail();

    post("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/rows/{$row->getKey()}/collect", [
        'amount' => '10.0000',
        'payment_method_id' => insMethod($business, 'cash')->getKey(),
        'cash_account_id' => insAccount($business, CashAccount::TYPE_CASHBOX)->getKey(),
    ])->assertRedirect();

    expect($row->fresh()->status)->toBe(InstallmentRow::STATUS_PARTIAL);
    get("/businesses/{$business->getKey()}/installments/{$plan->getKey()}")->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.outstanding_amount', '15.0000')
            ->where('plan.remaining_amount', '90.0000'));
});

test('collecting more than the row outstanding or on a closed plan is refused', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice, ['installment_count' => 4, 'start_date' => '2026-12-01']);
    $row = $plan->rows()->orderBy('number')->firstOrFail();
    $payload = [
        'payment_method_id' => insMethod($business, 'cash')->getKey(),
        'cash_account_id' => insAccount($business, CashAccount::TYPE_CASHBOX)->getKey(),
    ];

    postJson("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/rows/{$row->getKey()}/collect",
        array_merge($payload, ['amount' => '25.0100']))->assertStatus(422)
        ->assertJsonValidationErrors('amount');
    expect(Payment::query()->where('business_id', $business->getKey())->count())->toBe(0);

    patch("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/cancel")->assertRedirect();
    postJson("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/rows/{$row->getKey()}/collect",
        array_merge($payload, ['amount' => '25.0000']))->assertStatus(422)
        ->assertJsonValidationErrors('amount');
    expect(Payment::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

test('the cashier cannot collect an installment row', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    $plan = insCreatePlan($business, $invoice);
    $row = $plan->rows()->orderBy('number')->firstOrFail();

    actingAs($cashier);
    post("/businesses/{$business->getKey()}/installments/{$plan->getKey()}/rows/{$row->getKey()}/collect", [
        'amount' => '25.0000',
        'payment_method_id' => insMethod($business, 'cash')->getKey(),
        'cash_account_id' => insAccount($business, CashAccount::TYPE_CASHBOX)->getKey(),
    ])->assertForbidden();
});

test('the installments index paginates, searches, filters overdue and shows the next installment', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);
    // Rows due from 2026-11-01: the first is overdue at 2026-12-05.
    insCreatePlan($business, $invoice, ['installment_count' => 4, 'start_date' => '2026-10-01']);

    get("/businesses/{$business->getKey()}/installments")->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('plans.data.0.remaining_amount', '100.0000')
            ->where('plans.data.0.next_installment.amount', '25.0000')
            ->where('plans.data.0.next_installment.due_date', '2026-11-01')
            ->where('canCreate', true)
            ->has('plans.links'));

    get("/businesses/{$business->getKey()}/installments?overdue=1")->assertOk()
        ->assertInertia(fn ($page) => $page->has('plans.data', 1));
    get("/businesses/{$business->getKey()}/installments?status=completed")->assertOk()
        ->assertInertia(fn ($page) => $page->has('plans.data', 0));
    get("/businesses/{$business->getKey()}/installments?q=".urlencode((string) $invoice->document_number))->assertOk()
        ->assertInertia(fn ($page) => $page->has('plans.data', 1));
    get("/businesses/{$business->getKey()}/installments?q=no-such-customer")->assertOk()
        ->assertInertia(fn ($page) => $page->has('plans.data', 0));
});

test('the invoice search finds posted invoices by number or customer with a balance', function (): void {
    [$business, $owner, $cashier, $manager, $product, $piece, $warehouse, $customer] = insBusiness();
    insBuy($business, $owner, $warehouse, $product, $piece);
    $invoice = insPostedInvoice($business, $customer, $warehouse, $product, $piece);

    get("/businesses/{$business->getKey()}/installments/invoice-search?q=".urlencode((string) $invoice->document_number))
        ->assertOk()
        ->assertJsonPath('invoices.0.id', (int) $invoice->getKey())
        ->assertJsonPath('invoices.0.outstanding_amount', '100.0000');
    get("/businesses/{$business->getKey()}/installments/invoice-search?q=no-match")
        ->assertOk()->assertJsonPath('invoices', []);
});
