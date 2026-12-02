<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Actions\ApproveCashReconciliationAction;
use App\Modules\Business\Actions\CreateCashReconciliationAction;
use App\Modules\Business\Actions\MatchReconciliationMovementAction;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Business\Models\ReconciliationMatch;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: CashAccount} */
function reconciliationsBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '1000.0000',
    ]);

    return [$business, $owner, $account];
}

function recordReconciliationMovement(Business $business, CashAccount $account, User $actor, string $direction, string $amount): CashAccountMovement
{
    return app(RecordCashMovementAction::class)(
        $business, $account, $direction, $amount, $account->currency,
        'sale_receipt', 'payment', 1, 'PAY-0001', [], $actor,
    );
}

function createReconciliation(Business $business, CashAccount $account, User $actor, string $counted): CashReconciliation
{
    return app(CreateCashReconciliationAction::class)($business, [
        'cash_account_id' => $account->getKey(),
        'counted_closing' => $counted,
    ], $actor);
}

it('creates a reconciliation with the ledger balance as the expected closing', function (): void {
    [$business, $owner, $account] = reconciliationsBusiness();

    recordReconciliationMovement($business, $account, $owner, CashAccountMovement::DIRECTION_IN, '200.0000');

    $reconciliation = createReconciliation($business, $account, $owner, '1200.0000');

    expect($reconciliation->expected_closing)->toBe('1200.0000')
        ->and($reconciliation->counted_closing)->toBe('1200.0000')
        ->and($reconciliation->variance)->toBe('0.0000')
        ->and($reconciliation->status)->toBe(CashReconciliation::STATUS_DRAFT);
});

it('completes a zero-variance reconciliation with no movement and no journal', function (): void {
    [$business, $owner, $account] = reconciliationsBusiness();

    $reconciliation = createReconciliation($business, $account, $owner, '1000.0000');

    app(ApproveCashReconciliationAction::class)($business, $reconciliation, $owner);

    expect($reconciliation->fresh()->status)->toBe(CashReconciliation::STATUS_COMPLETED)
        ->and(CashAccountMovement::query()->count())->toBe(0)
        ->and(JournalEntry::query()->count())->toBe(0);
});

it('posts a shortage as Dr 5410 / Cr cash and the ledger nets to the counted closing', function (): void {
    [$business, $owner, $account] = reconciliationsBusiness();

    // The counted cash is 100 short of the ledger.
    $reconciliation = createReconciliation($business, $account, $owner, '900.0000');

    app(ApproveCashReconciliationAction::class)($business, $reconciliation, $owner);

    expect(CashAccountMovement::balanceFor($account))->toBe('900.0000');

    $movement = CashAccountMovement::query()->firstOrFail();
    expect($movement->movement_type)->toBe('approved_adjustment')
        ->and($movement->direction)->toBe(CashAccountMovement::DIRECTION_OUT)
        ->and($movement->signed_amount)->toBe('-100.0000');

    $entry = JournalEntry::query()->firstOrFail();
    $lines = $entry->lines()->orderBy('id')->get();

    expect($lines)->toHaveCount(2)
        ->and($lines[0]->account->code)->toBe('5410')
        ->and($lines[0]->debit)->toBe('100.0000')
        ->and($lines[1]->account->code)->toBe('1110')
        ->and($lines[1]->credit)->toBe('100.0000');
});

it('posts an overage as Dr cash / Cr 5410', function (): void {
    [$business, $owner, $account] = reconciliationsBusiness();

    $reconciliation = createReconciliation($business, $account, $owner, '1050.0000');

    app(ApproveCashReconciliationAction::class)($business, $reconciliation, $owner);

    expect(CashAccountMovement::balanceFor($account))->toBe('1050.0000');

    $entry = JournalEntry::query()->firstOrFail();
    $lines = $entry->lines()->orderBy('id')->get();

    expect($lines[0]->account->code)->toBe('1110')
        ->and($lines[0]->debit)->toBe('50.0000')
        ->and($lines[1]->account->code)->toBe('5410')
        ->and($lines[1]->credit)->toBe('50.0000');
});

it('refuses to approve a reconciliation twice', function (): void {
    [$business, $owner, $account] = reconciliationsBusiness();

    $reconciliation = createReconciliation($business, $account, $owner, '1000.0000');

    app(ApproveCashReconciliationAction::class)($business, $reconciliation, $owner);

    app(ApproveCashReconciliationAction::class)($business, $reconciliation->fresh(), $owner);
})->throws(ValidationException::class);

it('refuses to approve a stale reconciliation', function (): void {
    [$business, $owner, $account] = reconciliationsBusiness();

    $reconciliation = createReconciliation($business, $account, $owner, '900.0000');

    // A new movement arrives after creation: the expected closing
    // no longer matches the ledger.
    recordReconciliationMovement($business, $account, $owner, CashAccountMovement::DIRECTION_IN, '50.0000');

    app(ApproveCashReconciliationAction::class)($business, $reconciliation, $owner);
})->throws(ValidationException::class);

it('refuses a reconciliation for a foreign account', function (): void {
    [$business, $owner] = reconciliationsBusiness();
    [, , $foreignAccount] = reconciliationsBusiness();

    app(CreateCashReconciliationAction::class)($business, [
        'cash_account_id' => $foreignAccount->getKey(),
        'counted_closing' => '1000.0000',
    ], $owner);
})->throws(ValidationException::class);

it('matches a movement manually by reference, and does not match another movement of the same amount', function (): void {
    [$business, $owner, $account] = reconciliationsBusiness();

    $first = recordReconciliationMovement($business, $account, $owner, CashAccountMovement::DIRECTION_IN, '200.0000');
    $second = recordReconciliationMovement($business, $account, $owner, CashAccountMovement::DIRECTION_IN, '200.0000');

    $reconciliation = createReconciliation($business, $account, $owner, '1400.0000');

    app(MatchReconciliationMovementAction::class)(
        $business, $reconciliation, (int) $first->getKey(), 'STMT-0042', $owner,
    );

    // Only the first movement is matched — amount alone never
    // confirms a match, and there is no auto-match code path.
    expect(ReconciliationMatch::query()->count())->toBe(1)
        ->and(ReconciliationMatch::query()->firstOrFail()->statement_reference)->toBe('STMT-0042')
        ->and(ReconciliationMatch::query()->where('cash_account_movement_id', $second->getKey())->count())->toBe(0);
});

it('refuses to match a movement of another account', function (): void {
    [$business, $owner, $account] = reconciliationsBusiness();
    [, , $otherAccount] = reconciliationsBusiness();

    $movement = recordReconciliationMovement($business, $otherAccount, $owner, CashAccountMovement::DIRECTION_IN, '100.0000');
    $reconciliation = createReconciliation($business, $account, $owner, '1000.0000');

    app(MatchReconciliationMovementAction::class)(
        $business, $reconciliation, (int) $movement->getKey(), 'STMT-0001', $owner,
    );
})->throws(ValidationException::class);

it('renders the reconciliation pages', function (): void {
    [$business, $owner, $account] = reconciliationsBusiness();

    $reconciliation = createReconciliation($business, $account, $owner, '1000.0000');

    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/reconciliations")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/CashReconciliations/Index'));

    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/reconciliations/{$reconciliation->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/CashReconciliations/Show'));
});
