<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-03 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with a funded cashbox (opening 1000.00, EGP), an
 * instapay account (opening 500.00, EGP), a cashier, an
 * accountant and a manager. The chart and the 2026 fiscal
 * periods are seeded so variance journals can post.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: CashAccount, 6: CashAccount}
 */
function sesBusiness(): array
{
    [$product] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    createBranch(['business_id' => $business->getKey()]);

    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '1000.0000',
    ]);
    $instapay = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_INSTAPAY,
        'opening_balance' => '500.0000',
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $accountant, $manager, $cashbox, $instapay];
}

/**
 * Opens a session as $user and returns the created session id.
 *
 * @param  array<int|string, int>|null  $denominations
 */
function sesOpen(Business $business, User $user, CashAccount $account, string $float, ?array $denominations = null): int
{
    actingAs($user);
    $response = post("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/sessions", [
        'float_amount' => $float,
        'denominations' => $denominations,
    ]);
    $response->assertRedirect();

    return (int) CashSession::query()->latest('id')->firstOrFail()->getKey();
}

/** Records a movement on $account as $owner. */
function sesMove(Business $business, User $owner, CashAccount $account, string $direction, string $amount, string $type = 'customer_collection', string $sourceType = 'manual', string $sourceNumber = 'M-1'): void
{
    app(RecordCashMovementAction::class)(
        $business, $account, $direction, $amount, 'EGP', $type, $sourceType, 1, $sourceNumber, [], $owner
    );
}

/** The journal posted for a session (source cash_session). */
function sesJournal(Business $business, int $sessionId): JournalEntry
{
    return JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'cash_session')
        ->where('source_id', $sessionId)
        ->firstOrFail();
}

/**
 * The Dr/Cr account codes of a journal, as [debit code, credit code].
 *
 * @return array{0: string, 1: string}
 */
function sesJournalLegs(JournalEntry $entry, string $amount): array
{
    $entry->load('lines.account');

    return [
        $entry->lines->firstWhere('debit', $amount)?->account->code ?? '',
        $entry->lines->firstWhere('credit', $amount)?->account->code ?? '',
    ];
}

it('opens a session on a cashbox and refuses a second open or a non-cashbox account (E9.1)', function (): void {
    [$business, $owner, $cashier, , , $cashbox, $instapay] = sesBusiness();

    // A float that differs from the ledger balance is refused:
    // the pre-existing discrepancy is reconciled (F5.9) first,
    // never absorbed into a new session.
    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions", [
        'float_amount' => '500.0000',
    ])->assertStatus(422);

    $sessionId = sesOpen($business, $cashier, $cashbox, '1000.0000');

    $session = CashSession::query()->findOrFail($sessionId);
    expect($session->session_number)->toBe('SES-0001')
        ->and($session->status)->toBe(CashSession::STATUS_OPEN)
        ->and($session->float_amount)->toBe('1000.0000')
        ->and($session->opening_balance)->toBe('1000.0000')
        ->and((int) $session->opened_by)->toBe((int) $cashier->getKey())
        ->and((int) $session->current_holder_id)->toBe((int) $cashier->getKey());

    // A second open on the same drawer is refused.
    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions", [
        'float_amount' => '1000.0000',
    ])->assertStatus(422);

    // And a session never opens on an InstaPay account.
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$instapay->getKey()}/sessions", [
        'float_amount' => '1000.0000',
    ])->assertStatus(422);
});

it('counts only the drawer movements in the window, never the wallet (E9.1)', function (): void {
    [$business, $owner, $cashier, , , $cashbox, $instapay] = sesBusiness();

    $sessionId = sesOpen($business, $cashier, $cashbox, '1000.0000');

    sesMove($business, $owner, $cashbox, 'in', '114.0000');
    sesMove($business, $owner, $cashbox, 'out', '50.0000', 'expense_payout');
    sesMove($business, $owner, $instapay, 'in', '999.0000');

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('expectedClosing', '1064.0000'));

    $session = CashSession::query()->findOrFail($sessionId);
    expect($session->float_amount)->toBe('1000.0000');
});

it('closes with a variance and moves to pending review (E9.2)', function (): void {
    [$business, $owner, $cashier, , , $cashbox] = sesBusiness();

    $sessionId = sesOpen($business, $cashier, $cashbox, '1000.0000');
    sesMove($business, $owner, $cashbox, 'in', '114.0000');
    sesMove($business, $owner, $cashbox, 'out', '50.0000', 'expense_payout');

    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'counted_closing' => '1060.0000',
    ])->assertRedirect();

    $session = CashSession::query()->findOrFail($sessionId);
    expect($session->status)->toBe(CashSession::STATUS_PENDING_REVIEW)
        ->and($session->close_mode)->toBe(CashSession::CLOSE_STANDARD)
        ->and($session->expected_closing)->toBe('1064.0000')
        ->and($session->counted_closing)->toBe('1060.0000')
        ->and($session->variance)->toBe('-4.0000')
        ->and((int) $session->closed_by)->toBe((int) $cashier->getKey());
});

it('counts from denominations and refuses a count that disagrees with them', function (): void {
    [$business, , $cashier, , , $cashbox] = sesBusiness();

    // A denomination count that disagrees with the entered float
    // is refused at open.
    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions", [
        'float_amount' => '1000.0000',
        'denominations' => ['200' => 1],
    ])->assertStatus(422);

    $sessionId = sesOpen($business, $cashier, $cashbox, '1000.0000', ['200' => 5]);

    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'denominations' => ['200' => 2, '100' => 1, '50' => 1],
    ])->assertRedirect();

    $session = CashSession::query()->findOrFail($sessionId);
    expect($session->counted_closing)->toBe('550.0000')
        ->and($session->expected_closing)->toBe('1000.0000')
        ->and($session->variance)->toBe('-450.0000');
});

it('hides the expected amount during a blind close and still computes the variance (E9.2)', function (): void {
    [$business, $owner, $cashier, , , $cashbox] = sesBusiness();

    $business->settings->update(['cash_session_blind_close' => true]);

    $sessionId = sesOpen($business, $cashier, $cashbox, '1000.0000');
    sesMove($business, $owner, $cashbox, 'in', '114.0000');

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('blind', true)
            ->where('expectedClosing', null));

    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'counted_closing' => '1100.0000',
    ])->assertRedirect();

    $session = CashSession::query()->findOrFail($sessionId);
    expect($session->close_mode)->toBe(CashSession::CLOSE_BLIND)
        ->and($session->expected_closing)->toBe('1114.0000')
        ->and($session->variance)->toBe('-14.0000');
});

it('approves a shortage to business loss, posts the adjustment and locks the session (E9.2)', function (): void {
    [$business, $owner, $cashier, $accountant, , $cashbox] = sesBusiness();

    $sessionId = sesOpen($business, $cashier, $cashbox, '1000.0000');
    sesMove($business, $owner, $cashbox, 'in', '114.0000');
    sesMove($business, $owner, $cashbox, 'out', '50.0000', 'expense_payout');

    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'counted_closing' => '1060.0000',
    ])->assertRedirect();

    // The cashier who closed it cannot approve their own variance:
    // they do not hold the reconcile permission at all.
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/review", [
        'decision' => 'approve',
        'reason' => 'عدّت الفرق بنفسي',
    ])->assertForbidden();

    actingAs($accountant);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/review", [
        'decision' => 'approve',
        'reason' => 'فرق عدّ 4 جنيه — خسارة نشاط',
    ])->assertRedirect();

    $session = CashSession::query()->findOrFail($sessionId);
    expect($session->status)->toBe(CashSession::STATUS_LOCKED)
        ->and((int) $session->reviewed_by)->toBe((int) $accountant->getKey())
        ->and($session->adjustment_movement_id)->not->toBeNull()
        ->and($session->adjustment_journal_entry_id)->not->toBeNull();

    // The adjustment movement brings the ledger to the counted 1060.
    $movement = CashAccountMovement::query()->findOrFail($session->adjustment_movement_id);
    expect($movement->signed_amount)->toBe('-4.0000')
        ->and($movement->movement_type)->toBe('approved_adjustment');
    expect(CashAccountMovement::balanceFor($cashbox->fresh()))->toBe('1060.0000');

    // The journal is Dr 5410 / Cr cashbox.
    [$debit, $credit] = sesJournalLegs(sesJournal($business, $sessionId), '4.0000');
    expect($debit)->toBe('5410')->and($credit)->toBe('1110');

    // And even the owner — who holds every permission — cannot
    // review a close they submitted themselves.
    $secondId = sesOpen($business, $owner, $cashbox, '1060.0000');
    sesMove($business, $owner, $cashbox, 'in', '114.0000');

    actingAs($owner);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$secondId}/close", [
        'counted_closing' => '1170.0000',
    ])->assertRedirect();

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$secondId}/review", [
        'decision' => 'approve',
        'reason' => 'أراجع نفسي',
    ])->assertStatus(422);

    actingAs($accountant);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$secondId}/review", [
        'decision' => 'approve',
        'reason' => 'فرق عدّ 4 جنيه — خسارة نشاط',
    ])->assertRedirect();

    expect(CashSession::query()->findOrFail($secondId)->status)->toBe(CashSession::STATUS_LOCKED);
});

it('approves a shortage to the employee receivable when the policy charges the employee (E9.2)', function (): void {
    [$business, $owner, $cashier, $accountant, , $cashbox] = sesBusiness();

    $business->settings->update(['shortage_policy' => 'employee_receivable']);

    $sessionId = sesOpen($business, $cashier, $cashbox, '1000.0000');
    sesMove($business, $owner, $cashbox, 'in', '114.0000');

    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'counted_closing' => '1110.0000',
    ])->assertRedirect();

    actingAs($accountant);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/review", [
        'decision' => 'approve',
        'reason' => 'تحقيق موثق: العجز على الكاشير',
    ])->assertRedirect();

    [$debit, $credit] = sesJournalLegs(sesJournal($business, $sessionId), '4.0000');
    expect($debit)->toBe('1422')->and($credit)->toBe('1110');
});

it('approves an overage to 5410 either way and rejects a close back to open (E9.2)', function (): void {
    [$business, $owner, $cashier, $accountant, , $cashbox] = sesBusiness();

    $sessionId = sesOpen($business, $cashier, $cashbox, '1000.0000');
    sesMove($business, $owner, $cashbox, 'in', '114.0000');

    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'counted_closing' => '1100.0000',
    ])->assertRedirect();

    // Reject: no reason, no rejection.
    actingAs($accountant);
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/review", [
        'decision' => 'reject',
    ])->assertStatus(422);

    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/review", [
        'decision' => 'reject',
        'reason' => 'أعد العد من فضلك',
    ])->assertRedirect();

    $session = CashSession::query()->findOrFail($sessionId);
    expect($session->status)->toBe(CashSession::STATUS_OPEN)
        ->and($session->counted_closing)->toBeNull()
        ->and($session->variance)->toBeNull()
        ->and($session->review_reason)->toBe('أعد العد من فضلك');

    // The cashier closes again, this time an overage of 10.00.
    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'counted_closing' => '1124.0000',
    ])->assertRedirect();

    actingAs($accountant);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/review", [
        'decision' => 'approve',
        'reason' => 'زيادة 10 جنيه',
    ])->assertRedirect();

    [$debit, $credit] = sesJournalLegs(sesJournal($business, $sessionId), '10.0000');
    expect($debit)->toBe('1110')->and($credit)->toBe('5410');
});

it('hands the drawer over with dual confirmation and keeps the history (E9.3)', function (): void {
    [$business, $owner, $cashier, $accountant, $manager, $cashbox] = sesBusiness();

    $sessionId = sesOpen($business, $cashier, $cashbox, '1000.0000');

    // Only the current holder can submit the handover.
    actingAs($manager);
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/handover", [
        'incoming_user_id' => $manager->getKey(),
        'outgoing_count' => '1000.0000',
    ])->assertStatus(422);

    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/handover", [
        'incoming_user_id' => $manager->getKey(),
        'outgoing_count' => '1000.0000',
    ])->assertRedirect();

    // A second handover while one is pending is refused, and so
    // is a close submit.
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/handover", [
        'incoming_user_id' => $accountant->getKey(),
        'outgoing_count' => '1000.0000',
    ])->assertStatus(422);
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'counted_closing' => '1000.0000',
    ])->assertStatus(422);

    $handoverId = (int) CashSession::query()->findOrFail($sessionId)
        ->handovers()->latest('id')->firstOrFail()->getKey();

    // Only the designated incoming user can confirm.
    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/handovers/{$handoverId}/confirm", [
        'incoming_count' => '1000.0000',
    ])->assertStatus(422);

    actingAs($manager);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/handovers/{$handoverId}/confirm", [
        'incoming_count' => '1000.0000',
    ])->assertRedirect();

    $session = CashSession::query()->findOrFail($sessionId);
    expect((int) $session->current_holder_id)->toBe((int) $manager->getKey());

    $handover = $session->handovers()->firstOrFail();
    expect($handover->status)->toBe('confirmed')
        ->and($handover->outgoing_count)->toBe('1000.0000')
        ->and($handover->incoming_count)->toBe('1000.0000')
        ->and((int) $handover->outgoing_user_id)->toBe((int) $cashier->getKey())
        ->and((int) $handover->incoming_user_id)->toBe((int) $manager->getKey())
        ->and($handover->submitted_at)->not->toBeNull()
        ->and($handover->confirmed_at)->not->toBeNull();

    // The history stays visible on the show page after the close.
    actingAs($manager);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'counted_closing' => '1000.0000',
    ])->assertRedirect();

    actingAs($accountant);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/review", [
        'decision' => 'approve',
    ])->assertRedirect();

    get("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('session.handovers', function (Collection $rows) use ($cashier): bool {
                return $rows->count() === 1
                    && (int) $rows->first()['outgoing_user_id'] === (int) $cashier->getKey();
            }));
});

it('lists the business members on the show page so the handover picker needs no typed user id', function (): void {
    [$business, $owner, $cashier, $accountant, $manager, $cashbox] = sesBusiness();

    $sessionId = sesOpen($business, $cashier, $cashbox, '1000.0000');

    actingAs($accountant);
    get("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('members', function (Collection $rows) use ($cashier, $accountant, $manager): bool {
                $names = $rows->pluck('name')->all();

                return $rows->count() === 4
                    && in_array($cashier->name, $names, true)
                    && in_array($accountant->name, $names, true)
                    && in_array($manager->name, $names, true);
            }));
});

it('reconciles a wallet by explicit statement matching only, with unmatched and duplicate items visible (E9.4)', function (): void {
    [$business, $owner, , , , $cashbox] = sesBusiness();
    $instapay = CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_INSTAPAY)
        ->firstOrFail();

    sesMove($business, $owner, $instapay, 'in', '50.0000', 'customer_collection', 'payment', 'PAY-1');
    sesMove($business, $owner, $instapay, 'in', '50.0000', 'customer_collection', 'payment', 'PAY-2');

    actingAs($owner);
    $reconciliationId = (int) CashReconciliation::factory()->create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $instapay->getKey(),
        'reconciliation_date' => '2026-12-03',
        'expected_closing' => '600.0000',
        'counted_closing' => '600.0000',
        'variance' => '0.0000',
        'status' => CashReconciliation::STATUS_DRAFT,
        'counted_by' => $owner->getKey(),
    ])->getKey();

    // No match exists yet — a statement line with a matching
    // amount alone confirms nothing.
    get("/businesses/{$business->getKey()}/cash-accounts/{$instapay->getKey()}/reconciliations/{$reconciliationId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('matched', fn (Collection $matched): bool => $matched->isEmpty())
            ->where('movements', fn (Collection $rows): bool => $rows->count() === 2));

    $first = CashAccountMovement::query()
        ->where('cash_account_id', $instapay->getKey())
        ->orderBy('id')
        ->firstOrFail();
    $second = CashAccountMovement::query()
        ->where('cash_account_id', $instapay->getKey())
        ->orderBy('id')
        ->skip(1)
        ->firstOrFail();

    // The same statement reference on both movements stays
    // visible on both — duplicates are never silently merged.
    post("/businesses/{$business->getKey()}/cash-accounts/{$instapay->getKey()}/reconciliations/{$reconciliationId}/match", [
        'movement_id' => $first->getKey(),
        'statement_reference' => 'STMT-50',
    ])->assertRedirect();
    post("/businesses/{$business->getKey()}/cash-accounts/{$instapay->getKey()}/reconciliations/{$reconciliationId}/match", [
        'movement_id' => $second->getKey(),
        'statement_reference' => 'STMT-50',
    ])->assertRedirect();

    get("/businesses/{$business->getKey()}/cash-accounts/{$instapay->getKey()}/reconciliations/{$reconciliationId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('matched', fn (Collection $matched): bool => $matched->count() === 2
                && $matched->every(fn ($ref) => $ref === 'STMT-50')));
});
