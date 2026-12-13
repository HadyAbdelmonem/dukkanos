<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\ReverseJournalEntryAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Business\Models\EmployeeAdvance;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-10 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * The F11.3 fixture. Documents are created in two batches
 * by re-pinning test-now, so the as-of views can tell them
 * apart: Dec 3 (the bulk) and Dec 8 (one more credit sale
 * + one receipt). Every opening balance is zero, so every
 * figure comes from a posted document.
 *
 * Dec 3: capital injection 500 into the cashbox; purchase
 * invoice 10×6 = 60 unpaid; credit sale 5×10 = 50 unpaid;
 * customer receipt 100 unapplied; supplier payment 50
 * unapplied; received cheque 40 settling 40 of the credit
 * sale; issued cheque 40 settling 40 of the purchase
 * invoice; custody 70 issued from the cashbox; advance 90
 * issued from the cashbox, 30 repaid.
 * Dec 8: credit sale 2×10 = 20; receipt 10 against the
 * first credit sale.
 *
 * As of Dec 9: receivables 20, payables 20, inventory 18,
 * customer advances 100, supplier advances 50, cheques
 * 40/40, cashbox 430, bank 0, custody 70, advances 60.
 * As of Dec 5: receivables 10, cashbox 420, the rest as
 * above (inventory + cheques are current-only).
 *
 * @return array<int, mixed>
 */
function rcnBusiness(): array
{
    CarbonImmutable::setTestNow('2026-12-03 12:00:00');

    [$p1, $piece] = conversionProduct();
    $business = $p1->business;
    $owner = auth()->user();

    $p1->update(['tax_class' => 'exempt']);
    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $p1->getKey(),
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

    // No separate stock receipt: posting the purchase
    // invoice below receives the 10 units (F7.3).
    app(SeedDefaultPaymentMethodsAction::class)($business);

    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '0.0000',
    ]);
    $bank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'opening_balance' => '0.0000',
    ]);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل المطابقة',
        'phone' => '01001234567',
        'credit_limit' => '10000.0000',
        // 30-day terms: the Dec 3 invoice is not overdue on
        // Dec 8, so the second credit sale needs no manager
        // approval (F8.6 credit control).
        'payment_terms_days' => 30,
    ]);
    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'payment_terms_days' => 30,
    ]);

    $employee = createUser();
    addMemberWithRole($employee, $business, RoleTemplates::TEMPLATE_WAREHOUSE);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER, cashAccountId: (int) $cashbox->getKey());

    actingAs($owner);

    // Capital injection 500 into the cashbox.
    $capital = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '3100')
        ->firstOrFail();
    post("/businesses/{$business->getKey()}/owner-transactions", [
        'kind' => 'capital_injection',
        'cash_account_id' => (int) $cashbox->getKey(),
        'gl_account_id' => (int) $capital->getKey(),
        'amount' => '500.0000',
        'occurred_at' => '2026-12-03',
    ])->assertRedirect();

    // Purchase invoice 10×6 = 60, unpaid.
    $purchase = rcnPurchase($business, $supplier, $warehouse, $p1);

    // Credit sale 5×10 = 50, unpaid.
    $sale = rcnCreditSale($business, $warehouse, $customer, $p1, $piece, '5');

    // Customer receipt 100, unapplied (an advance).
    rcnReceive($business, $owner, $customer, null, '100.0000', 'rcn-adv-1', $cashbox, 'cash', 'RCN-REF-1');

    // Supplier payment 50, unapplied (a supplier advance).
    rcnPaySupplier($business, $owner, $supplier, '50.0000', 'rcn-sup-adv-1', $cashbox, 'cash', 'RCN-REF-2');

    // Received cheque 40, settling 40 of the credit sale.
    post("/businesses/{$business->getKey()}/cheques", [
        'direction' => 'received',
        'customer_id' => (int) $customer->getKey(),
        'bank_name' => 'البنك الأهلي',
        'cheque_number' => '300001',
        'amount' => '40.0000',
        'received_at' => '2026-12-03',
        'due_date' => '2026-12-10',
        'allocations' => [[
            'invoice_id' => (int) $sale->getKey(),
            'amount' => '40.0000',
        ]],
    ])->assertRedirect();

    // Issued cheque 40, settling 40 of the purchase invoice.
    post("/businesses/{$business->getKey()}/cheques", [
        'direction' => 'issued',
        'supplier_id' => (int) $supplier->getKey(),
        'bank_name' => 'بنك مصر',
        'cheque_number' => '400001',
        'amount' => '40.0000',
        'issued_at' => '2026-12-03',
        'due_date' => '2026-12-10',
        'issued_from_account_id' => (int) $bank->getKey(),
        'allocations' => [[
            'invoice_id' => (int) $purchase->getKey(),
            'amount' => '40.0000',
        ]],
    ])->assertRedirect();

    // Custody 70 + advance 90 (30 repaid), both from the cashbox.
    postJson("/businesses/{$business->getKey()}/custody", [
        'employee_id' => (int) $employee->getKey(),
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '70.0000',
        'issued_date' => '2026-12-03',
        'purpose' => 'مشتريات سوق',
    ])->assertCreated();

    postJson("/businesses/{$business->getKey()}/advances", [
        'employee_id' => (int) $employee->getKey(),
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '90.0000',
        'issued_date' => '2026-12-03',
        'installments' => [
            ['due_date' => '2026-12-10', 'amount' => '60.0000'],
            ['due_date' => '2026-12-20', 'amount' => '30.0000'],
        ],
    ])->assertCreated();
    $advanceId = (int) EmployeeAdvance::query()->latest('id')->firstOrFail()->getKey();
    postJson("/businesses/{$business->getKey()}/advances/{$advanceId}/repay", [
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '30.0000',
        'repaid_at' => '2026-12-03',
    ])->assertCreated();

    // Dec 8 batch: one more credit sale + one receipt.
    CarbonImmutable::setTestNow('2026-12-08 12:00:00');
    actingAs($owner);
    rcnCreditSale($business, $warehouse, $customer, $p1, $piece, '2');
    rcnReceive($business, $owner, $customer, $sale, '10.0000', 'rcn-dec8-1', $cashbox, 'cash', 'RCN-REF-3');

    CarbonImmutable::setTestNow('2026-12-10 12:00:00');

    $branch2 = createBranch(['business_id' => $business->getKey()]);

    return [$business, $owner, $cashier, $employee, $branch, $branch2, $warehouse, $customer, $supplier, $p1, $cashbox, $bank, $sale, $purchase];
}

function rcnCreditSale(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity): SalesInvoice
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'branch_id' => (int) $warehouse->branch_id,
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => $quantity,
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

function rcnReceive(Business $business, User $owner, Customer $customer, ?SalesInvoice $invoice, string $amount, string $key, CashAccount $account, string $methodCode, string $reference): void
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
        'branch_id' => (int) $account->branch_id,
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $account->getKey(),
        'amount' => $amount,
        'external_reference' => $reference,
    ]], $allocations, $key, $owner);
}

function rcnPaySupplier(Business $business, User $owner, Supplier $supplier, string $amount, string $key, CashAccount $account, string $methodCode, string $reference): void
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $methodCode)
        ->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => $amount,
        'branch_id' => (int) $account->branch_id,
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $account->getKey(),
        'amount' => $amount,
        'external_reference' => $reference,
    ]], [], $key, $owner);
}

function rcnPurchase(Business $business, Supplier $supplier, Warehouse $warehouse, Product $product): PurchaseInvoice
{
    post("/businesses/{$business->getKey()}/purchasing/invoices", [
        'supplier_id' => (int) $supplier->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'branch_id' => null,
        'freight_amount' => '0',
        'freight_allocation' => 'by_value',
        'discount_amount' => '0',
        'is_tax_inclusive' => false,
        'notes' => null,
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '10',
            'unit_cost' => '6',
            'discount_amount' => '0',
        ]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();

    post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}/post", [
        'idempotency_key' => 'rcn-purchase-1',
    ])->assertRedirect();

    return $invoice->refresh();
}

/**
 * @return array<string, mixed>
 */
function rcnJson(Business $business, User $user, string $query = '?as_of=2026-12-09'): array
{
    actingAs($user);

    return getJson("/businesses/{$business->getKey()}/accounting/reconciliation{$query}")
        ->assertOk()
        ->json();
}

/**
 * The exceptions of one type from a center response.
 *
 * @param  array<string, mixed>  $data
 * @return list<array<string, mixed>>
 */
function rcnExceptions(array $data, string $type): array
{
    /** @var list<array<string, mixed>> $exceptions */
    $exceptions = $data['exceptions'] ?? [];

    return array_values(array_filter($exceptions, fn (array $exception): bool => ($exception['type'] ?? null) === $type));
}

/**
 * @param  array<string, mixed>  $data
 * @return array<string, array<string, mixed>>
 */
function rcnRows(array $data): array
{
    $rows = [];
    foreach ($data['rows'] as $row) {
        $rows[$row['key']] = $row;
    }

    return $rows;
}

it('ties every sub-ledger to its GL control account as of Dec 9 (E11.3)', function (): void {
    [$business, $owner] = rcnBusiness();
    $data = rcnJson($business, $owner);
    $rows = rcnRows($data);

    expect($data['as_of'])->toBe('2026-12-09')
        ->and($data['total_variance'])->toBe('0.0000')
        ->and($rows)->toHaveCount(11)
        ->and($rows['receivables']['sub_ledger'])->toBe('20.0000')
        ->and($rows['receivables']['gl'])->toBe('20.0000')
        ->and($rows['receivables']['variance'])->toBe('0.0000')
        ->and($rows['receivables']['status'])->toBe('matched')
        ->and($rows['payables']['sub_ledger'])->toBe('20.0000')
        ->and($rows['payables']['gl'])->toBe('20.0000')
        ->and($rows['inventory']['sub_ledger'])->toBe('18.0000')
        ->and($rows['inventory']['gl'])->toBe('18.0000')
        ->and($rows['inventory']['current_only'])->toBeTrue()
        ->and($rows['customer_advances']['sub_ledger'])->toBe('100.0000')
        ->and($rows['customer_advances']['gl'])->toBe('100.0000')
        ->and($rows['supplier_advances']['sub_ledger'])->toBe('50.0000')
        ->and($rows['supplier_advances']['gl'])->toBe('50.0000')
        ->and($rows['cheques_received']['sub_ledger'])->toBe('40.0000')
        ->and($rows['cheques_received']['gl'])->toBe('40.0000')
        ->and($rows['cheques_received']['current_only'])->toBeTrue()
        ->and($rows['cheques_issued']['sub_ledger'])->toBe('40.0000')
        ->and($rows['cheques_issued']['gl'])->toBe('40.0000')
        ->and($rows['cheques_issued']['current_only'])->toBeTrue()
        ->and($rows['cash_1110']['sub_ledger'])->toBe('430.0000')
        ->and($rows['cash_1110']['gl'])->toBe('430.0000')
        ->and($rows['cash_1110']['details'])->toHaveCount(1)
        ->and($rows['cash_1110']['details'][0]['balance'])->toBe('430.0000')
        ->and($rows['cash_1120']['sub_ledger'])->toBe('0.0000')
        ->and($rows['cash_1120']['gl'])->toBe('0.0000')
        ->and($rows['custody_1421']['sub_ledger'])->toBe('70.0000')
        ->and($rows['custody_1421']['gl'])->toBe('70.0000')
        ->and($rows['employee_advances']['sub_ledger'])->toBe('60.0000')
        ->and($rows['employee_advances']['gl'])->toBe('60.0000')
        ->and($data['exceptions'])->toBe([]);
});

it('excludes Dec 8 documents from the Dec 5 as-of view', function (): void {
    [$business, $owner] = rcnBusiness();
    $rows = rcnRows(rcnJson($business, $owner, '?as_of=2026-12-05'));

    expect($rows['receivables']['sub_ledger'])->toBe('10.0000')
        ->and($rows['receivables']['gl'])->toBe('10.0000')
        ->and($rows['cash_1110']['sub_ledger'])->toBe('420.0000')
        ->and($rows['cash_1110']['gl'])->toBe('420.0000')
        ->and($rows['inventory']['sub_ledger'])->toBe('18.0000')
        ->and($rows['inventory']['current_only'])->toBeTrue();
});

it('filters by branch and marks branchless ledgers unavailable', function (): void {
    [$business, $owner, , , , $branch2] = rcnBusiness();
    $rows = rcnRows(rcnJson($business, $owner, '?as_of=2026-12-09&branch_id='.(int) $branch2->getKey()));

    expect($rows['receivables']['sub_ledger'])->toBe('0.0000')
        ->and($rows['receivables']['gl'])->toBe('0.0000')
        ->and($rows['receivables']['status'])->toBe('matched')
        ->and($rows['payables']['sub_ledger'])->toBe('0.0000')
        ->and($rows['custody_1421']['status'])->toBe('unavailable')
        ->and($rows['employee_advances']['status'])->toBe('unavailable');
});

it('hides the bank balance from a cashier scoped to the cashbox only', function (): void {
    [$business, , $cashier] = rcnBusiness();
    $rows = rcnRows(rcnJson($business, $cashier));

    expect($rows['cash_1110']['details'][0]['balance'])->toBe('430.0000')
        ->and($rows['cash_1110']['details'][0]['restricted'])->toBeFalse()
        ->and($rows['cash_1120']['details'][0]['balance'])->toBeNull()
        ->and($rows['cash_1120']['details'][0]['restricted'])->toBeTrue()
        ->and($rows['cash_1120']['restricted'])->toBeTrue();
});

it('detects a posted invoice with no journal (E11.4 missing posting)', function (): void {
    [$business, $owner, , , , , , , , , , , $sale] = rcnBusiness();

    JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_invoice')
        ->where('source_id', $sale->getKey())
        ->delete();

    $data = rcnJson($business, $owner);
    $exceptions = rcnExceptions($data, 'missing_posting');

    expect($exceptions)->toHaveCount(1)
        ->and($exceptions[0]['source_type'])->toBe('sales_invoice')
        ->and($exceptions[0]['source_id'])->toBe((int) $sale->getKey())
        ->and($exceptions[0]['url'])->toContain("/sales/invoices/{$sale->getKey()}");
});

it('detects the same document posted twice (E11.4 duplicate posting)', function (): void {
    [$business, $owner, , , , , , , , , , , $sale] = rcnBusiness();

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_invoice')
        ->where('source_id', $sale->getKey())
        ->firstOrFail();

    // The same document posted twice: a manual journal with
    // the invoice's number AND its exact lines.
    $lines = JournalEntryLine::query()
        ->where('journal_entry_id', $journal->getKey())
        ->get()
        ->map(fn ($line) => [
            'gl_account_id' => (int) $line->gl_account_id,
            'debit' => (string) $line->debit,
            'credit' => (string) $line->credit,
        ])
        ->all();

    app(PostingService::class)->post(
        $business,
        'test_manual',
        999,
        (string) $journal->document_number,
        'EGP',
        '1.00000000',
        CarbonImmutable::parse('2026-12-09 12:00:00'),
        $lines,
        null,
        $owner,
    );

    $data = rcnJson($business, $owner);
    $exceptions = rcnExceptions($data, 'duplicate_posting');

    expect($exceptions)->toHaveCount(1)
        ->and($exceptions[0]['source_type'])->toBe('journal_entry')
        ->and($exceptions[0]['url'])->toContain('/accounting/journals/');
});

it('detects an allocation to a missing document (E11.4 orphan allocation)', function (): void {
    [$business, $owner] = rcnBusiness();

    $receipt = Payment::query()
        ->where('business_id', $business->getKey())
        ->where('idempotency_key', 'rcn-adv-1')
        ->firstOrFail();

    PaymentAllocation::query()->create([
        'payment_id' => $receipt->getKey(),
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => '999999',
        'allocated_amount' => '10.0000',
        'status' => PaymentAllocation::STATUS_ACTIVE,
    ]);

    $data = rcnJson($business, $owner);
    $exceptions = rcnExceptions($data, 'orphan_allocation');

    expect($exceptions)->toHaveCount(1)
        ->and($exceptions[0]['source_type'])->toBe('payment')
        ->and($exceptions[0]['source_id'])->toBe((int) $receipt->getKey());
});

it('detects allocations greater than the payment (E11.4 allocation exceeds payment)', function (): void {
    [$business, $owner, , , , , , , , , , , $sale] = rcnBusiness();

    $receipt = Payment::query()
        ->where('business_id', $business->getKey())
        ->where('idempotency_key', 'rcn-adv-1')
        ->firstOrFail();

    PaymentAllocation::query()->create([
        'payment_id' => $receipt->getKey(),
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => (string) $sale->getKey(),
        'allocated_amount' => '150.0000',
        'status' => PaymentAllocation::STATUS_ACTIVE,
    ]);

    $data = rcnJson($business, $owner);
    $exceptions = rcnExceptions($data, 'allocation_exceeds_payment');

    expect($exceptions)->toHaveCount(1)
        ->and($exceptions[0]['amount'])->toBe('50.0000');
});

it('detects a reversed payment whose journal is still posted (E11.4)', function (): void {
    [$business, $owner] = rcnBusiness();

    $receipt = Payment::query()
        ->where('business_id', $business->getKey())
        ->where('idempotency_key', 'rcn-adv-1')
        ->firstOrFail();
    $receipt->update(['status' => Payment::STATUS_REVERSED]);

    $data = rcnJson($business, $owner);
    $exceptions = rcnExceptions($data, 'reversed_payment_open_journal');

    expect($exceptions)->toHaveCount(1)
        ->and($exceptions[0]['source_id'])->toBe((int) $receipt->getKey());
});

it('detects a journal whose branch differs from its document branch (E11.4)', function (): void {
    [$business, $owner, , , , $branch2, , , , , , , $sale] = rcnBusiness();

    JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'sales_invoice')
        ->where('source_id', $sale->getKey())
        ->update(['branch_id' => (int) $branch2->getKey()]);

    $data = rcnJson($business, $owner);
    $exceptions = rcnExceptions($data, 'wrong_branch_mapping');

    expect($exceptions)->toHaveCount(1)
        ->and($exceptions[0]['source_type'])->toBe('journal_entry');
});

it('clears the reversed-payment exception once its journal is reversed (E11.5)', function (): void {
    [$business, $owner] = rcnBusiness();

    $receipt = Payment::query()
        ->where('business_id', $business->getKey())
        ->where('idempotency_key', 'rcn-adv-1')
        ->firstOrFail();
    $receipt->update(['status' => Payment::STATUS_REVERSED]);

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $receipt->getKey())
        ->firstOrFail();

    app(ReverseJournalEntryAction::class)($journal, CarbonImmutable::parse('2026-12-10 12:00:00'), $owner);

    $data = rcnJson($business, $owner);
    $exceptions = rcnExceptions($data, 'reversed_payment_open_journal');

    expect($exceptions)->toBe([]);
});

it('exposes no mutation route for the center (E11.5)', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route) => $route->uri())
        ->filter(fn ($uri) => str_contains($uri, 'accounting/reconciliation'))
        ->values()
        ->all();

    // Phase 18: the same read-only route is also registered
    // under the shop address /s/<slug> — one controller, no
    // mutation route in either registration.
    expect($routes)->toBe([
        'businesses/{business}/accounting/reconciliation',
        's/{shopSlug}/businesses/{business}/accounting/reconciliation',
    ]);
});

it('includes a 00:30 Cairo movement on the cash reconciliation page (D6)', function (): void {
    [$business, $owner, , , , , , , , , $cashbox] = rcnBusiness();

    // 00:30 Cairo on Dec 3 is 22:30 UTC on Dec 2 — the old
    // whereDate filter dropped it from a Dec 3 reconciliation.
    $movement = CashAccountMovement::query()->create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $cashbox->getKey(),
        'movement_number' => 'RCN-MOV-1',
        'direction' => 'in',
        'signed_amount' => '5.0000',
        'currency' => 'EGP',
        'movement_type' => 'adjustment',
        'source_type' => 'manual',
        'source_id' => 0,
        'transaction_at' => '2026-12-02 22:30:00',
        'recorded_at' => '2026-12-02 22:30:00',
        'posting_status' => CashAccountMovement::STATUS_POSTED,
        'created_by' => $owner->getKey(),
    ]);

    actingAs($owner);
    $reconciliation = CashReconciliation::query()->create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $cashbox->getKey(),
        'reconciliation_date' => '2026-12-03',
        'expected_closing' => '0.0000',
        'counted_closing' => '0.0000',
        'variance' => '0.0000',
        'status' => 'draft',
        'counted_by' => $owner->getKey(),
    ]);

    get("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/reconciliations/{$reconciliation->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/CashReconciliations/Show')
            ->where('movements', fn (Collection $movements) => $movements->contains('id', (int) $movement->getKey())));
});

it('refuses a future as-of date, a foreign branch, and a non-member', function (): void {
    [$business, $owner, , , , $branch2] = rcnBusiness();

    actingAs($owner);
    getJson("/businesses/{$business->getKey()}/accounting/reconciliation?as_of=2026-12-11")->assertUnprocessable();

    $foreign = Branch::factory()->create();
    getJson("/businesses/{$business->getKey()}/accounting/reconciliation?as_of=2026-12-09&branch_id=".(int) $foreign->getKey())->assertNotFound();

    $outsider = createUser();
    actingAs($outsider);
    getJson("/businesses/{$business->getKey()}/accounting/reconciliation?as_of=2026-12-09")->assertNotFound();
});
