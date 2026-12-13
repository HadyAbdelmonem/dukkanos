<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\BankStatement;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Business\Models\CashSession;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\InternalTransfer;
use App\Modules\Payments\Models\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/** @return array{0: Business, 1: User} */
function batchCBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner];
}

function batchCMovement(Business $business, User $owner, CashAccount $account, string $number, string $direction, string $signed, string $at): CashAccountMovement
{
    return CashAccountMovement::factory()->create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $account->getKey(),
        'movement_number' => $number,
        'direction' => $direction,
        'signed_amount' => $signed,
        'transaction_at' => $at,
        'recorded_at' => $at,
        'created_by' => $owner->getKey(),
    ]);
}

it('shows the real current balance, recent movements and branch on the account card', function (): void {
    [$business, $owner] = batchCBusiness();
    $branch = createBranch(['business_id' => $business->getKey(), 'name_ar' => 'فرع الفيوم']);
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'opening_balance' => '1000.0000',
    ]);
    batchCMovement($business, $owner, $account, 'MOV-1', 'in', '250.0000', '2026-12-02 10:00:00');
    batchCMovement($business, $owner, $account, 'MOV-2', 'out', '-100.0000', '2026-12-03 10:00:00');

    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/CashAccounts/Show')
            ->where('account.balance', '1150.0000')
            ->where('account.opening_balance', '1000.0000')
            ->where('account.branch_name', 'فرع الفيوم')
            ->has('movements', 2)
            ->where('movements.0.movement_number', 'MOV-2'));
});

it('filters the accounts index by name, type, status and branch', function (): void {
    [$business] = batchCBusiness();
    $branch = createBranch(['business_id' => $business->getKey()]);
    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name_ar' => 'خزنة الفرع',
        'name_en' => 'Branch Cashbox',
        'type' => CashAccount::TYPE_CASHBOX,
    ]);
    CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => null,
        'name_ar' => 'حساب البنك',
        'name_en' => 'Bank Account',
        'type' => CashAccount::TYPE_BANK,
        'status' => CashAccount::STATUS_FROZEN,
    ]);

    get("/businesses/{$business->getKey()}/cash-accounts?q=Bank")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('accounts.data', 1)
            ->where('accounts.data.0.name_en', 'Bank Account'));

    get("/businesses/{$business->getKey()}/cash-accounts?type=cashbox&status=active&branch_id={$branch->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('accounts.data', 1)
            ->where('accounts.data.0.name_en', 'Branch Cashbox')
            ->where('filters.type', 'cashbox'));
});

it('filters movements by period and direction with the true running balance', function (): void {
    [$business, $owner] = batchCBusiness();
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => null,
        'opening_balance' => '1000.0000',
    ]);
    batchCMovement($business, $owner, $account, 'MOV-1', 'in', '250.0000', '2026-12-02 10:00:00');
    batchCMovement($business, $owner, $account, 'MOV-2', 'out', '-100.0000', '2026-12-03 10:00:00');
    batchCMovement($business, $owner, $account, 'MOV-3', 'in', '50.0000', '2026-12-20 10:00:00');

    // Direction filter: the running balance after MOV-3 still
    // counts the skipped outflow (1000 + 250 - 100 + 50).
    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/movements?direction=in")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('movements.data', 2)
            ->where('movements.data.0.running_balance', '1250.0000')
            ->where('movements.data.1.running_balance', '1200.0000'));

    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/movements?date_from=2026-12-03&date_to=2026-12-03")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('movements.data', 1)
            ->where('movements.data.0.movement_number', 'MOV-2')
            ->where('movements.data.0.running_balance', '1150.0000'));
});

it('refuses an unsupported currency and stores allowed method codes', function (): void {
    [$business] = batchCBusiness();
    PaymentMethod::factory()->create([
        'business_id' => $business->getKey(),
        'code' => 'cash',
    ]);

    postJson("/businesses/{$business->getKey()}/cash-accounts", [
        'name_ar' => 'خزنة',
        'name_en' => 'Cashbox',
        'type' => 'cashbox',
        'currency' => 'XXX',
    ])->assertUnprocessable()->assertJsonValidationErrors('currency');

    post("/businesses/{$business->getKey()}/cash-accounts", [
        'name_ar' => 'خزنة',
        'name_en' => 'Cashbox',
        'type' => 'cashbox',
        'currency' => 'EGP',
        'allowed_methods' => ['cash'],
    ])->assertRedirect();

    expect(CashAccount::query()->where('business_id', $business->getKey())->firstOrFail()->allowed_methods)
        ->toBe(['cash']);
});

it('stores the session opening note and close variance reason, and filters sessions', function (): void {
    [$business] = batchCBusiness();
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => null,
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '500.0000',
    ]);

    post("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/sessions", [
        'float_amount' => '500',
        'opening_note' => 'استلمت الدرج من الوردية السابقة',
    ])->assertRedirect();

    $session = CashSession::query()->firstOrFail();
    expect($session->opening_note)->toBe('استلمت الدرج من الوردية السابقة');

    post("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/sessions/{$session->getKey()}/close", [
        'counted_closing' => '490',
        'variance_reason' => 'فرق عدّ قيد المراجعة',
    ])->assertRedirect();

    expect($session->fresh()->variance_reason)->toBe('فرق عدّ قيد المراجعة');

    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/sessions?status=pending_review")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('sessions.data', 1)->where('canManage', true));

    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/sessions?status=open")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('sessions.data', 0));
});

it('filters reconciliations and bank statements and sends the permission props', function (): void {
    [$business, $owner] = batchCBusiness();
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => null,
        'type' => CashAccount::TYPE_BANK,
    ]);
    CashReconciliation::factory()->create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $account->getKey(),
        'status' => CashReconciliation::STATUS_COMPLETED,
        'counted_by' => $owner->getKey(),
    ]);
    CashReconciliation::factory()->create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $account->getKey(),
        'status' => CashReconciliation::STATUS_DRAFT,
        'counted_by' => $owner->getKey(),
    ]);
    BankStatement::factory()->create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $account->getKey(),
        'status' => BankStatement::STATUS_COMPLETED,
    ]);

    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/reconciliations?status=draft")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('reconciliations.data', 1)
            ->where('canReconcile', true));

    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/statements?status=draft")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('statements.data', 0)
            ->where('canManage', true));
});

it('stores transfer date and notes, filters the list, and records the reversal reason', function (): void {
    [$business] = batchCBusiness();
    $from = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => null,
        'opening_balance' => '1000.0000',
    ]);
    $to = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => null,
        'type' => CashAccount::TYPE_BANK,
    ]);

    post("/businesses/{$business->getKey()}/internal-transfers", [
        'from_account_id' => $from->getKey(),
        'to_account_id' => $to->getKey(),
        'amount' => '300',
        'fee_amount' => '5',
        'currency' => 'EGP',
        'transfer_date' => '2026-12-05',
        'notes' => 'تغذية حساب البنك',
    ])->assertRedirect();

    $transfer = InternalTransfer::query()->firstOrFail();
    // No approval rule: saving executes the transfer at once, so it
    // lands completed (money moved), never parked at approved.
    expect($transfer->transfer_date?->toDateString())->toBe('2026-12-05')
        ->and($transfer->notes)->toBe('تغذية حساب البنك')
        ->and($transfer->status)->toBe(InternalTransfer::STATUS_COMPLETED);

    get("/businesses/{$business->getKey()}/internal-transfers?q=تغذية&status=completed&account_id={$to->getKey()}&date_from=2026-12-01&date_to=2026-12-31")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('transfers.data', 1)
            ->where('canCreate', true)
            ->where('transfers.data.0.transfer_date', '2026-12-05'));

    get("/businesses/{$business->getKey()}/internal-transfers?date_from=2026-12-06")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('transfers.data', 0));

    // Already dispatched by the store above: reverse it directly.
    post("/businesses/{$business->getKey()}/internal-transfers/{$transfer->getKey()}/reverse", [
        'reversal_reason' => 'حوّل بالخطأ',
    ])->assertRedirect();

    expect($transfer->fresh()->reversal_reason)->toBe('حوّل بالخطأ')
        ->and($transfer->fresh()->status)->toBe(InternalTransfer::STATUS_REVERSED);
});
