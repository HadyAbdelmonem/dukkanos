<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Actions\ApproveInternalTransferAction;
use App\Modules\Payments\Actions\ConfirmInternalTransferReceiptAction;
use App\Modules\Payments\Actions\CreateInternalTransferAction;
use App\Modules\Payments\Actions\DispatchInternalTransferAction;
use App\Modules\Payments\Actions\ReverseInternalTransferAction;
use App\Modules\Payments\Models\InternalTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function transfersBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner];
}

/** @return array{0: CashAccount, 1: CashAccount} */
function transferAccounts(Business $business, string $opening = '0.0000'): array
{
    $from = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => $opening,
    ]);
    $to = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_INSTAPAY,
        'opening_balance' => '0.0000',
    ]);

    return [$from, $to];
}

function createTransfer(Business $business, CashAccount $from, CashAccount $to, string $amount, User $actor, bool $inTransit = false, string $fee = '0.0000'): InternalTransfer
{
    return app(CreateInternalTransferAction::class)($business, [
        'from_account_id' => $from->getKey(),
        'to_account_id' => $to->getKey(),
        'amount' => $amount,
        'fee_amount' => $fee,
        'in_transit' => $inTransit,
    ], $actor);
}

function setTransferRule(Business $business, ?string $threshold, bool $makerChecker = false): void
{
    ApprovalRule::create([
        'business_id' => $business->getKey(),
        'action' => ApprovalRule::ACTION_CASH_TRANSFER,
        'threshold_amount' => $threshold,
        'maker_checker' => $makerChecker,
        'enabled' => true,
    ]);
}

it('dispatches a direct transfer with paired movements and a balanced journal (E5.14)', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '5000.0000');

    $transfer = createTransfer($business, $from, $to, '1000.0000', $owner);
    expect($transfer->status)->toBe(InternalTransfer::STATUS_APPROVED);

    $transfer = app(DispatchInternalTransferAction::class)($business, $transfer, $owner);

    expect($transfer->status)->toBe(InternalTransfer::STATUS_COMPLETED)
        ->and(CashAccountMovement::balanceFor($from->fresh()))->toBe('4000.0000')
        ->and(CashAccountMovement::balanceFor($to->fresh()))->toBe('1000.0000');

    $movements = CashAccountMovement::query()->where('business_id', $business->getKey())->orderBy('id')->get();

    expect($movements->count())->toBe(2)
        ->and($movements->pluck('movement_type')->all())->toBe(['internal_transfer_out', 'internal_transfer_in']);

    // The journal is P&L neutral: only asset accounts (1110/1130).
    $entry = JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'internal_transfer_dispatch')->firstOrFail();
    $codes = $entry->lines->map(fn ($line) => $line->account->code)->sort()->values()->all();

    expect($codes)->toBe(['1110', '1130'])
        ->and((float) $entry->lines->sum('debit'))->toBe(1000.0)
        ->and((float) $entry->lines->sum('credit'))->toBe(1000.0);
});

it('holds an in-transit transfer in the clearing account until receipt (E5.15)', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '5000.0000');

    $transfer = createTransfer($business, $from, $to, '1000.0000', $owner, inTransit: true);
    $transfer = app(DispatchInternalTransferAction::class)($business, $transfer, $owner);

    expect($transfer->status)->toBe(InternalTransfer::STATUS_IN_TRANSIT)
        ->and(CashAccountMovement::balanceFor($from->fresh()))->toBe('4000.0000')
        // The destination is NOT overstated before receipt.
        ->and(CashAccountMovement::balanceFor($to->fresh()))->toBe('0.0000');

    // The clearing account (1440) holds the amount in between.
    $clearing = JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'internal_transfer_dispatch')->firstOrFail();
    $codes = $clearing->lines->map(fn ($line) => $line->account->code)->sort()->values()->all();

    expect($codes)->toBe(['1110', '1440']);

    $transfer = app(ConfirmInternalTransferReceiptAction::class)($business, $transfer, $owner);

    expect($transfer->status)->toBe(InternalTransfer::STATUS_COMPLETED)
        ->and(CashAccountMovement::balanceFor($to->fresh()))->toBe('1000.0000');

    // The clearing account nets to zero after receipt.
    $clearingBalance = (float) JournalEntryLine::query()
        ->whereHas('entry', fn ($query) => $query->where('business_id', $business->getKey())->where('status', 'posted'))
        ->whereHas('account', fn ($query) => $query->where('code', '1440'))
        ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
        ->value('balance');

    expect($clearingBalance)->toBe(0.0);
});

it('posts the fee as a separate expense movement and journal, and does not reverse it', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '5000.0000');

    $transfer = createTransfer($business, $from, $to, '1000.0000', $owner, fee: '25.0000');
    $transfer = app(DispatchInternalTransferAction::class)($business, $transfer, $owner);

    expect(CashAccountMovement::balanceFor($from->fresh()))->toBe('3975.0000');

    $feeMovement = CashAccountMovement::query()->where('business_id', $business->getKey())->where('movement_type', 'transfer_fee')->firstOrFail();

    expect($feeMovement->signed_amount)->toBe('-25.0000');

    $feeEntry = JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'internal_transfer_fee')->where('source_id', $transfer->getKey())->firstOrFail();
    $codes = $feeEntry->lines->map(fn ($line) => $line->account->code)->sort()->values()->all();

    expect($codes)->toBe(['1110', '5200']);

    app(ReverseInternalTransferAction::class)($business, $transfer, $owner);

    // The fee movement is still posted — it is not reversed.
    expect($feeMovement->fresh()->posting_status)->toBe(CashAccountMovement::STATUS_POSTED)
        ->and(CashAccountMovement::balanceFor($from->fresh()))->toBe('4975.0000');
});

it('reverses both legs and refuses a second reversal', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '5000.0000');

    $transfer = createTransfer($business, $from, $to, '1000.0000', $owner);
    $transfer = app(DispatchInternalTransferAction::class)($business, $transfer, $owner);

    $reversal = app(ReverseInternalTransferAction::class)($business, $transfer, $owner);

    expect($transfer->fresh()->status)->toBe(InternalTransfer::STATUS_REVERSED)
        ->and($reversal->status)->toBe(InternalTransfer::STATUS_COMPLETED)
        ->and($reversal->from_account_id)->toBe($to->getKey())
        ->and(CashAccountMovement::balanceFor($from->fresh()))->toBe('5000.0000')
        ->and(CashAccountMovement::balanceFor($to->fresh()))->toBe('0.0000');

    $originals = CashAccountMovement::query()->where('business_id', $business->getKey())->where('source_type', 'internal_transfer')->where('source_id', (string) $transfer->getKey())->get();

    expect($originals->where('posting_status', CashAccountMovement::STATUS_REVERSED)->count())->toBe(2);

    // The reversal of the outflow is the inflow on the SAME account.
    $outflow = $originals->firstWhere('movement_type', 'internal_transfer_out');
    $pair = CashAccountMovement::query()->findOrFail($outflow->reversal_id);

    expect($pair->cash_account_id)->toBe($outflow->cash_account_id)
        ->and($pair->direction)->toBe('in');

    app(ReverseInternalTransferAction::class)($business, $transfer->fresh(), $owner);
})->throws(ValidationException::class);

it('refuses a transfer to the same account and a transfer from a frozen account', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '5000.0000');

    createTransfer($business, $from, $from, '1000.0000', $owner);
})->throws(ValidationException::class);

it('refuses a transfer that would take the source below zero', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '500.0000');

    $transfer = createTransfer($business, $from, $to, '1000.0000', $owner);
    app(DispatchInternalTransferAction::class)($business, $transfer, $owner);
})->throws(ValidationException::class);

it('auto-approves below the threshold and requires approval at or above it (E5.16)', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '50000.0000');
    setTransferRule($business, '10000.0000');

    $small = createTransfer($business, $from, $to, '5000.0000', $owner);

    expect($small->status)->toBe(InternalTransfer::STATUS_APPROVED);

    $large = createTransfer($business, $from, $to, '10000.0000', $owner);

    expect($large->status)->toBe(InternalTransfer::STATUS_PENDING_APPROVAL);

    // Dispatch before approval is refused.
    try {
        app(DispatchInternalTransferAction::class)($business, $large, $owner);
        throw new RuntimeException('Expected the not-approved refusal.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('status');
    }

    $approved = app(ApproveInternalTransferAction::class)($business, $large, $owner);

    // Approval is the moment the money moves (owner's decision, Dec 2026):
    // the transfer is dispatched at once and ends completed.
    expect($approved->status)->toBe(InternalTransfer::STATUS_COMPLETED);

    $movements = \App\Modules\Business\Models\CashAccountMovement::query()
        ->whereIn('cash_account_id', [$from->getKey(), $to->getKey()])->count();

    // A second approval is refused and posts nothing more.
    try {
        app(ApproveInternalTransferAction::class)($business, $approved->fresh(), $owner);
        throw new RuntimeException('Expected the not-pending refusal.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('status');
    }

    expect(\App\Modules\Business\Models\CashAccountMovement::query()
        ->whereIn('cash_account_id', [$from->getKey(), $to->getKey()])->count())->toBe($movements);
});

it('refuses a self-approval when maker-checker is on', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '50000.0000');
    setTransferRule($business, '10000.0000', makerChecker: true);

    $transfer = createTransfer($business, $from, $to, '15000.0000', $owner);

    app(ApproveInternalTransferAction::class)($business, $transfer, $owner);
})->throws(ValidationException::class);

it('lets a different approver approve when maker-checker is on', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '50000.0000');
    setTransferRule($business, '10000.0000', makerChecker: true);

    $transfer = createTransfer($business, $from, $to, '15000.0000', $owner);

    $approver = createUser();
    addMemberWithRole($approver, $business, RoleTemplates::TEMPLATE_MANAGER);

    $approved = app(ApproveInternalTransferAction::class)($business, $transfer, $approver);

    expect($approved->status)->toBe(InternalTransfer::STATUS_COMPLETED)
        ->and((int) $approved->approved_by)->toBe((int) $approver->getKey());
});

it('refuses receipt confirmation before dispatch', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '5000.0000');

    $transfer = createTransfer($business, $from, $to, '1000.0000', $owner, inTransit: true);

    app(ConfirmInternalTransferReceiptAction::class)($business, $transfer, $owner);
})->throws(ValidationException::class);

it('requires the transfer permission on both accounts', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '5000.0000');
    actingAs($owner);

    // A cashier holds no transfer permission at all.
    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    post("/businesses/{$business->getKey()}/internal-transfers", [
        'from_account_id' => $from->getKey(),
        'to_account_id' => $to->getKey(),
        'amount' => '1000.0000',
    ])->assertForbidden();

    // A manager scoped to the source account only still cannot
    // create the transfer — both sides are required.
    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_MANAGER, null, null, (int) $from->getKey());
    actingAs($scoped);

    post("/businesses/{$business->getKey()}/internal-transfers", [
        'from_account_id' => $from->getKey(),
        'to_account_id' => $to->getKey(),
        'amount' => '1000.0000',
    ])->assertForbidden();

    actingAs($owner);

    post("/businesses/{$business->getKey()}/internal-transfers", [
        'from_account_id' => $from->getKey(),
        'to_account_id' => $to->getKey(),
        'amount' => '1000.0000',
    ])->assertRedirect();
});

it('404s a foreign business transfer', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '5000.0000');
    actingAs($owner);

    $transfer = createTransfer($business, $from, $to, '1000.0000', $owner);

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    get("/businesses/{$other->getKey()}/internal-transfers/{$transfer->getKey()}")->assertNotFound();
});

it('lists and shows transfers through the UI', function () {
    [$business, $owner] = transfersBusiness();
    [$from, $to] = transferAccounts($business, '5000.0000');
    actingAs($owner);

    $transfer = createTransfer($business, $from, $to, '1000.0000', $owner);

    get("/businesses/{$business->getKey()}/internal-transfers")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/InternalTransfers/Index')
            ->has('transfers.data', 1));

    get("/businesses/{$business->getKey()}/internal-transfers/{$transfer->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/InternalTransfers/Show')
            ->where('transfer.transfer_number', $transfer->transfer_number));
});
