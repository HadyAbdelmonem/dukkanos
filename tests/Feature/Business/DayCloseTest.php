<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\DayClose;
use App\Modules\Business\Models\DayCloseLine;
use App\Modules\Business\Models\EmployeeAdvance;
use App\Modules\Business\Models\EmployeeCustody;
use App\Modules\Business\Models\Expense;
use App\Modules\Business\Support\DayCloseCategory;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\CreateInternalTransferAction;
use App\Modules\Payments\Actions\DispatchInternalTransferAction;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\get;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-03 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * E9.13/E9.14 — the day close. A business with a cashbox
 * (opening 0) and a bank (opening 1000.00), a customer (terms
 * 0), a POSTED-able product (10.00, tax exempt), and a cashier,
 * an accountant and a manager. Time is pinned to 2026-12-03
 * noon, so the Cairo day boundaries are exact.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: Warehouse, 6: Customer, 7: Product, 8: Unit, 9: CashAccount, 10: CashAccount}
 */
function dclBusiness(string $cashboxOpening = '0.0000'): array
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

    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => $cashboxOpening,
    ]);
    $bank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'opening_balance' => '1000.0000',
    ]);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل قفل اليوم',
        'phone' => '01001234567',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece, $cashbox, $bank];
}

/** A draft invoice for 10 pieces (100.00, tax exempt). */
function dclDraft(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece): int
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

    return (int) $response->json('invoice.id');
}

/** A cash sale of 100.00 paid into the cashbox (a sale_receipt). */
function dclCashSale(Business $business, User $owner, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, CashAccount $cashbox): SalesInvoice
{
    $invoiceId = dclDraft($business, $warehouse, $customer, $product, $piece);

    actingAs($owner);

    $cashMethod = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) $cashMethod->getKey(),
            'cash_account_id' => (int) $cashbox->getKey(),
            'amount' => '100.0000',
        ]],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A credit sale of 100.00 (no receipt at sale time). */
function dclCreditSale(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece): SalesInvoice
{
    $invoiceId = dclDraft($business, $warehouse, $customer, $product, $piece);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/**
 * A receipt of $amount into $account, allocated to $invoice when
 * given (a collection) and unallocated otherwise (an advance).
 */
function dclReceive(Business $business, User $owner, Customer $customer, ?SalesInvoice $invoice, string $amount, string $key, CashAccount $account, string $methodCode = 'instapay'): void
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $methodCode)
        ->firstOrFail();

    $allocations = $invoice === null ? [] : [[
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => $amount,
    ]];

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => $amount,
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $account->getKey(),
        'amount' => $amount,
        'external_reference' => 'DCL-REF-1',
    ]], $allocations, $key, $owner);
}

/** A customer refund of $amount out of the cashbox. */
function dclRefund(Business $business, User $owner, Customer $customer, string $amount, string $key, CashAccount $account): void
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => $amount,
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $account->getKey(),
        'amount' => $amount,
    ]], [], $key, $owner);
}

/** An expense of 500.00 accrued, 200.00 of it paid from $account. */
function dclExpense(Business $business, User $owner, CashAccount $account): void
{
    $rent = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '5210')
        ->firstOrFail();

    actingAs($owner);

    post("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => $rent->getKey(),
        'total_amount' => '500.0000',
        'tax_amount' => '0.0000',
        'incurred_at' => '2026-12-03',
    ])->assertRedirect();

    $expenseId = (int) Expense::query()->latest('id')->firstOrFail()->getKey();

    post("/businesses/{$business->getKey()}/expenses/{$expenseId}/pay", [
        'cash_account_id' => $account->getKey(),
        'amount' => '200.0000',
    ])->assertRedirect();
}

/**
 * An owner transaction of $amount on $account (other_income 4500 by default).
 *
 * @param  array<string, mixed>  $overrides
 */
function dclOwnerTx(Business $business, User $owner, CashAccount $account, array $overrides = []): void
{
    $income = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '4500')
        ->firstOrFail();

    actingAs($owner);

    $payload = array_merge([
        'kind' => 'other_income',
        'cash_account_id' => $account->getKey(),
        'gl_account_id' => $income->getKey(),
        'amount' => '300.0000',
        'occurred_at' => '2026-12-03',
    ], $overrides);

    post("/businesses/{$business->getKey()}/owner-transactions", $payload)->assertRedirect();
}

/** A direct transfer of $amount from $from to $to (both movements at once). */
function dclTransfer(Business $business, User $owner, CashAccount $from, CashAccount $to, string $amount): void
{
    $transfer = app(CreateInternalTransferAction::class)($business, [
        'from_account_id' => $from->getKey(),
        'to_account_id' => $to->getKey(),
        'amount' => $amount,
        'fee_amount' => '0.0000',
        'in_transit' => false,
    ], $owner);

    app(DispatchInternalTransferAction::class)($business, $transfer, $owner);
}

/**
 * The full day of test 1: a cash sale, a collection against an
 * older invoice, an unallocated receipt, an expense payout, an
 * owner drawing, other income, a transfer and a refund.
 */
function dclBigDay(Business $business, User $owner, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, CashAccount $cashbox, CashAccount $bank): void
{
    $older = dclCreditSale($business, $warehouse, $customer, $product, $piece);
    dclCashSale($business, $owner, $warehouse, $customer, $product, $piece, $cashbox);

    // The older invoice is backdated AFTER the cash sale posted,
    // or the F8.6 overdue rule would refuse the sale's checkout.
    $older->update(['posted_at' => CarbonImmutable::parse('2026-12-01 12:00:00')]);

    dclReceive($business, $owner, $customer, $older, '40.0000', 'dcl-collection-1', $bank);
    dclReceive($business, $owner, $customer, null, '25.0000', 'dcl-advance-1', $bank);
    dclExpense($business, $owner, $bank);
    dclOwnerTx($business, $owner, $bank, ['kind' => 'owner_drawing', 'amount' => '300.0000']);
    dclOwnerTx($business, $owner, $cashbox);
    dclTransfer($business, $owner, $cashbox, $bank, '50.0000');
    dclRefund($business, $owner, $customer, '20.0000', 'dcl-refund-1', $cashbox);
}

/** Creates (or refreshes) the close for 2026-12-03 as $user. */
function dclCreateClose(Business $business, User $user): int
{
    actingAs($user);

    $response = postJson("/businesses/{$business->getKey()}/day-closes", ['date' => '2026-12-03']);
    $response->assertCreated();

    return (int) $response->json('close.id');
}

/** The close's line for one account, keyed by cash_account_id. */
function dclLine(Business $business, int $closeId, CashAccount $account): DayCloseLine
{
    return DayCloseLine::query()
        ->where('day_close_id', $closeId)
        ->where('cash_account_id', $account->getKey())
        ->firstOrFail();
}

it('reconciles the day per account: opening plus every category equals the expected close (E9.13)', function (): void {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece, $cashbox, $bank] = dclBusiness();

    dclBigDay($business, $owner, $warehouse, $customer, $product, $piece, $cashbox, $bank);

    $closeId = dclCreateClose($business, $owner);

    $cashboxLine = dclLine($business, $closeId, $cashbox);
    $bankLine = dclLine($business, $closeId, $bank);

    // Cashbox: 0 + 100 sale + 300 other income − 50 transfer − 20 refund = 330.
    expect((string) $cashboxLine->opening_balance)->toBe('0.0000')
        ->and($cashboxLine->categoryTotal(DayCloseCategory::SALES_RECEIPTS))->toBe('100.0000')
        ->and($cashboxLine->categoryTotal(DayCloseCategory::OTHER_INCOME))->toBe('300.0000')
        ->and($cashboxLine->categoryTotal(DayCloseCategory::TRANSFERS_OUT))->toBe('-50.0000')
        ->and($cashboxLine->categoryTotal(DayCloseCategory::REFUNDS))->toBe('-20.0000')
        ->and((string) $cashboxLine->expected_close)->toBe('330.0000')
        // Categories read back in the canonical display order
        // (DayCloseCategory::CATEGORIES) — the stored JSON key
        // order is engine-dependent (MySQL re-sorts JSON keys),
        // so the model accessor imposes this order on read.
        ->and(array_keys((array) $cashboxLine->categories))->toBe([
            DayCloseCategory::SALES_RECEIPTS,
            DayCloseCategory::REFUNDS,
            DayCloseCategory::TRANSFERS_OUT,
            DayCloseCategory::OTHER_INCOME,
        ]);

    // Bank: 1000 + 40 collection + 25 advance − 200 expense − 300 drawing + 50 transfer = 615.
    expect((string) $bankLine->opening_balance)->toBe('1000.0000')
        ->and($bankLine->categoryTotal(DayCloseCategory::COLLECTIONS))->toBe('40.0000')
        ->and($bankLine->categoryTotal(DayCloseCategory::CUSTOMER_ADVANCES))->toBe('25.0000')
        ->and($bankLine->categoryTotal(DayCloseCategory::EXPENSES))->toBe('-200.0000')
        ->and($bankLine->categoryTotal(DayCloseCategory::DRAWINGS))->toBe('-300.0000')
        ->and($bankLine->categoryTotal(DayCloseCategory::TRANSFERS_IN))->toBe('50.0000')
        ->and((string) $bankLine->expected_close)->toBe('615.0000');

    // The expected close equals the F9.1 statement balance at end of day.
    expect(CashAccountMovement::balanceFor($cashbox->fresh()))->toBe('330.0000')
        ->and(CashAccountMovement::balanceFor($bank->fresh()))->toBe('615.0000');

    // Transfers sit on the transfer lines and on no revenue/expense line.
    expect($cashboxLine->categoryTotal(DayCloseCategory::OTHER_INCOME))->not->toBe('-50.0000')
        ->and($bankLine->categoryTotal(DayCloseCategory::EXPENSES))->not->toBe('50.0000');
});

it('summarizes custody and advance flows on their own lines (E9.13)', function (): void {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece, $cashbox, $bank] = dclBusiness('1000.0000');

    $employee = createUser();
    addMemberWithRole($employee, $business, RoleTemplates::TEMPLATE_CASHIER);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/custody", [
        'employee_id' => (int) $employee->getKey(),
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '150.0000',
        'issued_date' => '2026-12-03',
        'purpose' => 'مشتريات سوق',
    ])->assertCreated();

    $custodyId = (int) EmployeeCustody::query()->latest('id')->firstOrFail()->getKey();

    postJson("/businesses/{$business->getKey()}/custody/{$custodyId}/return", [
        'amount' => '60.0000',
    ])->assertOk();

    postJson("/businesses/{$business->getKey()}/advances", [
        'employee_id' => (int) $employee->getKey(),
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '100.0000',
        'issued_date' => '2026-12-03',
        'installments' => [
            ['due_date' => '2026-12-10', 'amount' => '60.0000'],
            ['due_date' => '2026-12-20', 'amount' => '40.0000'],
        ],
    ])->assertCreated();

    $advanceId = (int) EmployeeAdvance::query()->latest('id')->firstOrFail()->getKey();

    postJson("/businesses/{$business->getKey()}/advances/{$advanceId}/repay", [
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '40.0000',
        'repaid_at' => '2026-12-03',
    ])->assertCreated();

    $closeId = dclCreateClose($business, $owner);
    $line = dclLine($business, $closeId, $cashbox);

    // 1000 − 150 custody + 60 return − 100 advance + 40 repayment = 850.
    expect((string) $line->opening_balance)->toBe('1000.0000')
        ->and($line->categoryTotal(DayCloseCategory::CUSTODY_ISSUED))->toBe('-150.0000')
        ->and($line->categoryTotal(DayCloseCategory::CUSTODY_RETURNED))->toBe('60.0000')
        ->and($line->categoryTotal(DayCloseCategory::EMPLOYEE_ADVANCES_ISSUED))->toBe('-100.0000')
        ->and($line->categoryTotal(DayCloseCategory::EMPLOYEE_ADVANCE_REPAYMENTS))->toBe('40.0000')
        ->and((string) $line->expected_close)->toBe('850.0000');
});

it('records actuals with per-account variance and locks the day (E9.13)', function (): void {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece, $cashbox, $bank] = dclBusiness();

    dclBigDay($business, $owner, $warehouse, $customer, $product, $piece, $cashbox, $bank);

    $closeId = dclCreateClose($business, $owner);

    actingAs($owner);

    // The cashbox counts exact; the bank is 50.00 short.
    patchJson("/businesses/{$business->getKey()}/day-closes/{$closeId}/actuals", [
        'actuals' => [
            ['cash_account_id' => (int) $cashbox->getKey(), 'actual_close' => '330.0000'],
            ['cash_account_id' => (int) $bank->getKey(), 'actual_close' => '565.0000'],
        ],
    ])->assertOk();

    expect((string) dclLine($business, $closeId, $cashbox)->variance)->toBe('0.0000')
        ->and((string) dclLine($business, $closeId, $bank)->variance)->toBe('-50.0000');

    postJson("/businesses/{$business->getKey()}/day-closes/{$closeId}/lock", [
        'note' => 'إقفال نهاية اليوم',
    ])->assertOk();

    $close = DayClose::query()->findOrFail($closeId);

    expect($close->status)->toBe(DayClose::STATUS_LOCKED)
        ->and($close->locked_by)->toBe((int) $owner->getKey())
        ->and($close->locked_at)->not->toBeNull()
        ->and($close->note)->toBe('إقفال نهاية اليوم');

    // A locked day cannot be recomputed or locked twice.
    postJson("/businesses/{$business->getKey()}/day-closes", ['date' => '2026-12-03'])->assertUnprocessable();
    postJson("/businesses/{$business->getKey()}/day-closes/{$closeId}/lock", [])->assertUnprocessable();
});

it('refuses backdated postings on a locked day unless the owner overrides, and audits the override (E9.13)', function (): void {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece, $cashbox, $bank] = dclBusiness();

    dclBigDay($business, $owner, $warehouse, $customer, $product, $piece, $cashbox, $bank);

    $closeId = dclCreateClose($business, $owner);

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/day-closes/{$closeId}/lock", [])->assertOk();

    $lockedDay = CarbonImmutable::parse('2026-12-03 10:00:00', 'Africa/Cairo');
    $nextDay = CarbonImmutable::parse('2026-12-04 10:00:00', 'Africa/Cairo');

    // A backdated movement is refused for the cashier at the movement seam.
    expect(fn () => app(RecordCashMovementAction::class)($business, $cashbox, 'in', '10.0000', 'EGP', 'other_income', 'test', '1', 'TEST-1', ['transaction_at' => $lockedDay], $cashier))
        ->toThrow(ValidationException::class);

    // And at the journal seam.
    $cashboxGl = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1110')->firstOrFail();
    $receivablesGl = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1210')->firstOrFail();

    expect(fn () => app(PostingService::class)->post(
        $business, 'test', 9001, 'TEST-9001', 'EGP', '1', $lockedDay,
        [
            ['gl_account_id' => (int) $cashboxGl->getKey(), 'debit' => '10.0000', 'credit' => '0.0000'],
            ['gl_account_id' => (int) $receivablesGl->getKey(), 'debit' => '0.0000', 'credit' => '10.0000'],
        ],
        null, $cashier,
    ))->toThrow(ValidationException::class);

    // The next day is open: the same movement passes for the cashier.
    $movement = app(RecordCashMovementAction::class)($business, $cashbox, 'in', '10.0000', 'EGP', 'other_income', 'test', '2', 'TEST-2', ['transaction_at' => $nextDay], $cashier);

    expect($movement->movement_type)->toBe('other_income');

    // The owner CAN post backdated — and the override is audited.
    $override = app(RecordCashMovementAction::class)($business, $cashbox, 'in', '10.0000', 'EGP', 'other_income', 'test', '3', 'TEST-3', ['transaction_at' => $lockedDay], $owner);

    expect($override->movement_type)->toBe('other_income');

    assertDatabaseHas('audit_logs', [
        'business_id' => $business->getKey(),
        'action' => 'day_close.backdated_override',
    ]);
});

it('freezes the snapshot on lock: a later backdated posting shows as drift, never rewrites the close (E9.13)', function (): void {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece, $cashbox, $bank] = dclBusiness();

    dclBigDay($business, $owner, $warehouse, $customer, $product, $piece, $cashbox, $bank);

    $closeId = dclCreateClose($business, $owner);

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/day-closes/{$closeId}/lock", [])->assertOk();

    app(RecordCashMovementAction::class)($business, $cashbox, 'in', '10.0000', 'EGP', 'other_income', 'test', '4', 'TEST-4', ['transaction_at' => CarbonImmutable::parse('2026-12-03 10:00:00', 'Africa/Cairo')], $owner);

    // The stored close is unchanged.
    expect((string) dclLine($business, $closeId, $cashbox)->expected_close)->toBe('330.0000');

    // The show page reports the drift.
    $response = get("/businesses/{$business->getKey()}/day-closes/{$closeId}");
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('hasDrift', true)
        ->where('drift', fn ($drift) => $drift->get((string) $cashbox->getKey())['drift'] === '10.0000'));
});

it('drills down from every total to the filtered movement ledger, scoped to the viewer (E9.14)', function (): void {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece, $cashbox, $bank] = dclBusiness();

    dclBigDay($business, $owner, $warehouse, $customer, $product, $piece, $cashbox, $bank);

    $closeId = dclCreateClose($business, $owner);

    actingAs($owner);

    $response = get("/businesses/{$business->getKey()}/day-closes/{$closeId}");
    $response->assertOk();

    $response->assertInertia(function ($page) use ($business, $cashbox) {
        $page->where('close.date', '2026-12-03')
            ->has('lines', 2)
            ->where('lines.0.categories.0.category', DayCloseCategory::SALES_RECEIPTS)
            ->where('lines.0.categories.0.total', '100.0000')
            ->where(
                'lines.0.categories.0.drill_down_url',
                "/businesses/{$business->getKey()}/cash/search?account_id={$cashbox->getKey()}&date_from=2026-12-03&date_to=2026-12-03&category=sales_receipts",
            );
    });

    // Following the sales-receipts link lists exactly the day's sale receipt.
    $search = get("/businesses/{$business->getKey()}/cash/search?account_id={$cashbox->getKey()}&date_from=2026-12-03&date_to=2026-12-03&category=sales_receipts");
    $search->assertOk();
    $search->assertInertia(fn ($page) => $page
        ->where('movements.data', fn ($rows) => count($rows) === 1 && $rows[0]['movement_type'] === 'customer_collection'));

    // A cashier scoped to the bank only can open the close (the
    // permission is tenant-scoped) but the cashbox drill-down
    // never shows the cashbox: every row belongs to the bank
    // (the F9.1 scoping — the invisible account filter is
    // ignored, the category filter with it).
    $scopedCashier = createUser();
    addMemberWithRole($scopedCashier, $business, RoleTemplates::TEMPLATE_CASHIER, cashAccountId: (int) $bank->getKey());

    actingAs($scopedCashier);
    get("/businesses/{$business->getKey()}/day-closes/{$closeId}")->assertOk();

    $scopedSearch = get("/businesses/{$business->getKey()}/cash/search?account_id={$cashbox->getKey()}&date_from=2026-12-03&date_to=2026-12-03&category=sales_receipts");
    $scopedSearch->assertOk();
    $scopedSearch->assertInertia(fn ($page) => $page->where('movements.data', fn ($rows) => count($rows) > 0 && $rows->every(fn ($row) => (int) $row['cash_account_id'] === (int) $bank->getKey())));

    // A user who is not a member cannot open the close at all
    // (the business itself is not accessible: 404).
    actingAs(createUser());
    get("/businesses/{$business->getKey()}/day-closes/{$closeId}")->assertNotFound();
});

it('maps every movement type to exactly one category, and skips only the opening balance (E9.13)', function (): void {
    foreach (CashAccountMovement::TYPES as $type) {
        if ($type === 'opening_balance') {
            expect(fn () => DayCloseCategory::forMovementType($type))->toThrow(InvalidArgumentException::class);

            continue;
        }

        $category = DayCloseCategory::forMovementType($type);

        expect($category)->toBeIn(DayCloseCategory::CATEGORIES);
        expect(DayCloseCategory::movementTypesFor($category))->toContain($type);
    }
});

it('refuses a future day and requires the lock permission', function (): void {
    [$business, $owner, $cashier, $accountant, $manager, $warehouse, $customer, $product, $piece, $cashbox, $bank] = dclBusiness();

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/day-closes", ['date' => '2026-12-04'])->assertUnprocessable();

    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/day-closes", ['date' => '2026-12-03'])->assertForbidden();

    $closeId = dclCreateClose($business, $owner);

    actingAs($cashier);
    patchJson("/businesses/{$business->getKey()}/day-closes/{$closeId}/actuals", [
        'actuals' => [['cash_account_id' => (int) $cashbox->getKey(), 'actual_close' => '0.0000']],
    ])->assertForbidden();
    postJson("/businesses/{$business->getKey()}/day-closes/{$closeId}/lock", [])->assertForbidden();
});
