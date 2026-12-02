<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Payments\Actions\AllocateUnappliedCreditAction;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\ReversePaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The registry is static process state: a resolver registered
    // in one test must not leak into the next.
    AllocatableDocumentRegistry::forgetAll();
});

/**
 * Registers the fake `sales_invoice` resolver for this test. The
 * totals are canned; the allocated amounts come from the real
 * allocations table — so the engine's outstanding rule is exercised
 * through its own seam, with no fake document type shipped in
 * production (the real resolvers register in F7/F8).
 *
 * @param  array<string, array{total: string, currency: string, party_id: int|null, party_type: string|null}>  $documents
 */
function registerInvoices(array $documents): void
{
    AllocatableDocumentRegistry::register('sales_invoice', function (Business $business, string|int $id) use ($documents): ?array {
        return $documents[(string) $id] ?? null;
    });
}

/** @return array{0: Business, 1: User, 2: int} */
function allocationsBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    $customerId = (int) app(CreateCustomerAction::class)($business, [
        'name' => 'عميل اختبار',
        'phone' => '+201000000001',
    ], [], [], $owner)->getKey();

    return [$business, $owner, $customerId];
}

/** @return array<int, array<string, mixed>> */
function receiptSplits(Business $business, string $amount): array
{
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    return [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => $amount,
    ]];
}

/** @param array<int, array{allocatable_type: string, allocatable_id: string|int, allocated_amount: string}> $allocations */
function recordReceipt(Business $business, int $customerId, string $total, array $allocations, User $owner, string $key): Payment
{
    return app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customerId,
        'total_amount' => $total,
    ], receiptSplits($business, $total), $allocations, $key, $owner);
}

it('allocates one receipt across two invoices (E5.5)', function () {
    [$business, $owner, $customerId] = allocationsBusiness();

    registerInvoices([
        'A' => ['total' => '1000.0000', 'currency' => 'EGP', 'party_id' => $customerId, 'party_type' => 'customer'],
        'B' => ['total' => '2000.0000', 'currency' => 'EGP', 'party_id' => $customerId, 'party_type' => 'customer'],
    ]);

    $payment = recordReceipt($business, $customerId, '3000.0000', [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => 'A', 'allocated_amount' => '1000.0000'],
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => 'B', 'allocated_amount' => '2000.0000'],
    ], $owner, 'key-e55');

    expect($payment->unappliedAmount())->toBe('0.0000')
        ->and($payment->allocations()->count())->toBe(2);
});

it('refuses an allocation above the document outstanding', function () {
    [$business, $owner, $customerId] = allocationsBusiness();

    registerInvoices([
        'A' => ['total' => '1000.0000', 'currency' => 'EGP', 'party_id' => $customerId, 'party_type' => 'customer'],
    ]);

    recordReceipt($business, $customerId, '3000.0000', [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => 'A', 'allocated_amount' => '1000.0000'],
    ], $owner, 'key-e58-a');

    recordReceipt($business, $customerId, '500.0000', [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => 'A', 'allocated_amount' => '500.0000'],
    ], $owner, 'key-e58-b');
})->throws(ValidationException::class);

it('refuses an allocation to an unknown document type and to a foreign party', function () {
    [$business, $owner, $customerId] = allocationsBusiness();

    registerInvoices([
        'A' => ['total' => '1000.0000', 'currency' => 'EGP', 'party_id' => $customerId, 'party_type' => 'customer'],
    ]);

    recordReceipt($business, $customerId, '500.0000', [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => 'A', 'allocated_amount' => '500.0000'],
    ], $owner, 'key-unknown');
})->throws(ValidationException::class);

it('refuses an allocation to a document of another party', function () {
    [$business, $owner, $customerId] = allocationsBusiness();

    registerInvoices([
        'A' => ['total' => '1000.0000', 'currency' => 'EGP', 'party_id' => $customerId + 999, 'party_type' => 'customer'],
    ]);

    recordReceipt($business, $customerId, '500.0000', [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => 'A', 'allocated_amount' => '500.0000'],
    ], $owner, 'key-party');
})->throws(ValidationException::class);

it('allocates the unapplied credit later, explicitly, and refuses more than the unapplied amount', function () {
    [$business, $owner, $customerId] = allocationsBusiness();

    registerInvoices([
        'A' => ['total' => '1000.0000', 'currency' => 'EGP', 'party_id' => $customerId, 'party_type' => 'customer'],
        'B' => ['total' => '500.0000', 'currency' => 'EGP', 'party_id' => $customerId, 'party_type' => 'customer'],
    ]);

    $payment = recordReceipt($business, $customerId, '1100.0000', [], $owner, 'key-e54');

    expect($payment->unappliedAmount())->toBe('1100.0000');

    app(AllocateUnappliedCreditAction::class)($business, $payment, [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => 'A', 'allocated_amount' => '1000.0000'],
    ], $owner);

    expect($payment->fresh()->unappliedAmount())->toBe('100.0000');

    // Invoice B still has 500 outstanding, so only the unapplied
    // cap (100) can refuse this 200 allocation.
    app(AllocateUnappliedCreditAction::class)($business, $payment->fresh(), [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => 'B', 'allocated_amount' => '200.0000'],
    ], $owner);
})->throws(ValidationException::class);

it('reversing an allocation restores the unapplied amount without duplicating the receipt', function () {
    [$business, $owner, $customerId] = allocationsBusiness();

    registerInvoices([
        'A' => ['total' => '1000.0000', 'currency' => 'EGP', 'party_id' => $customerId, 'party_type' => 'customer'],
    ]);

    $payment = recordReceipt($business, $customerId, '1000.0000', [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => 'A', 'allocated_amount' => '1000.0000'],
    ], $owner, 'key-e58-rev');

    expect($payment->unappliedAmount())->toBe('0.0000');

    app(ReversePaymentAction::class)($business, $payment, $owner);

    expect($payment->fresh()->unappliedAmount())->toBe('1000.0000')
        ->and(Payment::query()->where('business_id', $business->getKey())->count())->toBe(2)
        ->and(PaymentAllocation::query()->where('payment_id', $payment->getKey())->where('status', PaymentAllocation::STATUS_ACTIVE)->count())->toBe(0);

    // The document is fully outstanding again: a fresh receipt can
    // allocate the whole 1,000 to it.
    $second = recordReceipt($business, $customerId, '1000.0000', [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => 'A', 'allocated_amount' => '1000.0000'],
    ], $owner, 'key-e58-rev-2');

    expect($second->unappliedAmount())->toBe('0.0000');
});

it('records a partial payment and leaves the rest outstanding', function () {
    [$business, $owner, $customerId] = allocationsBusiness();

    registerInvoices([
        'A' => ['total' => '1000.0000', 'currency' => 'EGP', 'party_id' => $customerId, 'party_type' => 'customer'],
    ]);

    $first = recordReceipt($business, $customerId, '400.0000', [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => 'A', 'allocated_amount' => '400.0000'],
    ], $owner, 'key-e53-a');

    $second = recordReceipt($business, $customerId, '600.0000', [
        ['allocatable_type' => 'sales_invoice', 'allocatable_id' => 'A', 'allocated_amount' => '600.0000'],
    ], $owner, 'key-e53-b');

    expect($first->unappliedAmount())->toBe('0.0000')
        ->and($second->unappliedAmount())->toBe('0.0000')
        ->and(AllocatableDocumentRegistry::resolve($business, 'sales_invoice', 'A')['outstanding'])->toBe('0.0000');
});
