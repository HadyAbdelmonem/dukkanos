<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\PartyStatementService;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Services\RegisterPurchaseInvoiceAllocatable;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function () {
    // The registry is static process state:
    // re-register the production resolver
    // after the suite clears it.
    AllocatableDocumentRegistry::forgetAll();
    app(RegisterPurchaseInvoiceAllocatable::class)->register();
});

/** @return array{0: Business, 1: User, 2: Warehouse} */
function supplierPayBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    return [$business, $owner, $warehouse];
}

/** @return array{0: Supplier, 1: PurchaseInvoice} */
function supplierPayInvoice(Business $business, Warehouse $warehouse, User $owner, string $quantity = '10', string $cost = '25'): array
{
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => $quantity,
            'unit_cost' => $cost,
        ]],
    ], $owner);

    $invoice = app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'supplier-pay-'.$invoice->getKey(), $owner);

    return [$supplier, $invoice];
}

/** @return array<int, array<string, mixed>> */
function supplierPaySplits(Business $business, string $amount, ?CashAccount $account = null): array
{
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    // The account needs funds: a payment is
    // an outflow, and the F5.7 movement
    // writer refuses a negative balance.
    $account ??= CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '10000.0000',
    ]);

    return [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => $amount,
    ]];
}

/** @param array<int, array{allocatable_type: string, allocatable_id: string|int, allocated_amount: string}> $allocations
 * @param array<int, array<string, mixed>>|null $splits */
function recordSupplierPayment(Business $business, Supplier $supplier, string $total, array $allocations, User $owner, string $key, ?array $splits = null): Payment
{
    return app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => $total,
    ], $splits ?? supplierPaySplits($business, $total), $allocations, $key, $owner);
}

it('pays a posted invoice in full (cash) and clears its outstanding', function (): void {
    [$business, $owner, $warehouse] = supplierPayBusiness();
    [$supplier, $invoice] = supplierPayInvoice($business, $warehouse, $owner);

    $payment = recordSupplierPayment($business, $supplier, '250.0000', [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '250.0000'],
    ], $owner, 'pay-full-1');

    expect($payment->status)->toBe(Payment::STATUS_POSTED)
        ->and($payment->unappliedAmount())->toBe('0.0000')
        ->and($invoice->fresh()->allocatedAmount())->toBe('250.0000')
        ->and(AllocatableDocumentRegistry::resolve($business, 'purchase_invoice', $invoice->getKey())['outstanding'])->toBe('0.0000');

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $payment->getKey())
        ->firstOrFail();

    expect($journal->lines()->where('debit', '250.0000')->exists())->toBeTrue()
        ->and($journal->lines()->where('credit', '250.0000')->exists())->toBeTrue();
});

it('pays a posted invoice partially and leaves the rest outstanding', function (): void {
    [$business, $owner, $warehouse] = supplierPayBusiness();
    [$supplier, $invoice] = supplierPayInvoice($business, $warehouse, $owner);

    recordSupplierPayment($business, $supplier, '100.0000', [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], $owner, 'pay-partial-1');

    expect($invoice->fresh()->allocatedAmount())->toBe('100.0000')
        ->and(AllocatableDocumentRegistry::resolve($business, 'purchase_invoice', $invoice->getKey())['outstanding'])->toBe('150.0000');

    recordSupplierPayment($business, $supplier, '150.0000', [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '150.0000'],
    ], $owner, 'pay-partial-2');

    expect($invoice->fresh()->allocatedAmount())->toBe('250.0000');
});

it('keeps an overpayment as explicit unapplied credit', function (): void {
    [$business, $owner, $warehouse] = supplierPayBusiness();
    [$supplier, $invoice] = supplierPayInvoice($business, $warehouse, $owner);

    $payment = recordSupplierPayment($business, $supplier, '300.0000', [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '250.0000'],
    ], $owner, 'pay-over-1');

    expect($payment->unappliedAmount())->toBe('50.0000')
        ->and((int) $payment->allocations()->where('status', PaymentAllocation::STATUS_ACTIVE)->sum('allocated_amount'))->toBe(250);
});

it('records a supplier advance with no allocations', function (): void {
    [$business, $owner, $warehouse] = supplierPayBusiness();
    [$supplier] = supplierPayInvoice($business, $warehouse, $owner);

    $payment = recordSupplierPayment($business, $supplier, '500.0000', [], $owner, 'pay-advance-1');

    expect($payment->unappliedAmount())->toBe('500.0000');

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $payment->getKey())
        ->firstOrFail();

    expect($journal->lines()->where('debit', '500.0000')->exists())->toBeTrue();
});

it('splits a supplier payment across two cash accounts', function (): void {
    [$business, $owner, $warehouse] = supplierPayBusiness();
    [$supplier, $invoice] = supplierPayInvoice($business, $warehouse, $owner);

    $first = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX, 'opening_balance' => '10000.0000']);
    $second = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX, 'opening_balance' => '10000.0000']);

    $payment = recordSupplierPayment($business, $supplier, '250.0000', [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '250.0000'],
    ], $owner, 'pay-split-1', array_merge(
        supplierPaySplits($business, '150.0000', $first),
        supplierPaySplits($business, '100.0000', $second),
    ));

    expect($payment->splits()->count())->toBe(2)
        ->and($payment->unappliedAmount())->toBe('0.0000');

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $payment->getKey())
        ->firstOrFail();

    expect((int) $journal->lines()->sum('debit'))->toBe(250)
        ->and((int) $journal->lines()->sum('credit'))->toBe(250);
});

it('refuses allocating to a draft invoice', function (): void {
    [$business, $owner, $warehouse] = supplierPayBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $draft = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '10',
            'unit_cost' => '25',
        ]],
    ], $owner);

    $refused = false;

    try {
        recordSupplierPayment($business, $supplier, '250.0000', [
            ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $draft->getKey(), 'allocated_amount' => '250.0000'],
        ], $owner, 'pay-draft-1');
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();
});

it('refuses allocating to another supplier invoice', function (): void {
    [$business, $owner, $warehouse] = supplierPayBusiness();
    [$supplier, $invoice] = supplierPayInvoice($business, $warehouse, $owner);
    $other = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $refused = false;

    try {
        recordSupplierPayment($business, $other, '250.0000', [
            ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '250.0000'],
        ], $owner, 'pay-foreign-1');
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue();
});

it('shows the invoice and the payment on the supplier statement', function (): void {
    [$business, $owner, $warehouse] = supplierPayBusiness();
    [$supplier, $invoice] = supplierPayInvoice($business, $warehouse, $owner);

    recordSupplierPayment($business, $supplier, '100.0000', [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], $owner, 'pay-statement-1');

    $statement = app(PartyStatementService::class)->forParty(
        $business, 'supplier', $supplier->getKey(), CarbonImmutable::create(2026, 1, 1), CarbonImmutable::create(2026, 12, 31),
    );

    expect($statement['lines'])->toHaveCount(3)
        ->and($statement['lines'][1]['number'])->toBe($invoice->document_number)
        ->and($statement['lines'][1]['credit'])->toBe('250.0000')
        ->and($statement['closing_balance'])->toBe('150.0000');
});

it('prefills the payment form from a posted invoice', function (): void {
    [$business, $owner, $warehouse] = supplierPayBusiness();
    [$supplier, $invoice] = supplierPayInvoice($business, $warehouse, $owner);

    // The create page opens only when an
    // active cash account exists.
    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '10000.0000',
    ]);

    get("/businesses/{$business->getKey()}/payments/create?party_type=supplier&party_id={$supplier->getKey()}&allocatable_type=purchase_invoice&allocatable_id={$invoice->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Payments/Create')
            ->where('prefill.party_type', 'supplier')
            ->where('prefill.allocatable_id', $invoice->getKey())
            ->has('allocatableDocuments', 1)
            ->where('allocatableDocuments.0.document_number', $invoice->document_number)
            ->where('allocatableDocuments.0.outstanding', '250.0000'));
});

it('replays the same idempotency key and 409s on a different payload', function (): void {
    [$business, $owner, $warehouse] = supplierPayBusiness();
    [$supplier, $invoice] = supplierPayInvoice($business, $warehouse, $owner);

    // One account for all three calls: the
    // splits are part of the idempotency
    // hash, so a fresh account per call
    // would change the payload.
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '10000.0000',
    ]);

    $first = recordSupplierPayment($business, $supplier, '100.0000', [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], $owner, 'pay-idem-1', supplierPaySplits($business, '100.0000', $account));

    $replayed = recordSupplierPayment($business, $supplier, '100.0000', [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], $owner, 'pay-idem-1', supplierPaySplits($business, '100.0000', $account));

    expect($replayed->getKey())->toBe($first->getKey());

    $conflict = false;

    try {
        recordSupplierPayment($business, $supplier, '150.0000', [
            ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '150.0000'],
        ], $owner, 'pay-idem-1', supplierPaySplits($business, '150.0000', $account));
    } catch (Throwable) {
        $conflict = true;
    }

    expect($conflict)->toBeTrue();
});

it('forbids paying without the payment permission', function (): void {
    [$business, $owner, $warehouse] = supplierPayBusiness();
    [$supplier, $invoice] = supplierPayInvoice($business, $warehouse, $owner);

    // The cashier is scoped to one account
    // (the F5.6 E5.19 pattern); paying from
    // a different account is forbidden.
    $allowedAccount = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '10000.0000',
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER, null, null, (int) $allowedAccount->getKey());
    actingAs($cashier);

    // A valid split, so the request passes
    // validation and the policy gate is
    // what refuses it.
    post("/businesses/{$business->getKey()}/payments", [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '100',
        'idempotency_key' => 'pay-forbidden-1',
        'splits' => supplierPaySplits($business, '100.0000'),
        'allocations' => [[
            'allocatable_type' => 'purchase_invoice',
            'allocatable_id' => $invoice->getKey(),
            'allocated_amount' => '100',
        ]],
    ])->assertForbidden();
});
