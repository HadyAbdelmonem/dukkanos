<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Actions\UpdateCashAccountAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Parties\Actions\CreateSupplierAction;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\ReversePaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function movementsBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    return [$business, $owner];
}

/** @param  array<int, string>  $amounts
 * @return array<int, array<string, mixed>> */
function movementsSplits(Business $business, array $amounts): array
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

function movementsCustomer(Business $business, User $owner): int
{
    return (int) app(CreateCustomerAction::class)($business, [
        'name' => 'عميل اختبار',
        'phone' => '+201000000001',
    ], [], [], $owner)->getKey();
}

/** @param array<int, string> $amounts */
function recordSplitReceipt(Business $business, int $customerId, string $total, array $amounts, User $owner, string $key): Payment
{
    return app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customerId,
        'total_amount' => $total,
    ], movementsSplits($business, $amounts), [], $key, $owner);
}

it('writes exactly three destination movements for a 5,000 split receipt (E5.1)', function () {
    [$business, $owner] = movementsBusiness();
    $customerId = movementsCustomer($business, $owner);

    $payment = recordSplitReceipt($business, $customerId, '5000.0000', ['2000.0000', '2000.0000', '1000.0000'], $owner, 'key-mov-e51');

    $movements = CashAccountMovement::query()->where('business_id', $business->getKey())->orderBy('id')->get();

    expect($movements->count())->toBe(3)
        ->and($movements->pluck('signed_amount')->all())->toBe(['2000.0000', '2000.0000', '1000.0000'])
        ->and($movements->pluck('direction')->unique()->all())->toBe(['in'])
        ->and($movements->pluck('movement_type')->unique()->all())->toBe(['customer_advance'])
        ->and($movements->pluck('source_id')->unique()->all())->toBe([(string) $payment->getKey()])
        ->and($movements->pluck('movement_number')->all()[0])->toStartWith('MOV-');

    // One movement per split account, and each account's balance is
    // its own movement alone.
    foreach ($movements as $movement) {
        $account = CashAccount::query()->findOrFail($movement->cash_account_id);

        expect(CashAccountMovement::balanceFor($account))->toBe($movement->signed_amount);
    }
});

it('computes the running balance as opening plus inflows minus outflows', function () {
    [$business, $owner] = movementsBusiness();
    $customerId = movementsCustomer($business, $owner);

    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '1000.0000',
    ]);
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customerId,
        'total_amount' => '500.0000',
    ], [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => '500.0000',
    ]], [], 'key-mov-bal-1', $owner);

    expect(CashAccountMovement::balanceFor($account))->toBe('1500.0000');

    $supplierId = (int) app(CreateSupplierAction::class)($business, [
        'name' => 'مورد اختبار',
        'phone' => '+201000000002',
    ], [], [], $owner)->getKey();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplierId,
        'total_amount' => '300.0000',
    ], [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => '300.0000',
    ]], [], 'key-mov-bal-2', $owner);

    expect(CashAccountMovement::balanceFor($account))->toBe('1200.0000');
});

it('writes no movement for a credit refund', function () {
    [$business, $owner] = movementsBusiness();
    $customerId = movementsCustomer($business, $owner);

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'customer',
        'party_id' => $customerId,
        'total_amount' => '200.0000',
    ], [], [], 'key-mov-refund', $owner);

    expect(CashAccountMovement::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('reverses a receipt with opposite movements and marks the originals reversed', function () {
    [$business, $owner] = movementsBusiness();
    $customerId = movementsCustomer($business, $owner);

    $payment = recordSplitReceipt($business, $customerId, '3000.0000', ['2000.0000', '1000.0000'], $owner, 'key-mov-rev');

    app(ReversePaymentAction::class)($business, $payment, $owner);

    $movements = CashAccountMovement::query()->where('business_id', $business->getKey())->orderBy('id')->get();

    expect($movements->count())->toBe(4)
        ->and($movements->where('posting_status', CashAccountMovement::STATUS_REVERSED)->count())->toBe(2)
        ->and($movements->where('posting_status', CashAccountMovement::STATUS_POSTED)->count())->toBe(2)
        ->and($movements->where('posting_status', CashAccountMovement::STATUS_POSTED)->pluck('signed_amount')->all())->toBe(['-2000.0000', '-1000.0000']);

    foreach ($movements->where('posting_status', CashAccountMovement::STATUS_REVERSED) as $original) {
        expect($original->reversal_id)->not->toBeNull();
    }

    // Every account is back to its opening balance (zero).
    foreach ($movements->pluck('cash_account_id')->unique() as $accountId) {
        expect(CashAccountMovement::balanceFor(CashAccount::query()->findOrFail($accountId)))->toBe('0.0000');
    }
});

it('refuses a movement with a zero or negative amount', function () {
    [$business, $owner] = movementsBusiness();
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    app(RecordCashMovementAction::class)($business, $account, 'in', '0.0000', 'EGP', 'customer_collection', 'payment', 1, 'PAY-0001', [], $owner);
})->throws(ValidationException::class);

it('refuses a movement for a foreign account', function () {
    [$business, $owner] = movementsBusiness();

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    $foreign = CashAccount::factory()->create(['business_id' => $other->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    app(RecordCashMovementAction::class)($business, $foreign, 'in', '100.0000', 'EGP', 'customer_collection', 'payment', 1, 'PAY-0001', [], $owner);
})->throws(ValidationException::class);

it('refuses a movement for a frozen account', function () {
    [$business, $owner] = movementsBusiness();

    $frozen = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'status' => CashAccount::STATUS_FROZEN,
    ]);

    app(RecordCashMovementAction::class)($business, $frozen, 'in', '100.0000', 'EGP', 'customer_collection', 'payment', 1, 'PAY-0001', [], $owner);
})->throws(ValidationException::class);

it('refuses a movement in a different currency than the account', function () {
    [$business, $owner] = movementsBusiness();
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX, 'currency' => 'EGP']);

    app(RecordCashMovementAction::class)($business, $account, 'in', '100.0000', 'USD', 'customer_collection', 'payment', 1, 'PAY-0001', [], $owner);
})->throws(ValidationException::class);

it('refuses an outflow below zero when overdraft is off and allows it when on', function () {
    [$business, $owner] = movementsBusiness();
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '1000.0000',
        'overdraft_allowed' => false,
    ]);
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $supplierId = (int) app(CreateSupplierAction::class)($business, [
        'name' => 'مورد اختبار',
        'phone' => '+201000000002',
    ], [], [], $owner)->getKey();

    $outflow = fn (string $key) => app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplierId,
        'total_amount' => '1500.0000',
    ], [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => '1500.0000',
    ]], [], $key, $owner);

    try {
        $outflow('key-mov-od-1');
        throw new RuntimeException('Expected the overdraft refusal.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('amount');
    }

    $account->update(['overdraft_allowed' => true]);

    $outflow('key-mov-od-2');

    expect(CashAccountMovement::balanceFor($account->fresh()))->toBe('-500.0000');
});

it('refuses a second outflow that would exceed the remaining balance', function () {
    [$business, $owner] = movementsBusiness();
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '1000.0000',
    ]);
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $supplierId = (int) app(CreateSupplierAction::class)($business, [
        'name' => 'مورد اختبار',
        'phone' => '+201000000002',
    ], [], [], $owner)->getKey();

    $pay = function (string $amount, string $key) use ($business, $supplierId, $method, $account, $owner): void {
        app(RecordPaymentAction::class)($business, [
            'payment_type' => 'payment',
            'party_type' => 'supplier',
            'party_id' => $supplierId,
            'total_amount' => $amount,
        ], [[
            'payment_method_id' => $method->getKey(),
            'cash_account_id' => $account->getKey(),
            'amount' => $amount,
        ]], [], $key, $owner);
    };

    $pay('800.0000', 'key-mov-seq-1');

    expect(CashAccountMovement::balanceFor($account->fresh()))->toBe('200.0000');

    $pay('500.0000', 'key-mov-seq-2');
})->throws(ValidationException::class);

it('shows only the requested account movements on the ledger page', function () {
    [$business, $owner] = movementsBusiness();
    $customerId = movementsCustomer($business, $owner);
    actingAs($owner);

    recordSplitReceipt($business, $customerId, '3000.0000', ['2000.0000', '1000.0000'], $owner, 'key-mov-page');

    $movements = CashAccountMovement::query()->where('business_id', $business->getKey())->orderBy('id')->get();

    get("/businesses/{$business->getKey()}/cash-accounts/{$movements[0]->cash_account_id}/movements")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('movements.data', 1)
            ->where('account.balance', '2000.0000'));

    get("/businesses/{$business->getKey()}/cash-accounts/{$movements[1]->cash_account_id}/movements")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('movements.data', 1));
});

it('forbids a user scoped to one account from opening another account ledger', function () {
    [$business, $owner] = movementsBusiness();
    $customerId = movementsCustomer($business, $owner);

    $payment = recordSplitReceipt($business, $customerId, '1000.0000', ['1000.0000'], $owner, 'key-mov-scope');
    $account = CashAccount::query()->where('business_id', $business->getKey())->firstOrFail();

    // The Manager template holds view_ledger; the Cashier template
    // does not, so the scoped reader here is a Manager.
    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_MANAGER, null, null, (int) $account->getKey());
    actingAs($scoped);

    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/movements")->assertOk();

    $otherAccount = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_BANK]);

    get("/businesses/{$business->getKey()}/cash-accounts/{$otherAccount->getKey()}/movements")->assertForbidden();
});

it('refuses a type change once a movement exists', function () {
    [$business, $owner] = movementsBusiness();
    $customerId = movementsCustomer($business, $owner);

    $payment = recordSplitReceipt($business, $customerId, '1000.0000', ['1000.0000'], $owner, 'key-mov-e520');
    $account = CashAccount::query()->where('business_id', $business->getKey())->firstOrFail();

    app(UpdateCashAccountAction::class)($business, $account, [
        'type' => CashAccount::TYPE_BANK,
    ], [], $owner);
})->throws(ValidationException::class);

it('reconciles the ledger with the GL control account after a payment and its reversal', function () {
    [$business, $owner] = movementsBusiness();
    $customerId = movementsCustomer($business, $owner);

    $payment = recordSplitReceipt($business, $customerId, '2000.0000', ['2000.0000'], $owner, 'key-mov-gl');
    $account = CashAccount::query()->where('business_id', $business->getKey())->firstOrFail();

    $glBalance = (float) JournalEntryLine::query()
        ->whereHas('entry', fn ($query) => $query->where('business_id', $business->getKey())->where('status', 'posted'))
        ->whereHas('account', fn ($query) => $query->where('code', '1110'))
        ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
        ->value('balance');

    expect((float) CashAccountMovement::balanceFor($account))->toBe($glBalance)
        ->and($glBalance)->toBe(2000.0);

    app(ReversePaymentAction::class)($business, $payment, $owner);

    $glBalance = (float) JournalEntryLine::query()
        ->whereHas('entry', fn ($query) => $query->where('business_id', $business->getKey())->where('status', 'posted'))
        ->whereHas('account', fn ($query) => $query->where('code', '1110'))
        ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
        ->value('balance');

    expect((float) CashAccountMovement::balanceFor($account->fresh()))->toBe($glBalance)
        ->and($glBalance)->toBe(0.0);
});
