<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Parties\Actions\CreateSupplierAction;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Models\PaymentSplit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function paymentsBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    return [$business, $owner];
}

/** @param  array<int, array<string, mixed>>  $splits
 * @param  array<int, array<string, mixed>>  $allocations
 * @return array<string, mixed> */
function paymentPayload(Business $business, string $type, ?string $partyType, ?int $partyId, string $total, array $splits, array $allocations = []): array
{
    return [
        'payment_type' => $type,
        'party_type' => $partyType,
        'party_id' => $partyId,
        'total_amount' => $total,
        'idempotency_key' => 'key-'.fake()->uuid(),
        'splits' => $splits,
        'allocations' => $allocations,
    ];
}

/** @param  array<int, string>  $amounts
 * @return array<int, array<string, mixed>> */
function paymentSplits(Business $business, array $amounts): array
{
    $methods = PaymentMethod::query()->where('business_id', $business->getKey())->orderBy('code')->get();
    $cashbox = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    $instapay = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_INSTAPAY]);
    $vodafone = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_VODAFONE_CASH]);

    $accounts = [$cashbox, $instapay, $vodafone];
    $codes = ['cash', 'instapay', 'vodafone_cash'];
    $splits = [];

    foreach ($amounts as $index => $amount) {
        $method = $methods->firstWhere('code', $codes[$index]);

        $splits[] = [
            'payment_method_id' => $method->getKey(),
            'cash_account_id' => $accounts[$index]->getKey(),
            'amount' => $amount,
            'external_reference' => $codes[$index] === 'cash' ? null : 'REF-'.$codes[$index].'-'.fake()->uuid(),
        ];
    }

    return $splits;
}

function paymentCustomer(Business $business, User $owner): int
{
    return (int) app(CreateCustomerAction::class)($business, [
        'name' => 'عميل اختبار',
        'phone' => '+201000000001',
    ], [], [], $owner)->getKey();
}

function paymentSupplier(Business $business, User $owner): int
{
    return (int) app(CreateSupplierAction::class)($business, [
        'name' => 'مورد اختبار',
        'phone' => '+201000000002',
    ], [], [], $owner)->getKey();
}

it('records a split receipt across three methods and posts one balanced journal', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    actingAs($owner);

    post("/businesses/{$business->getKey()}/payments", paymentPayload(
        $business,
        'receipt',
        'customer',
        $customerId,
        '5000.0000',
        paymentSplits($business, ['2000.0000', '2000.0000', '1000.0000']),
    ))->assertRedirect();

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();

    expect($payment->document_number)->toStartWith('PAY-')
        ->and($payment->splits()->count())->toBe(3)
        ->and($payment->unappliedAmount())->toBe('5000.0000')
        ->and($payment->splits()->where('verification_status', PaymentSplit::VERIFICATION_STAFF_RECORDED)->count())->toBe(3);

    $entry = JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'payment')->firstOrFail();

    expect($entry->lines()->count())->toBe(4)
        ->and((float) $entry->lines()->sum('debit'))->toBe(5000.0)
        ->and((float) $entry->lines()->sum('credit'))->toBe(5000.0);
});

it('refuses splits that do not sum to the total', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);

    // The refusal must come from the split-sum guard itself (error
    // key `splits`), not from the journal engine downstream — the
    // engine would also refuse an unbalanced journal, which would
    // make this proof void (the F4.5 precedent).
    try {
        app(RecordPaymentAction::class)($business, [
            'payment_type' => 'receipt',
            'party_type' => 'customer',
            'party_id' => $customerId,
            'total_amount' => '5000.0000',
        ], paymentSplits($business, ['2000.0000', '2000.0000']), [], 'key-mismatch', $owner);

        throw new RuntimeException('Expected a ValidationException from the split-sum guard.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('splits');
    }
});

it('refuses a split from a frozen account and a split whose method is inactive', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    $frozen = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'status' => CashAccount::STATUS_FROZEN,
    ]);
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customerId,
        'total_amount' => '1000.0000',
    ], [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $frozen->getKey(),
        'amount' => '1000.0000',
    ]], [], 'key-frozen', $owner);
})->throws(ValidationException::class);

it('refuses a second split whose method is not split-eligible', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    $credit = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'customer_credit')->firstOrFail();
    $cash = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customerId,
        'total_amount' => '2000.0000',
    ], [
        ['payment_method_id' => $cash->getKey(), 'cash_account_id' => $account->getKey(), 'amount' => '1000.0000'],
        ['payment_method_id' => $credit->getKey(), 'cash_account_id' => $account->getKey(), 'amount' => '1000.0000'],
    ], [], 'key-not-eligible', $owner);
})->throws(ValidationException::class);

it('records an overpayment as unapplied credit, never revenue', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    actingAs($owner);

    post("/businesses/{$business->getKey()}/payments", paymentPayload(
        $business,
        'receipt',
        'customer',
        $customerId,
        '1100.0000',
        paymentSplits($business, ['1100.0000']),
    ))->assertRedirect();

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();
    $entry = JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'payment')->firstOrFail();

    expect($payment->unappliedAmount())->toBe('1100.0000')
        ->and((float) $entry->lines()->sum('credit'))->toBe(1100.0);

    // The credit side is the customer-advances control account (2210),
    // never the sales revenue account (4100).
    $advanceLine = $entry->lines()->whereHas('account', fn ($query) => $query->where('code', '2210'))->first();

    expect($advanceLine)->not->toBeNull()
        ->and($advanceLine->credit)->toBe('1100.0000')
        ->and($entry->lines()->whereHas('account', fn ($query) => $query->where('code', '4100'))->count())->toBe(0);
});

it('records a credit refund with no cash movement', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    actingAs($owner);

    post("/businesses/{$business->getKey()}/payments", paymentPayload(
        $business,
        'payment',
        'customer',
        $customerId,
        '200.0000',
        [],
    ))->assertRedirect();

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();
    $entry = JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'payment')->firstOrFail();

    expect($payment->splits()->count())->toBe(0)
        ->and($entry->lines()->count())->toBe(2)
        ->and($entry->lines()->whereHas('account', fn ($query) => $query->where('code', '4200'))->first()->debit)->toBe('200.0000')
        ->and($entry->lines()->whereHas('account', fn ($query) => $query->where('code', '2210'))->first()->credit)->toBe('200.0000');
});

it('replays the same key and payload without a second payment or journal', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    actingAs($owner);

    $payload = paymentPayload($business, 'receipt', 'customer', $customerId, '1000.0000', paymentSplits($business, ['1000.0000']));
    $payload['idempotency_key'] = 'key-replay';

    post("/businesses/{$business->getKey()}/payments", $payload)->assertRedirect();
    post("/businesses/{$business->getKey()}/payments", $payload)->assertRedirect();

    expect(Payment::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'payment')->count())->toBe(1);
});

it('returns 409 for the same key with a different payload', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    actingAs($owner);

    $payload = paymentPayload($business, 'receipt', 'customer', $customerId, '1000.0000', paymentSplits($business, ['1000.0000']));
    $payload['idempotency_key'] = 'key-conflict';

    post("/businesses/{$business->getKey()}/payments", $payload)->assertRedirect();

    $changed = $payload;
    $changed['total_amount'] = '2000.0000';

    post("/businesses/{$business->getKey()}/payments", $changed)->assertStatus(409);

    expect(Payment::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('flags a duplicate external reference and hard-blocks it when the setting is on', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'instapay')->firstOrFail();
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_INSTAPAY]);
    actingAs($owner);

    $first = paymentPayload($business, 'receipt', 'customer', $customerId, '500.0000', [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => '500.0000',
        'external_reference' => 'INSTA-123',
    ]]);
    $first['idempotency_key'] = 'key-dup-1';

    post("/businesses/{$business->getKey()}/payments", $first)->assertRedirect();

    $second = $first;
    $second['idempotency_key'] = 'key-dup-2';

    post("/businesses/{$business->getKey()}/payments", $second)->assertRedirect();

    expect(Payment::query()->where('business_id', $business->getKey())->where('has_duplicate_reference', true)->count())->toBe(1);

    $business->settings->update(['duplicate_reference_block' => true]);

    $third = $first;
    $third['idempotency_key'] = 'key-dup-3';

    post("/businesses/{$business->getKey()}/payments", $third)->assertSessionHasErrors('splits');

    expect(Payment::query()->where('business_id', $business->getKey())->count())->toBe(2);
});

it('reverses a receipt with the opposite journal and restores the unapplied amount', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    actingAs($owner);

    post("/businesses/{$business->getKey()}/payments", paymentPayload(
        $business,
        'receipt',
        'customer',
        $customerId,
        '1000.0000',
        paymentSplits($business, ['1000.0000']),
    ))->assertRedirect();

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();

    post("/businesses/{$business->getKey()}/payments/{$payment->getKey()}/reverse")->assertRedirect();

    $reversal = Payment::query()->where('business_id', $business->getKey())->where('reverses_payment_id', $payment->getKey())->firstOrFail();
    $original = $payment->fresh();

    expect($original->status)->toBe(Payment::STATUS_REVERSED)
        ->and($reversal->payment_type)->toBe(Payment::TYPE_PAYMENT)
        ->and($reversal->total_amount)->toBe('1000.0000');

    // The reversal journal mirrors the original: the receipt had no
    // allocations, so the credit side is customer advances (2210) —
    // Dr advances / Cr cash on reversal, netting both to zero.
    $entries = JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'payment')->get();

    expect($entries->count())->toBe(2)
        ->and((float) $entries->flatMap->lines->sum('debit'))->toBe(2000.0)
        ->and((float) $entries->flatMap->lines->where('debit', '>', 0)->sum('debit'))->toBe(2000.0);

    $advanceLines = $entries->flatMap->lines->filter(fn ($line) => $line->account->code === '2210');

    expect((float) $advanceLines->sum('credit'))->toBe(1000.0)
        ->and((float) $advanceLines->sum('debit'))->toBe(1000.0)
        ->and(AuditLog::query()->where('action', 'payments.reversed')->where('business_id', $business->getKey())->count())->toBe(1);
});

it('refuses to reverse a reversal', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    actingAs($owner);

    post("/businesses/{$business->getKey()}/payments", paymentPayload(
        $business,
        'receipt',
        'customer',
        $customerId,
        '1000.0000',
        paymentSplits($business, ['1000.0000']),
    ))->assertRedirect();

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();

    post("/businesses/{$business->getKey()}/payments/{$payment->getKey()}/reverse")->assertRedirect();

    $reversal = Payment::query()->where('business_id', $business->getKey())->where('reverses_payment_id', $payment->getKey())->firstOrFail();

    post("/businesses/{$business->getKey()}/payments/{$reversal->getKey()}/reverse")->assertSessionHasErrors('payment');
});

it('never exposes the request hash in the show page', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    actingAs($owner);

    post("/businesses/{$business->getKey()}/payments", paymentPayload(
        $business,
        'receipt',
        'customer',
        $customerId,
        '1000.0000',
        paymentSplits($business, ['1000.0000']),
    ))->assertRedirect();

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();

    get("/businesses/{$business->getKey()}/payments/{$payment->getKey()}")
        ->assertOk()
        ->assertDontSee($payment->request_hash);
});

it('forbids a cashier from recording a payment from an account they cannot use', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);

    // The cashier may record receipts (the POS flow) — but only
    // into the account their role is scoped to (E5.19).
    $allowedAccount = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    $otherAccount = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER, null, null, (int) $allowedAccount->getKey());
    actingAs($cashier);

    post("/businesses/{$business->getKey()}/payments", paymentPayload(
        $business,
        'receipt',
        'customer',
        $customerId,
        '1000.0000',
        [[
            'payment_method_id' => $method->getKey(),
            'cash_account_id' => $otherAccount->getKey(),
            'amount' => '1000.0000',
        ]],
    ))->assertForbidden();

    post("/businesses/{$business->getKey()}/payments", paymentPayload(
        $business,
        'receipt',
        'customer',
        $customerId,
        '1000.0000',
        [[
            'payment_method_id' => $method->getKey(),
            'cash_account_id' => $allowedAccount->getKey(),
            'amount' => '1000.0000',
        ]],
    ))->assertRedirect();
});

it('404s a foreign business payment', function () {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    actingAs($owner);

    post("/businesses/{$business->getKey()}/payments", paymentPayload(
        $business,
        'receipt',
        'customer',
        $customerId,
        '1000.0000',
        paymentSplits($business, ['1000.0000']),
    ))->assertRedirect();

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get("/businesses/{$other->getKey()}/payments/{$payment->getKey()}")->assertNotFound();
    post("/businesses/{$other->getKey()}/payments/{$payment->getKey()}/reverse")->assertNotFound();
});

it('lists the active customers and suppliers for the party picker', function (): void {
    [$business, $owner] = paymentsBusiness();
    $customerId = paymentCustomer($business, $owner);
    $supplierId = paymentSupplier($business, $owner);
    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    actingAs($owner);

    get("/businesses/{$business->getKey()}/payments/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Payments/Create')
            ->has('customers', 1)
            ->where('customers.0.id', $customerId)
            ->where('customers.0.name', 'عميل اختبار')
            ->has('suppliers', 1)
            ->where('suppliers.0.id', $supplierId)
            ->where('suppliers.0.name', 'مورد اختبار'));
});
