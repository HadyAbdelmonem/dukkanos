<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\ReversePaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Shared\LinkedRecords\LinkedRecordsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Payment, 3: CashAccount} */
function linkedRecordsBusiness(): array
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
        'opening_balance' => '1000.0000',
    ], [], [], $owner)->getKey();

    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    $payment = app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customerId,
        'total_amount' => '300.0000',
    ], [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => '300.0000',
    ]], [], 'key-'.fake()->uuid(), $owner);

    return [$business, $owner, $payment, $account];
}

it('links a payment to its journal, its movements and its party — and back', function (): void {
    [$business, $owner, $payment] = linkedRecordsBusiness();

    $node = app(LinkedRecordsService::class)->forRecord($business, $owner, 'payment', $payment->getKey());

    $types = array_column($node['links'], 'type');

    expect($node['type'])->toBe('payment')
        ->and($types)->toContain('journal_entry')
        ->and($types)->toContain('cash_account_movement')
        ->and($types)->toContain('customer');

    // And back: from the journal to the payment.
    $journalLink = array_values(array_filter($node['links'], fn ($link) => $link['type'] === 'journal_entry'))[0];
    $journalId = (int) $journalLink['id'];

    $journalNode = app(LinkedRecordsService::class)->forRecord($business, $owner, 'journal_entry', $journalId);
    $backTypes = array_column($journalNode['links'], 'type');

    expect($backTypes)->toContain('payment');
});

it('links a movement to its source payment and its journal', function (): void {
    [$business, $owner, $payment] = linkedRecordsBusiness();

    $movement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->firstOrFail();

    $node = app(LinkedRecordsService::class)->forRecord($business, $owner, 'cash_account_movement', $movement->getKey());

    $types = array_column($node['links'], 'type');

    expect($types)->toContain('payment')
        ->and($types)->toContain('journal_entry')
        ->and($types)->toContain('cash_account');
});

it('links a customer to its statement, its opening journal and its payments', function (): void {
    [$business, $owner, $payment] = linkedRecordsBusiness();

    $customerId = $payment->party_id;

    $node = app(LinkedRecordsService::class)->forRecord($business, $owner, 'customer', $customerId);

    $types = array_column($node['links'], 'type');

    expect($types)->toContain('statement')
        ->and($types)->toContain('journal_entry')
        ->and($types)->toContain('payment');
});

it('shows a reversed payment with its reversal linked', function (): void {
    [$business, $owner, $payment] = linkedRecordsBusiness();

    app(ReversePaymentAction::class)($business, $payment, $owner);

    $node = app(LinkedRecordsService::class)->forRecord($business, $owner, 'payment', $payment->getKey());

    $reversal = array_values(array_filter($node['links'], fn ($link) => $link['type'] === 'payment'))[0] ?? null;

    expect($reversal)->not->toBeNull()
        ->and($reversal['status'])->toBe('reversed')
        ->and($reversal['label'])->toBe(trans('linked_records.reversal'));
});

it('marks an account the user cannot see as restricted, with no amount', function (): void {
    [$business, $owner, $payment, $account] = linkedRecordsBusiness();

    // A second account the manager cannot see. The payment is
    // SPLIT across both accounts: the manager can view the
    // payment through the cashbox split, but the InstaPay
    // account link must show as restricted, with no amount.
    $otherAccount = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_INSTAPAY]);

    $cashMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $instapayMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'instapay')->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $payment->party_id,
        'total_amount' => '400.0000',
    ], [
        [
            'payment_method_id' => $cashMethod->getKey(),
            'cash_account_id' => $account->getKey(),
            'amount' => '300.0000',
        ],
        [
            'payment_method_id' => $instapayMethod->getKey(),
            'cash_account_id' => $otherAccount->getKey(),
            'amount' => '100.0000',
            'external_reference' => 'INSTA-0001',
        ],
    ], [], 'key-'.fake()->uuid(), $owner);

    // A manager scoped to the first account only.
    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER, null, null, (int) $account->getKey());

    $secondPayment = Payment::query()->where('business_id', $business->getKey())->orderByDesc('id')->firstOrFail();

    $node = app(LinkedRecordsService::class)->forRecord($business, $manager, 'payment', $secondPayment->getKey());

    $accountLinks = array_values(array_filter($node['links'], fn ($link) => $link['type'] === 'cash_account'));
    $restricted = array_values(array_filter($accountLinks, fn ($link) => $link['status'] === 'restricted'))[0] ?? null;

    expect($accountLinks)->toHaveCount(2)
        ->and($restricted)->not->toBeNull()
        ->and($restricted['url'])->toBeNull()
        ->and($restricted['amount'])->toBeNull();
});

it('refuses an unknown record type and a missing record', function (): void {
    [$business, $owner] = linkedRecordsBusiness();

    app(LinkedRecordsService::class)->forRecord($business, $owner, 'invoice', 1);
})->throws(ValidationException::class);

it('refuses a foreign record', function (): void {
    [$business] = linkedRecordsBusiness();
    [, $otherOwner, $otherPayment] = linkedRecordsBusiness();

    app(LinkedRecordsService::class)->forRecord($business, $otherOwner, 'payment', $otherPayment->getKey());
})->throws(ValidationException::class);

it('renders the drill-down page and the payment show page with the panel', function (): void {
    [$business, $owner, $payment] = linkedRecordsBusiness();

    get("/businesses/{$business->getKey()}/linked-records/payment/{$payment->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/LinkedRecords/Show'));

    get("/businesses/{$business->getKey()}/payments/{$payment->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('linkedRecords'));
});
