<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\Expense;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoiceLine;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\PurchaseReturnLine;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\SalesReturnLine;
use App\Modules\Tax\Actions\FileVatReturnAction;
use App\Modules\Tax\Models\VatReturn;
use App\Modules\Tax\Services\VatReturnService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * The F13.1 fixture. The documents are hand-built (factories +
 * PostingService) rather than driven through the posting
 * actions: the point here is the return service's arithmetic
 * and its reconciliation of the two sources, not the F7/F8
 * posting rules (those are covered by their own tests). Every
 * journal is balanced; every document has its real journal.
 *
 * The period is December 2026. All journals are created at
 * the pinned now (2026-12-02), so the GL side lands in
 * December; the documents' event dates are set explicitly.
 *
 * @return array{0: Business, 1: User}
 */
function vatBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2027, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    $business->settings()->firstOrFail()->update(['vat_enabled' => true]);

    TaxRate::query()->create([
        'business_id' => $business->getKey(),
        'name' => 'VAT 14%',
        'rate' => '14.00',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'is_active' => true,
    ]);

    return [$business, $owner];
}

function vatAccount(Business $business, string $role): ChartOfAccount
{
    return AccountMappingResolver::accountFor($business, $role) ?? throw new RuntimeException("No account for role {$role}");
}

function vatExpenseAccount(Business $business): ChartOfAccount
{
    return ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'like', '52%')
        ->orderBy('code')
        ->firstOrFail();
}

/**
 * @param  list<array{gl_account_id: int, debit: string, credit: string}>  $lines
 */
function vatPost(Business $business, User $actor, string $sourceType, int $sourceId, string $number, CarbonImmutable $at, array $lines): void
{
    app(PostingService::class)->post(
        $business,
        $sourceType,
        $sourceId,
        $number,
        'EGP',
        '1',
        $at,
        $lines,
        null,
        $actor,
    );
}

function vatSalesInvoice(Business $business, User $owner, string $net, string $tax, string $postedAt, string $number): SalesInvoice
{
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    $invoice = SalesInvoice::factory()->create([
        'business_id' => $business->getKey(),
        'customer_id' => $customer->getKey(),
        'document_number' => $number,
        'status' => SalesInvoice::STATUS_POSTED,
        'subtotal_amount' => $net,
        'tax_amount' => $tax,
        'total_amount' => (string) ((float) $net + (float) $tax),
        'posted_at' => $postedAt,
    ]);

    $at = CarbonImmutable::parse($postedAt);

    vatPost($business, $owner, 'sales_invoice', (int) $invoice->getKey(), $number, $at, [
        ['gl_account_id' => (int) vatAccount($business, 'receivables')->getKey(), 'debit' => (string) ((float) $net + (float) $tax), 'credit' => '0'],
        ['gl_account_id' => (int) vatAccount($business, 'sales')->getKey(), 'debit' => '0', 'credit' => $net],
        ['gl_account_id' => (int) vatAccount($business, 'vat_output')->getKey(), 'debit' => '0', 'credit' => $tax],
    ]);

    return $invoice;
}

function vatSalesReturn(Business $business, User $owner, string $net, string $tax, string $number): SalesReturn
{
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create(['business_id' => $business->getKey()]);

    $return = SalesReturn::factory()->create([
        'business_id' => $business->getKey(),
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'document_number' => $number,
        'status' => SalesReturn::STATUS_POSTED,
        'subtotal_amount' => $net,
        'tax_amount' => $tax,
        'total_amount' => (string) ((float) $net + (float) $tax),
    ]);

    vatPost($business, $owner, 'sales_return', (int) $return->getKey(), $number, CarbonImmutable::now(), [
        ['gl_account_id' => (int) vatAccount($business, 'sales')->getKey(), 'debit' => $net, 'credit' => '0'],
        ['gl_account_id' => (int) vatAccount($business, 'vat_output')->getKey(), 'debit' => $tax, 'credit' => '0'],
        ['gl_account_id' => (int) vatAccount($business, 'receivables')->getKey(), 'debit' => '0', 'credit' => (string) ((float) $net + (float) $tax)],
    ]);

    return $return;
}

function vatPurchaseInvoice(Business $business, User $owner, string $net, string $tax, string $postedAt, string $number): PurchaseInvoice
{
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $invoice = PurchaseInvoice::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'document_number' => $number,
        'status' => PurchaseInvoice::STATUS_POSTED,
        'total_amount' => (string) ((float) $net + (float) $tax),
        'posted_at' => $postedAt,
    ]);

    PurchaseInvoiceLine::factory()->create([
        'purchase_invoice_id' => $invoice->getKey(),
        'product_id' => $product->getKey(),
        'tax_amount' => $tax,
        'line_total' => (string) ((float) $net + (float) $tax),
        'allocated_freight_amount' => '0.0000',
    ]);

    $at = CarbonImmutable::parse($postedAt);

    vatPost($business, $owner, 'purchase_invoice', (int) $invoice->getKey(), $number, $at, [
        ['gl_account_id' => (int) vatAccount($business, 'inventory')->getKey(), 'debit' => $net, 'credit' => '0'],
        ['gl_account_id' => (int) vatAccount($business, 'vat_input')->getKey(), 'debit' => $tax, 'credit' => '0'],
        ['gl_account_id' => (int) vatAccount($business, 'payables')->getKey(), 'debit' => '0', 'credit' => (string) ((float) $net + (float) $tax)],
    ]);

    return $invoice;
}

function vatPurchaseReturn(Business $business, User $owner, string $net, string $tax, string $number): PurchaseReturn
{
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create(['business_id' => $business->getKey()]);

    $return = PurchaseReturn::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'document_number' => $number,
        'status' => PurchaseReturn::STATUS_POSTED,
        'total_amount' => (string) ((float) $net + (float) $tax),
    ]);

    PurchaseReturnLine::factory()->create([
        'purchase_return_id' => $return->getKey(),
        'product_id' => $product->getKey(),
        'tax_amount' => $tax,
        'line_total' => (string) ((float) $net + (float) $tax),
    ]);

    vatPost($business, $owner, 'purchase_return', (int) $return->getKey(), $number, CarbonImmutable::now(), [
        ['gl_account_id' => (int) vatAccount($business, 'payables')->getKey(), 'debit' => (string) ((float) $net + (float) $tax), 'credit' => '0'],
        ['gl_account_id' => (int) vatAccount($business, 'inventory')->getKey(), 'debit' => '0', 'credit' => $net],
        ['gl_account_id' => (int) vatAccount($business, 'vat_input')->getKey(), 'debit' => '0', 'credit' => $tax],
    ]);

    return $return;
}

function vatExpense(Business $business, User $owner, string $total, string $tax, string $incurredAt, string $number): Expense
{
    // Expense has no factory (like BackupPoint) — create directly.
    $expense = Expense::query()->create([
        'business_id' => $business->getKey(),
        'gl_account_id' => vatExpenseAccount($business)->getKey(),
        'expense_number' => $number,
        'incurred_at' => $incurredAt,
        'total_amount' => $total,
        'tax_amount' => $tax,
        'currency' => 'EGP',
        'status' => Expense::STATUS_UNPAID,
        'created_by' => $owner->getKey(),
    ]);

    $net = (string) ((float) $total - (float) $tax);
    $at = CarbonImmutable::parse($incurredAt);

    vatPost($business, $owner, 'expense', (int) $expense->getKey(), $number, $at, [
        ['gl_account_id' => (int) vatExpenseAccount($business)->getKey(), 'debit' => $net, 'credit' => '0'],
        ['gl_account_id' => (int) vatAccount($business, 'vat_input')->getKey(), 'debit' => $tax, 'credit' => '0'],
        ['gl_account_id' => (int) vatAccount($business, 'expense_payables')->getKey(), 'debit' => '0', 'credit' => $total],
    ]);

    return $expense;
}

/** @return array<string, mixed> */
function vatCompute(Business $business, string $from = '2026-12-01', string $to = '2027-01-01'): array
{
    return app(VatReturnService::class)->compute(
        $business,
        CarbonImmutable::parse($from),
        CarbonImmutable::parse($to),
    );
}

it('ties the return to the tax sub-ledger and the GL', function () {
    [$business, $owner] = vatBusiness();

    vatSalesInvoice($business, $owner, '1000.0000', '140.0000', '2026-12-05 10:00:00', 'INV-0001');
    vatSalesReturn($business, $owner, '100.0000', '14.0000', 'SR-0001');
    vatPurchaseInvoice($business, $owner, '500.0000', '70.0000', '2026-12-10 10:00:00', 'PUR-0001');
    vatPurchaseReturn($business, $owner, '50.0000', '7.0000', 'PR-0001');
    vatExpense($business, $owner, '114.0000', '14.0000', '2026-12-12 10:00:00', 'EXP-0001');

    $computed = vatCompute($business);

    expect($computed['output']['total'])->toBe('126.0000')
        ->and($computed['input']['total'])->toBe('77.0000')
        ->and($computed['net_payable'])->toBe('49.0000')
        ->and($computed['carried_forward_in'])->toBe('0.0000')
        ->and($computed['carried_forward_out'])->toBe('0.0000')
        ->and($computed['gl']['output'])->toBe('126.0000')
        ->and($computed['gl']['input'])->toBe('77.0000')
        ->and($computed['differences']['output'])->toBe('0.0000')
        ->and($computed['differences']['input'])->toBe('0.0000')
        ->and($computed['reconciled'])->toBeTrue()
        ->and($computed['unmatched_gl_lines'])->toBe([]);
});

it('uses the rate in force at each document date (E13.1)', function () {
    [$business, $owner] = vatBusiness();

    // A rate change mid-month: 14% closes on Dec 14, 15% opens Dec 15.
    TaxRate::query()->where('business_id', $business->getKey())->update(['effective_to' => '2026-12-14']);
    TaxRate::query()->create([
        'business_id' => $business->getKey(),
        'name' => 'VAT 15%',
        'rate' => '15.00',
        'effective_from' => '2026-12-15',
        'effective_to' => null,
        'is_active' => true,
    ]);

    vatSalesInvoice($business, $owner, '1000.0000', '140.0000', '2026-12-05 10:00:00', 'INV-0001');
    vatSalesInvoice($business, $owner, '1000.0000', '150.0000', '2026-12-20 10:00:00', 'INV-0002');

    $computed = vatCompute($business);

    /** @var list<array{rate: string|null, label: string, net: string, tax: string}> $byRateRows */
    $byRateRows = $computed['output']['by_rate'];
    $byRate = collect($byRateRows)->keyBy('rate');

    expect($byRate['14.00']['tax'])->toBe('140.0000')
        ->and($byRate['15.00']['tax'])->toBe('150.0000')
        ->and($computed['output']['total'])->toBe('290.0000');
});

it('carries excess input tax to the next month', function () {
    [$business, $owner] = vatBusiness();

    vatPurchaseInvoice($business, $owner, '500.0000', '70.0000', '2026-12-10 10:00:00', 'PUR-0001');

    $december = vatCompute($business);

    expect($december['net_payable'])->toBe('0.0000')
        ->and($december['carried_forward_out'])->toBe('70.0000');

    // File December so the credit carries into January.
    app(FileVatReturnAction::class)($business, CarbonImmutable::parse('2026-12-01'), $owner);

    vatSalesInvoice($business, $owner, '1000.0000', '140.0000', '2027-01-05 10:00:00', 'INV-0001');

    $january = app(VatReturnService::class)->compute(
        $business,
        CarbonImmutable::parse('2027-01-01'),
        CarbonImmutable::parse('2027-02-01'),
    );

    expect($january['carried_forward_in'])->toBe('70.0000')
        ->and($january['net_payable'])->toBe('70.0000')
        ->and($january['carried_forward_out'])->toBe('0.0000');
});

it('flags a manual journal on a VAT account as unmatched', function () {
    [$business, $owner] = vatBusiness();

    vatSalesInvoice($business, $owner, '1000.0000', '140.0000', '2026-12-05 10:00:00', 'INV-0001');

    // A manual journal touching vat_output with no document.
    vatPost($business, $owner, 'manual', 999001, 'MAN-0001', CarbonImmutable::parse('2026-12-15 10:00:00'), [
        ['gl_account_id' => (int) vatAccount($business, 'receivables')->getKey(), 'debit' => '50.0000', 'credit' => '0'],
        ['gl_account_id' => (int) vatAccount($business, 'vat_output')->getKey(), 'debit' => '0', 'credit' => '50.0000'],
    ]);

    $computed = vatCompute($business);

    expect($computed['gl']['output'])->toBe('190.0000')
        ->and($computed['differences']['output'])->toBe('50.0000')
        ->and($computed['reconciled'])->toBeFalse()
        ->and($computed['unmatched_gl_lines'])->toHaveCount(1)
        ->and($computed['unmatched_gl_lines'][0]['source_type'])->toBe('manual')
        ->and($computed['unmatched_gl_lines'][0]['credit'])->toBe('50.0000');
});

it('freezes a filed return and refuses a second filing', function () {
    [$business, $owner] = vatBusiness();

    vatSalesInvoice($business, $owner, '1000.0000', '140.0000', '2026-12-05 10:00:00', 'INV-0001');

    $filed = app(FileVatReturnAction::class)($business, CarbonImmutable::parse('2026-12-01'), $owner);

    expect($filed->status)->toBe(VatReturn::STATUS_FILED)
        ->and($filed->net_payable)->toBe('140.0000');

    // A new invoice into the same month must not change the filed return.
    vatSalesInvoice($business, $owner, '1000.0000', '140.0000', '2026-12-25 10:00:00', 'INV-0002');

    expect($filed->fresh()->net_payable)->toBe('140.0000')
        ->and($filed->fresh()->output_vat)->toBe('140.0000');

    // A second filing for the same period is refused.
    actingAs($owner);

    post("/businesses/{$business->getKey()}/vat-returns/file", ['period_start' => '2026-12-01'])
        ->assertSessionHasErrors('period_start');
});

it('is tax.manage only and shows the disabled state when VAT is off', function () {
    [$business, $owner] = vatBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/vat-returns")->assertForbidden();

    $business->settings()->firstOrFail()->update(['vat_enabled' => false]);
    actingAs($owner);

    get("/businesses/{$business->getKey()}/vat-returns")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('vatEnabled', false));
});

it('reconciles the original, return and remaining reversal in their VAT periods', function (int $day, bool $purchase, bool $sameMonth, bool $hasReturn) {
    [$business, $owner] = vatBusiness();
    $sent = sprintf('2026-12-%02d 12:00:00', $day);
    CarbonImmutable::setTestNow($sent);
    $invoice = $purchase
        ? vatPurchaseInvoice($business, $owner, '100', '14', $sent, 'INV-QA')
        : vatSalesInvoice($business, $owner, '100', '14', $sent, 'INV-QA');
    if (! $purchase) {
        SalesInvoiceLine::factory()->create([
            'sales_invoice_id' => $invoice->id,
            'product_id' => createProduct(['business_id' => $business->id])->id,
            'unit_id' => createUnit(['business_id' => $business->id])->id,
            'unit_quantity' => '1', 'base_quantity' => '1', 'conversion_factor_snapshot' => '1',
            'unit_price' => '100', 'tax_class' => 'standard', 'tax_amount' => '14', 'line_total' => '114',
        ]);
    } else {
        $invoice->lines()->update(['tax_class' => 'standard']);
    }
    if ($hasReturn) {
        $return = $purchase
            ? vatPurchaseReturn($business, $owner, '25', '3.5', 'RT-QA')
            : vatSalesReturn($business, $owner, '25', '3.5', 'RT-QA');
        if ($purchase) {
            $return->update(['purchase_invoice_id' => $invoice->id]);
            $return->lines()->update(['tax_class' => 'standard']);
        } else {
            $return->update(['sales_invoice_id' => $invoice->id]);
            SalesReturnLine::factory()->create([
                'sales_return_id' => $return->id,
                'product_id' => $invoice->lines()->first()->product_id,
                'unit_id' => $invoice->lines()->first()->unit_id,
                'unit_quantity' => '0.25', 'base_quantity' => '0.25', 'conversion_factor_snapshot' => '1',
                'cost_snapshot' => '0', 'value_amount' => '25', 'cost_amount' => '0',
                'tax_class' => 'standard', 'tax_amount' => '3.5', 'line_total' => '28.5',
            ]);
        }
    }
    $effective = CarbonImmutable::parse($sameMonth ? '2026-12-23 12:00:00' : '2027-01-01 00:00:00');
    CarbonImmutable::setTestNow($effective);
    $base = $hasReturn ? '75' : '100';
    $tax = $hasReturn ? '10.5' : '14';
    $gross = $hasReturn ? '85.5' : '114';
    $account = fn (string $role) => (int) vatAccount($business, $role)->id;
    $dr = fn (string $role, string $value) => ['gl_account_id' => $account($role), 'debit' => $value, 'credit' => '0'];
    $cr = fn (string $role, string $value) => ['gl_account_id' => $account($role), 'debit' => '0', 'credit' => $value];
    vatPost($business, $owner, $purchase ? 'purchase_invoice_reversal' : 'sales_invoice_reversal', $invoice->id, 'INV-QA', $effective, $purchase
        ? [$dr('payables', $gross), $cr('inventory', $base), $cr('vat_input', $tax)]
        : [$cr('receivables', $gross), $dr('sales', $base), $dr('vat_output', $tax)]);
    $invoice->update(['status' => $purchase ? PurchaseInvoice::STATUS_CANCELLED_BY_REVERSAL : SalesInvoice::STATUS_CANCELLED, 'cancelled_at' => $effective]);

    $side = $purchase ? 'input' : 'output';
    $key = $purchase ? 'purchase_cancellations' : 'sales_cancellations';
    $dec = vatCompute($business);
    $jan = vatCompute($business, '2027-01-01', '2027-02-01');
    $expected = $hasReturn ? '10.5000' : '14.0000';
    $event = $sameMonth ? $dec : $jan;
    expect($dec[$side]['total'])->toBe($sameMonth ? '0.0000' : $expected)
        ->and($dec['class_breakdown'][$side]['standard']['tax'])->toBe($sameMonth ? '0.0000' : $expected)
        ->and($jan[$side]['total'])->toBe($sameMonth ? '0.0000' : '-'.$expected)
        ->and($jan['class_breakdown'][$side]['standard']['tax'])->toBe($sameMonth ? '0.0000' : '-'.$expected)
        ->and($event[$side]['documents'][$key][0]['tax'])->toBe('-'.$expected)
        ->and($dec['unmatched_gl_lines'])->toBe([])
        ->and($jan['unmatched_gl_lines'])->toBe([])
        ->and($dec['reconciled'])->toBeTrue()
        ->and($jan['reconciled'])->toBeTrue();
})->with(function () {
    foreach ([true, false] as $purchase) {
        foreach ([true, false] as $sameMonth) {
            foreach ([true, false] as $hasReturn) {
                foreach (range(3, 7) as $day) {
                    yield [$day, $purchase, $sameMonth, $hasReturn];
                }
            }
        }
    }
});
