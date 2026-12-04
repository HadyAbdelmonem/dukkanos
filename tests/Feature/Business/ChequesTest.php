<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/**
 * E9.8 — the cheque lifecycle. A business with a funded bank
 * account (opening 5000.00, EGP), a cashbox (1000.00), a USD
 * bank account (100.00), a customer with a POSTED sales invoice
 * (10 pieces at 10.00 + 14% = 114.00), a supplier with a POSTED
 * purchase invoice (100 pieces at 6.00 = 600.00), a cashier, an
 * accountant and a manager. The chart and the 2026 fiscal
 * periods are seeded so the cheque journals can post.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: CashAccount, 6: CashAccount, 7: CashAccount, 8: Customer, 9: Supplier, 10: SalesInvoice, 11: PurchaseInvoice, 12: Warehouse, 13: Product, 14: Unit}
 */
function chqBusiness(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['barcode' => '6221234567890', 'tax_class' => 'standard']);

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

    app(SeedDefaultPaymentMethodsAction::class)($business);

    $bank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'opening_balance' => '5000.0000',
    ]);
    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '1000.0000',
    ]);
    $usdBank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'currency' => 'USD',
        'opening_balance' => '100.0000',
    ]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey(), 'name' => 'عميل الشيكات']);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $purchaseInvoice = app(CreatePurchaseInvoiceAction::class)($business, [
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
    app(PostPurchaseInvoiceAction::class)($business, $purchaseInvoice->fresh(), 'chq-buy-'.$purchaseInvoice->getKey(), $owner);

    $salesInvoice = chqPostedInvoice($business, $customer, $warehouse, $product, $piece);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice, $purchaseInvoice, $warehouse, $product, $piece];
}

/** A posted credit invoice for 10 pieces (114.00 incl. 14% tax). */
function chqPostedInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece): SalesInvoice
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

/** The net debit − credit on the business's chart account for a code. */
function chqGlNet(Business $business, string $code): string
{
    $account = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();

    $debit = (string) JournalEntryLine::query()->where('gl_account_id', $account->getKey())->sum('debit');
    $credit = (string) JournalEntryLine::query()->where('gl_account_id', $account->getKey())->sum('credit');

    return (string) BigDecimal::of($debit)->minus(BigDecimal::of($credit))->toScale(4);
}

/** One journal's debit and credit on the account for a code. */
/** @return array{debit: string, credit: string} */
function chqLeg(Business $business, int $journalId, string $code): array
{
    $account = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();

    $line = JournalEntryLine::query()
        ->where('journal_entry_id', $journalId)
        ->where('gl_account_id', $account->getKey())
        ->first();

    if ($line === null) {
        return ['debit' => '0.0000', 'credit' => '0.0000'];
    }

    return ['debit' => (string) $line->debit, 'credit' => (string) $line->credit];
}

/**
 * Creates a received cheque as $user and returns the created
 * cheque id. $overrides replace the default payload.
 *
 * @param  array<string, mixed>  $overrides
 */
function chqCreateReceived(Business $business, User $user, Customer $customer, SalesInvoice $invoice, array $overrides = []): int
{
    actingAs($user);

    $payload = array_merge([
        'direction' => 'received',
        'customer_id' => (int) $customer->getKey(),
        'bank_name' => 'البنك الأهلي',
        'cheque_number' => '100001',
        'amount' => '114.0000',
        'received_at' => '2026-12-03',
        'due_date' => '2026-12-10',
        'allocations' => [[
            'invoice_id' => (int) $invoice->getKey(),
            'amount' => '114.0000',
        ]],
    ], $overrides);

    $response = post("/businesses/{$business->getKey()}/cheques", $payload);
    $response->assertRedirect();

    return (int) Cheque::query()->latest('id')->firstOrFail()->getKey();
}

/**
 * Creates an issued cheque as $user and returns the created
 * cheque id. $overrides replace the default payload.
 *
 * @param  array<string, mixed>  $overrides
 */
function chqCreateIssued(Business $business, User $user, Supplier $supplier, PurchaseInvoice $invoice, CashAccount $bank, array $overrides = []): int
{
    actingAs($user);

    $payload = array_merge([
        'direction' => 'issued',
        'supplier_id' => (int) $supplier->getKey(),
        'bank_name' => 'بنك مصر',
        'cheque_number' => '200001',
        'amount' => '600.0000',
        'issued_at' => '2026-12-03',
        'due_date' => '2026-12-10',
        'issued_from_account_id' => (int) $bank->getKey(),
        'allocations' => [[
            'invoice_id' => (int) $invoice->getKey(),
            'amount' => '600.0000',
        ]],
    ], $overrides);

    $response = post("/businesses/{$business->getKey()}/cheques", $payload);
    $response->assertRedirect();

    return (int) Cheque::query()->latest('id')->firstOrFail()->getKey();
}

/**
 * Runs a cheque transition as $user.
 *
 * @param  array<string, mixed>  $payload
 * @return TestResponse<JsonResponse>
 */
function chqTransition(Business $business, User $user, int $chequeId, string $transition, array $payload = []): TestResponse
{
    actingAs($user);

    // postJson: a refusal is a real 422 (a plain post() returns
    // 302 with errors), and a success is still a 302 redirect.
    return postJson("/businesses/{$business->getKey()}/cheques/{$chequeId}/{$transition}", $payload);
}

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-03 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('receives a cheque: Dr 1430 / Cr receivables, the invoice settles, no cash moves', function () {
    [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice] = chqBusiness();

    $id = chqCreateReceived($business, $owner, $customer, $salesInvoice);

    $cheque = Cheque::query()->findOrFail($id);

    expect($cheque->document_number)->toBe('CHR-0001')
        ->and($cheque->status)->toBe(Cheque::STATUS_IN_HAND)
        ->and($cheque->receipt_journal_entry_id)->not->toBeNull()
        ->and($salesInvoice->fresh()->outstandingAmount())->toBe('0.0000')
        ->and(CashAccountMovement::query()->where('source_type', 'cheque')->count())->toBe(0);

    $receipt = chqLeg($business, (int) $cheque->receipt_journal_entry_id, '1430');
    $receivables = chqLeg($business, (int) $cheque->receipt_journal_entry_id, '1210');

    expect($receipt)->toBe(['debit' => '114.0000', 'credit' => '0.0000'])
        ->and($receivables)->toBe(['debit' => '0.0000', 'credit' => '114.0000'])
        ->and(chqGlNet($business, '1430'))->toBe('114.0000')
        ->and(chqGlNet($business, '1210'))->toBe('0.0000');
});

it('deposits then collects a cheque: deposit is status-only, collect posts Dr bank / Cr 1430 and moves the cash', function () {
    [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice] = chqBusiness();

    $id = chqCreateReceived($business, $owner, $customer, $salesInvoice);

    chqTransition($business, $owner, $id, 'deposit', [
        'deposit_account_id' => (int) $bank->getKey(),
    ])->assertRedirect();

    $cheque = Cheque::query()->findOrFail($id);

    expect($cheque->status)->toBe(Cheque::STATUS_DEPOSITED)
        ->and($cheque->deposit_account_id)->toBe((int) $bank->getKey())
        ->and($cheque->settlement_journal_entry_id)->toBeNull()
        ->and(CashAccountMovement::query()->where('source_type', 'cheque')->count())->toBe(0)
        ->and(chqGlNet($business, '1430'))->toBe('114.0000');

    chqTransition($business, $owner, $id, 'collect')->assertRedirect();

    $cheque = Cheque::query()->findOrFail($id);

    expect($cheque->status)->toBe(Cheque::STATUS_COLLECTED)
        ->and($cheque->settlement_journal_entry_id)->not->toBeNull()
        ->and($salesInvoice->fresh()->outstandingAmount())->toBe('0.0000');

    $settlement = chqLeg($business, (int) $cheque->settlement_journal_entry_id, '1120');
    $collection = chqLeg($business, (int) $cheque->settlement_journal_entry_id, '1430');

    expect($settlement)->toBe(['debit' => '114.0000', 'credit' => '0.0000'])
        ->and($collection)->toBe(['debit' => '0.0000', 'credit' => '114.0000'])
        ->and(chqGlNet($business, '1430'))->toBe('0.0000')
        ->and(chqGlNet($business, '1120'))->toBe('114.0000');

    $movement = CashAccountMovement::query()->where('source_type', 'cheque')->firstOrFail();

    expect($movement->movement_type)->toBe('cheque_collection')
        ->and($movement->direction)->toBe(CashAccountMovement::DIRECTION_IN)
        ->and((string) $movement->signed_amount)->toBe('114.0000')
        ->and((string) CashAccountMovement::balanceFor($bank->fresh()))->toBe('5114.0000');
});

it('bounces a cheque: the receipt reverses, the receivable is restored, and an optional fee posts', function () {
    [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice] = chqBusiness();

    $id = chqCreateReceived($business, $owner, $customer, $salesInvoice);
    chqTransition($business, $owner, $id, 'deposit', [
        'deposit_account_id' => (int) $bank->getKey(),
    ])->assertRedirect();

    chqTransition($business, $owner, $id, 'bounce', [
        'reason' => 'رصيد غير كافٍ',
        'fee_amount' => '25.0000',
    ])->assertRedirect();

    $cheque = Cheque::query()->findOrFail($id);

    expect($cheque->status)->toBe(Cheque::STATUS_BOUNCED)
        ->and($cheque->settlement_journal_entry_id)->not->toBeNull()
        ->and($cheque->fee_journal_entry_id)->not->toBeNull()
        ->and((string) $cheque->bounce_fee_amount)->toBe('25.0000')
        ->and($salesInvoice->fresh()->outstandingAmount())->toBe('114.0000')
        ->and($cheque->allocations()->where('status', 'active')->count())->toBe(0);

    $settlement = chqLeg($business, (int) $cheque->settlement_journal_entry_id, '1210');
    $collection = chqLeg($business, (int) $cheque->settlement_journal_entry_id, '1430');

    expect($settlement)->toBe(['debit' => '114.0000', 'credit' => '0.0000'])
        ->and($collection)->toBe(['debit' => '0.0000', 'credit' => '114.0000'])
        ->and(chqGlNet($business, '1430'))->toBe('0.0000')
        ->and(chqGlNet($business, '1210'))->toBe('114.0000');

    $fee = chqLeg($business, (int) $cheque->fee_journal_entry_id, '5200');
    $feeBank = chqLeg($business, (int) $cheque->fee_journal_entry_id, '1120');

    expect($fee)->toBe(['debit' => '25.0000', 'credit' => '0.0000'])
        ->and($feeBank)->toBe(['debit' => '0.0000', 'credit' => '25.0000']);

    $feeMovement = CashAccountMovement::query()->where('movement_type', 'bank_fee')->firstOrFail();

    expect((string) $feeMovement->signed_amount)->toBe('-25.0000')
        ->and((string) CashAccountMovement::balanceFor($bank->fresh()))->toBe('4975.0000');

    // A bounce without a fee posts no fee journal and no fee movement.
    $secondId = chqCreateReceived($business, $owner, $customer, $salesInvoice, [
        'cheque_number' => '100002',
        'amount' => '50.0000',
        'allocations' => [],
    ]);
    chqTransition($business, $owner, $secondId, 'deposit', [
        'deposit_account_id' => (int) $bank->getKey(),
    ])->assertRedirect();
    chqTransition($business, $owner, $secondId, 'bounce', [
        'reason' => 'توقيع غير مطابق',
    ])->assertRedirect();

    $second = Cheque::query()->findOrFail($secondId);

    expect($second->status)->toBe(Cheque::STATUS_BOUNCED)
        ->and($second->fee_journal_entry_id)->toBeNull()
        ->and(CashAccountMovement::query()->where('movement_type', 'bank_fee')->count())->toBe(1);
});

it('returns a cheque from in hand: the receipt reverses and the invoice is outstanding again', function () {
    [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice] = chqBusiness();

    $id = chqCreateReceived($business, $owner, $customer, $salesInvoice);

    chqTransition($business, $owner, $id, 'return', [
        'reason' => 'أعاده العميل لاستبداله',
    ])->assertRedirect();

    $cheque = Cheque::query()->findOrFail($id);

    expect($cheque->status)->toBe(Cheque::STATUS_RETURNED)
        ->and($cheque->settlement_journal_entry_id)->not->toBeNull()
        ->and($salesInvoice->fresh()->outstandingAmount())->toBe('114.0000')
        ->and($cheque->allocations()->where('status', 'active')->count())->toBe(0)
        ->and(chqGlNet($business, '1430'))->toBe('0.0000')
        ->and(chqGlNet($business, '1210'))->toBe('114.0000');
});

it('endorses a cheque to a supplier: Dr payables / Cr 1430, the supplier settles, the customer stays settled', function () {
    [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice, $purchaseInvoice] = chqBusiness();

    $id = chqCreateReceived($business, $owner, $customer, $salesInvoice);

    chqTransition($business, $owner, $id, 'endorse', [
        'supplier_id' => (int) $supplier->getKey(),
        'allocations' => [[
            'invoice_id' => (int) $purchaseInvoice->getKey(),
            'amount' => '114.0000',
        ]],
    ])->assertRedirect();

    $cheque = Cheque::query()->findOrFail($id);

    expect($cheque->status)->toBe(Cheque::STATUS_ENDORSED)
        ->and($cheque->endorsed_to_supplier_id)->toBe((int) $supplier->getKey())
        ->and($cheque->settlement_journal_entry_id)->not->toBeNull()
        ->and($salesInvoice->fresh()->outstandingAmount())->toBe('0.0000')
        ->and($purchaseInvoice->fresh()->outstandingAmount())->toBe('570.0000');

    $payables = chqLeg($business, (int) $cheque->settlement_journal_entry_id, '2110');
    $collection = chqLeg($business, (int) $cheque->settlement_journal_entry_id, '1430');

    expect($payables)->toBe(['debit' => '114.0000', 'credit' => '0.0000'])
        ->and($collection)->toBe(['debit' => '0.0000', 'credit' => '114.0000'])
        ->and(chqGlNet($business, '1430'))->toBe('0.0000');

    // Endorsing a deposited cheque is refused.
    $secondId = chqCreateReceived($business, $owner, $customer, $salesInvoice, [
        'cheque_number' => '100003',
        'amount' => '50.0000',
        'allocations' => [],
    ]);
    chqTransition($business, $owner, $secondId, 'deposit', [
        'deposit_account_id' => (int) $bank->getKey(),
    ])->assertRedirect();
    chqTransition($business, $owner, $secondId, 'endorse', [
        'supplier_id' => (int) $supplier->getKey(),
    ])->assertStatus(422);
});

it('cancels a received cheque from in hand and refuses a cancel after deposit', function () {
    [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice] = chqBusiness();

    $id = chqCreateReceived($business, $owner, $customer, $salesInvoice);

    chqTransition($business, $owner, $id, 'cancel', [
        'reason' => 'قيد مكرر',
    ])->assertRedirect();

    $cheque = Cheque::query()->findOrFail($id);

    expect($cheque->status)->toBe(Cheque::STATUS_CANCELLED)
        ->and($cheque->settlement_journal_entry_id)->not->toBeNull()
        ->and($salesInvoice->fresh()->outstandingAmount())->toBe('114.0000')
        ->and($cheque->allocations()->where('status', 'active')->count())->toBe(0)
        ->and(chqGlNet($business, '1430'))->toBe('0.0000')
        ->and(chqGlNet($business, '1210'))->toBe('114.0000');

    $secondId = chqCreateReceived($business, $owner, $customer, $salesInvoice, [
        'cheque_number' => '100004',
        'amount' => '50.0000',
        'allocations' => [],
    ]);
    chqTransition($business, $owner, $secondId, 'deposit', [
        'deposit_account_id' => (int) $bank->getKey(),
    ])->assertRedirect();
    chqTransition($business, $owner, $secondId, 'cancel', [
        'reason' => 'متأخر',
    ])->assertStatus(422);
});

it('issues a cheque: Dr payables / Cr 2300, then clears it with Dr 2300 / Cr bank and a cash movement out', function () {
    [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice, $purchaseInvoice] = chqBusiness();

    $id = chqCreateIssued($business, $owner, $supplier, $purchaseInvoice, $bank);

    $cheque = Cheque::query()->findOrFail($id);

    expect($cheque->document_number)->toBe('CHI-0001')
        ->and($cheque->status)->toBe(Cheque::STATUS_ISSUED)
        ->and($cheque->receipt_journal_entry_id)->not->toBeNull()
        ->and($purchaseInvoice->fresh()->outstandingAmount())->toBe('84.0000');

    $issuePayables = chqLeg($business, (int) $cheque->receipt_journal_entry_id, '2110');
    $issueCheques = chqLeg($business, (int) $cheque->receipt_journal_entry_id, '2300');

    expect($issuePayables)->toBe(['debit' => '600.0000', 'credit' => '0.0000'])
        ->and($issueCheques)->toBe(['debit' => '0.0000', 'credit' => '600.0000'])
        ->and(chqGlNet($business, '2300'))->toBe('-600.0000');

    chqTransition($business, $owner, $id, 'clear')->assertRedirect();

    $cheque = Cheque::query()->findOrFail($id);

    expect($cheque->status)->toBe(Cheque::STATUS_CLEARED)
        ->and($cheque->settlement_journal_entry_id)->not->toBeNull()
        ->and($purchaseInvoice->fresh()->outstandingAmount())->toBe('84.0000');

    $clearCheques = chqLeg($business, (int) $cheque->settlement_journal_entry_id, '2300');
    $clearBank = chqLeg($business, (int) $cheque->settlement_journal_entry_id, '1120');

    expect($clearCheques)->toBe(['debit' => '600.0000', 'credit' => '0.0000'])
        ->and($clearBank)->toBe(['debit' => '0.0000', 'credit' => '600.0000'])
        ->and(chqGlNet($business, '2300'))->toBe('0.0000');

    $movement = CashAccountMovement::query()->where('source_type', 'cheque')->firstOrFail();

    expect($movement->movement_type)->toBe('cheque_payment')
        ->and($movement->direction)->toBe(CashAccountMovement::DIRECTION_OUT)
        ->and((string) $movement->signed_amount)->toBe('-600.0000')
        ->and((string) CashAccountMovement::balanceFor($bank->fresh()))->toBe('4400.0000');

    // Cancelling an issued cheque restores the payable.
    $secondId = chqCreateIssued($business, $owner, $supplier, $purchaseInvoice, $bank, [
        'cheque_number' => '200002',
        'amount' => '100.0000',
        'allocations' => [],
    ]);

    expect($purchaseInvoice->fresh()->outstandingAmount())->toBe('84.0000');

    chqTransition($business, $owner, $secondId, 'cancel', [
        'reason' => 'خطأ في المبلغ',
    ])->assertRedirect();

    $second = Cheque::query()->findOrFail($secondId);

    expect($second->status)->toBe(Cheque::STATUS_CANCELLED)
        ->and($purchaseInvoice->fresh()->outstandingAmount())->toBe('84.0000')
        ->and($second->allocations()->where('status', 'active')->count())->toBe(0);

    chqTransition($business, $owner, $secondId, 'clear')->assertStatus(422);
});

it('blocks a duplicate transition: collect twice and deposit twice are both refused', function () {
    [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice] = chqBusiness();

    $id = chqCreateReceived($business, $owner, $customer, $salesInvoice);
    chqTransition($business, $owner, $id, 'deposit', [
        'deposit_account_id' => (int) $bank->getKey(),
    ])->assertRedirect();
    chqTransition($business, $owner, $id, 'collect')->assertRedirect();

    chqTransition($business, $owner, $id, 'collect')->assertStatus(422);
    chqTransition($business, $owner, $id, 'deposit', [
        'deposit_account_id' => (int) $bank->getKey(),
    ])->assertStatus(422);

    $secondId = chqCreateReceived($business, $owner, $customer, $salesInvoice, [
        'cheque_number' => '100005',
        'amount' => '50.0000',
        'allocations' => [],
    ]);
    chqTransition($business, $owner, $secondId, 'deposit', [
        'deposit_account_id' => (int) $bank->getKey(),
    ])->assertRedirect();
    chqTransition($business, $owner, $secondId, 'deposit', [
        'deposit_account_id' => (int) $bank->getKey(),
    ])->assertStatus(422);
});

it('refuses over-allocation, a foreign-currency deposit account, a future date and a duplicate cheque number', function () {
    [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice] = chqBusiness();

    actingAs($owner);

    // Over-allocation: 200 against a 114 invoice.
    postJson("/businesses/{$business->getKey()}/cheques", [
        'direction' => 'received',
        'customer_id' => (int) $customer->getKey(),
        'bank_name' => 'البنك الأهلي',
        'cheque_number' => '100010',
        'amount' => '200.0000',
        'received_at' => '2026-12-03',
        'due_date' => '2026-12-10',
        'allocations' => [[
            'invoice_id' => (int) $salesInvoice->getKey(),
            'amount' => '200.0000',
        ]],
    ])->assertStatus(422);

    // A future received date.
    postJson("/businesses/{$business->getKey()}/cheques", [
        'direction' => 'received',
        'customer_id' => (int) $customer->getKey(),
        'bank_name' => 'البنك الأهلي',
        'cheque_number' => '100011',
        'amount' => '50.0000',
        'received_at' => '2026-12-04',
        'due_date' => '2026-12-10',
    ])->assertStatus(422);

    $id = chqCreateReceived($business, $owner, $customer, $salesInvoice);

    // A duplicate number at the same bank.
    postJson("/businesses/{$business->getKey()}/cheques", [
        'direction' => 'received',
        'customer_id' => (int) $customer->getKey(),
        'bank_name' => 'البنك الأهلي',
        'cheque_number' => '100001',
        'amount' => '50.0000',
        'received_at' => '2026-12-03',
        'due_date' => '2026-12-10',
    ])->assertStatus(422);

    // A USD bank account cannot take the deposit.
    chqTransition($business, $owner, $id, 'deposit', [
        'deposit_account_id' => (int) $usdBank->getKey(),
    ])->assertStatus(422);

    expect(Cheque::query()->count())->toBe(1);
});

it('attaches a cheque photo and refuses a non-image file', function () {
    [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice] = chqBusiness();

    $id = chqCreateReceived($business, $owner, $customer, $salesInvoice);

    actingAs($owner);
    post("/businesses/{$business->getKey()}/cheques/{$id}/attachments", [
        'file' => UploadedFile::fake()->image('cheque.jpg'),
    ])->assertRedirect();

    expect(Cheque::query()->findOrFail($id)->attachments()->count())->toBe(1);

    postJson("/businesses/{$business->getKey()}/cheques/{$id}/attachments", [
        'file' => UploadedFile::fake()->create('malware.exe', 10, 'application/octet-stream'),
    ])->assertStatus(422);

    expect(Cheque::query()->findOrFail($id)->attachments()->count())->toBe(1);
});

it('scopes cheques by permission: cashier views but cannot record, accountant and manager manage, stranger gets 404', function () {
    [$business, $owner, $cashier, $accountant, $manager, $bank, $cashbox, $usdBank, $customer, $supplier, $salesInvoice] = chqBusiness();

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/cheques")->assertOk();
    post("/businesses/{$business->getKey()}/cheques", [
        'direction' => 'received',
        'customer_id' => (int) $customer->getKey(),
        'bank_name' => 'البنك الأهلي',
        'cheque_number' => '100020',
        'amount' => '50.0000',
        'received_at' => '2026-12-03',
        'due_date' => '2026-12-10',
    ])->assertForbidden();

    actingAs($accountant);
    post("/businesses/{$business->getKey()}/cheques", [
        'direction' => 'received',
        'customer_id' => (int) $customer->getKey(),
        'bank_name' => 'البنك الأهلي',
        'cheque_number' => '100020',
        'amount' => '50.0000',
        'received_at' => '2026-12-03',
        'due_date' => '2026-12-10',
    ])->assertRedirect();

    actingAs($manager);
    get("/businesses/{$business->getKey()}/cheques")->assertOk();

    $stranger = createUser();
    actingAs($stranger);
    get("/businesses/{$business->getKey()}/cheques")->assertNotFound();
});
