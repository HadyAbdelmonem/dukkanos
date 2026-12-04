<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\ReversePaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoiceLine;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Tax\Models\WithholdingDeduction;
use App\Modules\Tax\Models\WithholdingRemittance;
use App\Modules\Tax\Models\WithholdingRule;
use App\Modules\Tax\Services\WithholdingService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with the chart, the mappings, fiscal periods for
 * 2026 + 2027, the default payment methods and one cashbox.
 * The pinned now is 2026-12-02 (Q4 2026), so the deductions
 * land in the quarter starting 2026-10-01.
 *
 * @return array{0: Business, 1: User, 2: CashAccount, 3: PaymentMethod}
 */
function whtBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2027, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    // Funded: supplier payments are cash OUT and the account
    // refuses a negative balance by default.
    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'currency' => 'EGP',
        'opening_balance' => '100000.0000',
    ]);

    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    return [$business, $owner, $cashbox, $method];
}

function whtRule(Business $business, string $category, string $rate, string $from, ?string $to = null, string $minimum = '300.0000'): WithholdingRule
{
    return WithholdingRule::query()->create([
        'business_id' => $business->getKey(),
        'category' => $category,
        'rate' => $rate,
        'effective_from' => $from,
        'effective_to' => $to,
        'minimum_amount' => $minimum,
        'is_active' => true,
    ]);
}

function whtAccount(Business $business, string $role): ChartOfAccount
{
    return AccountMappingResolver::accountFor($business, $role) ?? throw new RuntimeException("No account for role {$role}");
}

/**
 * @param  list<array{gl_account_id: int, debit: string, credit: string}>  $lines
 */
function whtPost(Business $business, User $actor, string $sourceType, int $sourceId, string $number, CarbonImmutable $at, array $lines): void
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

function whtPurchaseInvoice(Business $business, User $owner, Supplier $supplier, string $net, string $tax, string $number): PurchaseInvoice
{
    $total = (string) ((float) $net + (float) $tax);

    $invoice = PurchaseInvoice::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'document_number' => $number,
        'status' => PurchaseInvoice::STATUS_POSTED,
        'total_amount' => $total,
        'currency' => 'EGP',
        'posted_at' => '2026-12-01 10:00:00',
    ]);

    // The line factory defaults product_id to 1 (the literal-id
    // trap) — a real product + unit are required.
    $product = createProduct(['business_id' => $business->getKey()]);
    $unit = createUnit(['business_id' => $business->getKey()]);
    assignUnit($product, $unit);

    PurchaseInvoiceLine::factory()->create([
        'purchase_invoice_id' => $invoice->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'tax_amount' => $tax,
        'line_total' => $total,
    ]);

    $lines = [
        ['gl_account_id' => (int) whtAccount($business, 'inventory')->getKey(), 'debit' => $net, 'credit' => '0'],
        ['gl_account_id' => (int) whtAccount($business, 'payables')->getKey(), 'debit' => '0', 'credit' => $total],
    ];

    // A zero-tax invoice posts no VAT line (a line with both
    // sides zero is refused by the posting engine).
    if (BigDecimal::of($tax)->isPositive()) {
        $lines[] = ['gl_account_id' => (int) whtAccount($business, 'vat_input')->getKey(), 'debit' => $tax, 'credit' => '0'];
    }

    whtPost($business, $owner, 'purchase_invoice', (int) $invoice->getKey(), $number, CarbonImmutable::parse('2026-12-01 10:00:00'), $lines);

    return $invoice;
}

function whtSalesInvoice(Business $business, User $owner, Customer $customer, string $net, string $tax, string $number): SalesInvoice
{
    $total = (string) ((float) $net + (float) $tax);

    $invoice = SalesInvoice::factory()->create([
        'business_id' => $business->getKey(),
        'customer_id' => $customer->getKey(),
        'document_number' => $number,
        'status' => SalesInvoice::STATUS_POSTED,
        'subtotal_amount' => $net,
        'tax_amount' => $tax,
        'total_amount' => $total,
        'posted_at' => '2026-12-01 10:00:00',
    ]);

    whtPost($business, $owner, 'sales_invoice', (int) $invoice->getKey(), $number, CarbonImmutable::parse('2026-12-01 10:00:00'), [
        ['gl_account_id' => (int) whtAccount($business, 'receivables')->getKey(), 'debit' => $total, 'credit' => '0'],
        ['gl_account_id' => (int) whtAccount($business, 'sales')->getKey(), 'debit' => '0', 'credit' => $net],
        ['gl_account_id' => (int) whtAccount($business, 'vat_output')->getKey(), 'debit' => '0', 'credit' => $tax],
    ]);

    return $invoice;
}

/**
 * @param  array<string, mixed>  $data
 * @param  list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>  $splits
 * @param  list<array{allocatable_type: string, allocatable_id: int|string, allocated_amount: string}>  $allocations
 * @param  array{rule_id: int, base_amount?: string|null}|null  $withholding
 */
function whtPay(Business $business, User $actor, array $data, array $splits, array $allocations, ?array $withholding = null): Payment
{
    return app(RecordPaymentAction::class)(
        $business,
        $data,
        $splits,
        $allocations,
        (string) Str::uuid(),
        $actor,
        $withholding,
    );
}

/** @return list<array{code: string, side: string, amount: string}> */
function whtJournalLines(Business $business, string $sourceType, int $sourceId): array
{
    $entry = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', $sourceType)
        ->where('source_id', $sourceId)
        ->firstOrFail();

    return JournalEntryLine::query()
        ->where('journal_entry_id', $entry->getKey())
        ->orderBy('id')
        ->get()
        ->map(function (JournalEntryLine $line): array {
            $isDebit = BigDecimal::of($line->base_debit)->isPositive();
            $account = ChartOfAccount::query()->findOrFail($line->gl_account_id);

            return [
                'code' => $account->code,
                'side' => $isDebit ? 'debit' : 'credit',
                'amount' => (string) ($isDebit
                    ? BigDecimal::of($line->base_debit)->toScale(4)
                    : BigDecimal::of($line->base_credit)->toScale(4)),
            ];
        })
        ->all();
}

function whtJournalHas(Business $business, string $sourceType, int $sourceId, string $code, string $side, string $amount): bool
{
    foreach (whtJournalLines($business, $sourceType, $sourceId) as $line) {
        if ($line['code'] === $code && $line['side'] === $side && $line['amount'] === $amount) {
            return true;
        }
    }

    return false;
}

it('withholds 1% from a supplier payment', function (): void {
    [$business, $owner, $cashbox, $method] = whtBusiness();
    $rule = whtRule($business, WithholdingRule::CATEGORY_SUPPLIES, '1.00', '2026-01-01');
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $invoice = whtPurchaseInvoice($business, $owner, $supplier, '1000.0000', '140.0000', 'PINV-1');

    $payment = whtPay($business, $owner, [
        'payment_type' => Payment::TYPE_PAYMENT,
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'branch_id' => null,
        'total_amount' => '1140.0000',
        'currency' => 'EGP',
        'notes' => null,
        'refunds_payment_id' => null,
    ], [
        ['payment_method_id' => $method->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '1140.0000'],
    ], [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '1140.0000'],
    ], ['rule_id' => (int) $rule->getKey()]);

    // The base is the invoice net (1000) — the VAT is excluded —
    // so 1% withholds 10.00.
    $deduction = WithholdingDeduction::query()
        ->where('business_id', $business->getKey())
        ->where('payment_id', $payment->getKey())
        ->firstOrFail();

    expect($deduction->direction)->toBe(WithholdingDeduction::DIRECTION_PAYABLE)
        ->and($deduction->base_amount)->toBe('1000.0000')
        ->and($deduction->withheld_amount)->toBe('10.0000')
        ->and($deduction->status)->toBe(WithholdingDeduction::STATUS_PENDING)
        ->and($deduction->period_start->format('Y-m-d'))->toBe('2026-10-01');

    // The split carries the net cash (1140 − 10 = 1130).
    expect($payment->splits()->firstOrFail()->amount)->toBe('1130.0000');

    // The cash movement is the net cash out.
    $movement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $payment->getKey())
        ->firstOrFail();
    // The signed amount is negative for an outflow.
    expect($movement->signed_amount)->toBe('-1130.0000')
        ->and($movement->direction)->toBe(CashAccountMovement::DIRECTION_OUT);

    // The journal balances: Dr payables 1140 = Cr cash 1130 +
    // Cr withholding payable 10.
    expect(whtJournalHas($business, 'payment', (int) $payment->getKey(), '2110', 'debit', '1140.0000'))->toBeTrue()
        ->and(whtJournalHas($business, 'payment', (int) $payment->getKey(), '1110', 'credit', '1130.0000'))->toBeTrue()
        ->and(whtJournalHas($business, 'payment', (int) $payment->getKey(), '2420', 'credit', '10.0000'))->toBeTrue();

    expect((string) app(WithholdingService::class)->payableBalance($business)->toScale(4))->toBe('10.0000');
});

it('withholds 3% from a customer receipt and tracks the tax credit', function (): void {
    [$business, $owner, $cashbox, $method] = whtBusiness();
    $rule = whtRule($business, WithholdingRule::CATEGORY_SERVICES, '3.00', '2026-01-01');
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $invoice = whtSalesInvoice($business, $owner, $customer, '1000.0000', '140.0000', 'SINV-1');

    $payment = whtPay($business, $owner, [
        'payment_type' => Payment::TYPE_RECEIPT,
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'branch_id' => null,
        'total_amount' => '1140.0000',
        'currency' => 'EGP',
        'notes' => null,
        'refunds_payment_id' => null,
    ], [
        ['payment_method_id' => $method->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '1140.0000'],
    ], [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '1140.0000'],
    ], ['rule_id' => (int) $rule->getKey()]);

    $deduction = WithholdingDeduction::query()
        ->where('business_id', $business->getKey())
        ->where('payment_id', $payment->getKey())
        ->firstOrFail();

    expect($deduction->direction)->toBe(WithholdingDeduction::DIRECTION_RECEIVABLE)
        ->and($deduction->base_amount)->toBe('1000.0000')
        ->and($deduction->withheld_amount)->toBe('30.0000');

    // Dr cash 1110 + Dr withholding receivable 30 =
    // Cr receivables 1140.
    expect(whtJournalHas($business, 'payment', (int) $payment->getKey(), '1110', 'debit', '1110.0000'))->toBeTrue()
        ->and(whtJournalHas($business, 'payment', (int) $payment->getKey(), '1450', 'debit', '30.0000'))->toBeTrue()
        ->and(whtJournalHas($business, 'payment', (int) $payment->getKey(), '1210', 'credit', '1140.0000'))->toBeTrue();

    $summary = app(WithholdingService::class)->summary($business);
    expect($summary['receivable'])->toBe('30.0000')
        ->and($summary['pending_receivable'])->toBe('30.0000');
});

it('skips withholding below the rule minimum', function (): void {
    [$business, $owner, $cashbox, $method] = whtBusiness();
    $rule = whtRule($business, WithholdingRule::CATEGORY_SUPPLIES, '1.00', '2026-01-01');
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $invoice = whtPurchaseInvoice($business, $owner, $supplier, '200.0000', '0.0000', 'PINV-2');

    $payment = whtPay($business, $owner, [
        'payment_type' => Payment::TYPE_PAYMENT,
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'branch_id' => null,
        'total_amount' => '200.0000',
        'currency' => 'EGP',
        'notes' => null,
        'refunds_payment_id' => null,
    ], [
        ['payment_method_id' => $method->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '200.0000'],
    ], [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '200.0000'],
    ], ['rule_id' => (int) $rule->getKey()]);

    expect(WithholdingDeduction::query()->where('business_id', $business->getKey())->count())->toBe(0)
        ->and($payment->splits()->firstOrFail()->amount)->toBe('200.0000')
        ->and(whtJournalHas($business, 'payment', (int) $payment->getKey(), '2420', 'credit', '2.0000'))->toBeFalse();
});

it('refuses unsupported withholding combinations', function (): void {
    [$business, $owner, $cashbox, $method] = whtBusiness();
    $rule = whtRule($business, WithholdingRule::CATEGORY_SUPPLIES, '1.00', '2026-01-01');
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $invoice = whtPurchaseInvoice($business, $owner, $supplier, '1000.0000', '140.0000', 'PINV-3');

    $data = [
        'payment_type' => Payment::TYPE_PAYMENT,
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'branch_id' => null,
        'total_amount' => '1140.0000',
        'currency' => 'EGP',
        'notes' => null,
        'refunds_payment_id' => null,
    ];
    $split = ['payment_method_id' => $method->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '1140.0000'];
    $allocation = ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '1140.0000'];

    // Two splits: the withheld part cannot be assigned to one
    // cash account, so the combination is refused.
    $secondCashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'currency' => 'EGP',
    ]);
    $twoSplits = [
        $split,
        ['payment_method_id' => $method->getKey(), 'cash_account_id' => $secondCashbox->getKey(), 'amount' => '570.0000'],
    ];
    expect(fn () => whtPay($business, $owner, $data, $twoSplits, [$allocation], ['rule_id' => (int) $rule->getKey()]))
        ->toThrow(ValidationException::class);

    // A foreign currency: the withholding law is EGP-only.
    expect(fn () => whtPay($business, $owner, [...$data, 'currency' => 'USD'], [$split], [$allocation], ['rule_id' => (int) $rule->getKey()]))
        ->toThrow(ValidationException::class);

    // A payment to a customer is the wrong direction for a
    // payable rule (a refund is not a supplier payment).
    expect(fn () => whtPay($business, $owner, [...$data, 'party_type' => 'customer', 'party_id' => $customer->getKey()], [$split], [], ['rule_id' => (int) $rule->getKey()]))
        ->toThrow(ValidationException::class);

    // A rule not yet in force at the payment date.
    $futureRule = whtRule($business, WithholdingRule::CATEGORY_CONTRACTING, '1.00', '2027-01-01');
    expect(fn () => whtPay($business, $owner, $data, [$split], [$allocation], ['rule_id' => (int) $futureRule->getKey()]))
        ->toThrow(ValidationException::class);
});

it('records the certificate, remits the quarter and claims the credit', function (): void {
    [$business, $owner, $cashbox, $method] = whtBusiness();
    $payableRule = whtRule($business, WithholdingRule::CATEGORY_SUPPLIES, '1.00', '2026-01-01');
    $receivableRule = whtRule($business, WithholdingRule::CATEGORY_SERVICES, '3.00', '2026-01-01');
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $purchase = whtPurchaseInvoice($business, $owner, $supplier, '1000.0000', '140.0000', 'PINV-4');
    $sale = whtSalesInvoice($business, $owner, $customer, '1000.0000', '140.0000', 'SINV-2');

    $supplierPayment = whtPay($business, $owner, [
        'payment_type' => Payment::TYPE_PAYMENT,
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'branch_id' => null,
        'total_amount' => '1140.0000',
        'currency' => 'EGP',
        'notes' => null,
        'refunds_payment_id' => null,
    ], [
        ['payment_method_id' => $method->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '1140.0000'],
    ], [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $purchase->getKey(), 'allocated_amount' => '1140.0000'],
    ], ['rule_id' => (int) $payableRule->getKey()]);

    $customerReceipt = whtPay($business, $owner, [
        'payment_type' => Payment::TYPE_RECEIPT,
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'branch_id' => null,
        'total_amount' => '1140.0000',
        'currency' => 'EGP',
        'notes' => null,
        'refunds_payment_id' => null,
    ], [
        ['payment_method_id' => $method->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '1140.0000'],
    ], [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => $sale->getKey(), 'allocated_amount' => '1140.0000'],
    ], ['rule_id' => (int) $receivableRule->getKey()]);

    $payable = WithholdingDeduction::query()->where('payment_id', $supplierPayment->getKey())->firstOrFail();
    $receivable = WithholdingDeduction::query()->where('payment_id', $customerReceipt->getKey())->firstOrFail();

    // The certificate reference is recorded afterwards.
    actingAs($owner);
    patch(
        route('businesses.withholding-deductions.certificate', [$business->getKey(), $payable->getKey()]),
        ['certificate_number' => 'CERT-2026-001', 'certificate_date' => '2026-12-02'],
    )->assertRedirect();
    $payable->refresh();
    expect($payable->certificate_number)->toBe('CERT-2026-001')
        ->and($payable->certificate_date->format('Y-m-d'))->toBe('2026-12-02');

    // The remittance clears the payable balance.
    $response = post(
        route('businesses.withholding-deductions.remit', $business->getKey()),
        ['period_start' => '2026-10-01', 'cash_account_id' => $cashbox->getKey()],
    );
    $response->assertRedirect();
    $payable->refresh();
    expect($payable->status)->toBe(WithholdingDeduction::STATUS_REMITTED)
        ->and((string) app(WithholdingService::class)->payableBalance($business)->toScale(4))->toBe('0.0000');

    $remittance = WithholdingRemittance::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($remittance->total_amount)->toBe('10.0000')
        ->and(whtJournalHas($business, 'withholding_remittance', (int) $remittance->getKey(), '2420', 'debit', '10.0000'))->toBeTrue()
        ->and(whtJournalHas($business, 'withholding_remittance', (int) $remittance->getKey(), '1110', 'credit', '10.0000'))->toBeTrue();

    // The claim consumes the tax credit.
    post(
        route('businesses.withholding-deductions.claim', [$business->getKey(), $receivable->getKey()]),
    )->assertRedirect();
    $receivable->refresh();
    expect($receivable->status)->toBe(WithholdingDeduction::STATUS_CLAIMED)
        ->and((string) app(WithholdingService::class)->receivableBalance($business)->toScale(4))->toBe('0.0000')
        ->and(whtJournalHas($business, 'withholding_claim', (int) $receivable->getKey(), '5510', 'debit', '30.0000'))->toBeTrue()
        ->and(whtJournalHas($business, 'withholding_claim', (int) $receivable->getKey(), '1450', 'credit', '30.0000'))->toBeTrue();
});

it('reverses the withholding with the payment', function (): void {
    [$business, $owner, $cashbox, $method] = whtBusiness();
    $rule = whtRule($business, WithholdingRule::CATEGORY_SUPPLIES, '1.00', '2026-01-01');
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $invoice = whtPurchaseInvoice($business, $owner, $supplier, '1000.0000', '140.0000', 'PINV-5');

    $payment = whtPay($business, $owner, [
        'payment_type' => Payment::TYPE_PAYMENT,
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'branch_id' => null,
        'total_amount' => '1140.0000',
        'currency' => 'EGP',
        'notes' => null,
        'refunds_payment_id' => null,
    ], [
        ['payment_method_id' => $method->getKey(), 'cash_account_id' => $cashbox->getKey(), 'amount' => '1140.0000'],
    ], [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '1140.0000'],
    ], ['rule_id' => (int) $rule->getKey()]);

    $deduction = WithholdingDeduction::query()->where('payment_id', $payment->getKey())->firstOrFail();

    $reversal = app(ReversePaymentAction::class)($business, $payment, $owner);

    $deduction->refresh();
    expect($deduction->status)->toBe(WithholdingDeduction::STATUS_REVERSED)
        ->and(whtJournalHas($business, 'payment', (int) $reversal->getKey(), '2420', 'debit', '10.0000'))->toBeTrue()
        ->and((string) app(WithholdingService::class)->payableBalance($business)->toScale(4))->toBe('0.0000');
});

it('refuses the withholding pages to the cashier', function (): void {
    [$business, $owner] = whtBusiness();
    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get(route('businesses.withholding-deductions.index', $business->getKey()))->assertForbidden();
    get(route('businesses.withholding-rules.index', $business->getKey()))->assertForbidden();
});
