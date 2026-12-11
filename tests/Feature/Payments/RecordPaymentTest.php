<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function recordPaymentBusiness(): array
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
 * @return array<string, mixed> */
function recordPaymentPayload(mixed $partyId, array $splits): array
{
    return [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $partyId,
        'total_amount' => '1000.0000',
        'idempotency_key' => 'key-'.fake()->uuid(),
        'splits' => $splits,
        'allocations' => [],
    ];
}

/** @return array<int, array<string, mixed>> */
function recordPaymentSplits(Business $business): array
{
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    return [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => '1000.0000',
    ]];
}

function recordPaymentCustomer(Business $business, User $owner): int
{
    return (int) app(CreateCustomerAction::class)($business, [
        'name' => 'عميل اختبار',
        'phone' => '+201000000001',
    ], [], [], $owner)->getKey();
}

it('records a payment when party_id arrives as a numeric string', function () {
    [$business, $owner] = recordPaymentBusiness();
    $customerId = recordPaymentCustomer($business, $owner);
    actingAs($owner);

    // Form-encoded clients send ids as strings; the
    // `integer` rule accepts "2" but does not cast it,
    // so the string used to reach guardParty(?int) and
    // throw a TypeError 500. It must record normally.
    post("/businesses/{$business->getKey()}/payments", recordPaymentPayload(
        (string) $customerId,
        recordPaymentSplits($business),
    ))->assertRedirect();

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();

    expect($payment->party_id)->toBe($customerId);
});

it('returns a 422 with an Arabic message for a non-numeric party_id, never a 500', function () {
    [$business, $owner] = recordPaymentBusiness();
    recordPaymentCustomer($business, $owner);
    actingAs($owner);

    $response = postJson("/businesses/{$business->getKey()}/payments", recordPaymentPayload(
        'abc',
        recordPaymentSplits($business),
    ));

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('party_id');

    $message = (string) $response->json('errors.party_id.0');

    expect($message)->not->toBe('')
        ->and(preg_match('/\p{Arabic}/u', $message))->toBe(1);
});

it('throws a validation error, not a TypeError, when the action is called directly with a non-numeric party_id', function () {
    [$business, $owner] = recordPaymentBusiness();
    $customerId = recordPaymentCustomer($business, $owner);

    // The numeric-string path through the action itself.
    $payment = app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => (string) $customerId,
        'total_amount' => '1000.0000',
    ], recordPaymentSplits($business), [], 'key-string-party', $owner);

    expect($payment->party_id)->toBe($customerId);

    // The non-numeric path: a ValidationException with an
    // Arabic message, never a TypeError 500.
    try {
        app(RecordPaymentAction::class)($business, [
            'payment_type' => 'receipt',
            'party_type' => 'customer',
            'party_id' => 'abc',
            'total_amount' => '1000.0000',
        ], recordPaymentSplits($business), [], 'key-abc-party', $owner);

        throw new RuntimeException('Expected a ValidationException for a non-numeric party_id.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('party_id');
    }
});
