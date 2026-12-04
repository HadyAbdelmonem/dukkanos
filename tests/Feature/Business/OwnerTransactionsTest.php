<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\OwnerTransaction;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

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
 * A business with a funded cashbox (opening 1000.00, EGP), a bank
 * account (opening 5000.00, EGP), a USD bank account (opening
 * 100.00), a cashier, an accountant and a manager. The chart
 * (with 3100/3200/4500) and the 2026 fiscal periods are seeded
 * so owner-transaction journals can post.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: CashAccount, 6: CashAccount, 7: CashAccount}
 */
function otxBusiness(): array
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
    $bank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'opening_balance' => '5000.0000',
    ]);
    $usdBank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'currency' => 'USD',
        'opening_balance' => '100.0000',
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $accountant, $manager, $cashbox, $bank, $usdBank];
}

/** The business's chart account for a code. */
function otxAccount(Business $business, string $code): ChartOfAccount
{
    return ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

/**
 * Records an owner transaction as $user and returns the created
 * record id. $overrides replace the default payload (other
 * income of 300.00 to 4500 from the cashbox, 2026-12-03).
 *
 * @param  array<string, mixed>  $overrides
 */
function otxCreate(Business $business, User $user, CashAccount $account, array $overrides = []): int
{
    actingAs($user);

    $payload = array_merge([
        'kind' => 'other_income',
        'cash_account_id' => $account->getKey(),
        'gl_account_id' => otxAccount($business, '4500')->getKey(),
        'amount' => '300.0000',
        'occurred_at' => '2026-12-03',
    ], $overrides);

    $response = post("/businesses/{$business->getKey()}/owner-transactions", $payload);
    $response->assertRedirect();

    return (int) OwnerTransaction::query()->latest('id')->firstOrFail()->getKey();
}

/** The journal posted for a source (owner_transaction / owner_transaction_reverse). */
function otxJournal(Business $business, string $sourceType, int $sourceId): JournalEntry
{
    return JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', $sourceType)
        ->where('source_id', $sourceId)
        ->firstOrFail();
}

/**
 * The debit/credit amounts of one journal line, by GL account
 * code. Null when the journal has no line on that account.
 *
 * @return array{debit: string, credit: string}|null
 */
function otxLeg(JournalEntry $entry, string $code): ?array
{
    $entry->loadMissing('lines.account');

    $line = $entry->lines->first(fn ($line) => $line->account->code === $code);

    if ($line === null) {
        return null;
    }

    return ['debit' => (string) $line->debit, 'credit' => (string) $line->credit];
}

/**
 * The GL net of one account code (debits − credits), scaled to 4.
 */
function otxGlNet(Business $business, string $code): string
{
    $account = otxAccount($business, $code);
    $debit = (string) JournalEntryLine::query()->where('gl_account_id', $account->getKey())->sum('debit');
    $credit = (string) JournalEntryLine::query()->where('gl_account_id', $account->getKey())->sum('credit');

    return (string) BigDecimal::of($debit)->minus(BigDecimal::of($credit))->toScale(4);
}

it('records other income to 4500: movement + journal, cash rises (E9.7)', function (): void {
    [$business, $owner, , , , $cashbox] = otxBusiness();

    $id = otxCreate($business, $owner, $cashbox);

    $record = OwnerTransaction::query()->findOrFail($id);
    expect($record->document_number)->toBe('OIN-0001')
        ->and($record->kind)->toBe(OwnerTransaction::KIND_OTHER_INCOME)
        ->and($record->status)->toBe(OwnerTransaction::STATUS_POSTED);

    $journal = otxJournal($business, 'owner_transaction', $id);
    expect(otxLeg($journal, '1110'))->toBe(['debit' => '300.0000', 'credit' => '0.0000'])
        ->and(otxLeg($journal, '4500'))->toBe(['debit' => '0.0000', 'credit' => '300.0000']);

    // One POSTED other_income movement, +300: the cashbox holds 1300.
    $movement = CashAccountMovement::query()
        ->where('source_type', 'owner_transaction')
        ->where('source_id', (string) $id)
        ->firstOrFail();
    expect($movement->movement_type)->toBe('other_income')
        ->and($movement->posting_status)->toBe(CashAccountMovement::STATUS_POSTED)
        ->and((string) BigDecimal::of(CashAccountMovement::balanceFor($cashbox))->toScale(4))->toBe('1300.0000');

    expect(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'owner_transactions.created')->count())->toBe(1);
});

it('records other income to a custom revenue account, never to 4500 by default (E9.7)', function (): void {
    [$business, $owner, , , , $cashbox] = otxBusiness();

    $scrap = ChartOfAccount::query()->create([
        'business_id' => $business->getKey(),
        'parent_id' => otxAccount($business, '4000')->getKey(),
        'code' => '4600',
        'name_ar' => 'إيراد بيع خردة',
        'name_en' => 'Scrap sales income',
        'account_type' => ChartOfAccount::TYPE_REVENUE,
        'normal_balance' => ChartOfAccount::NORMAL_CREDIT,
        'is_system' => false,
        'is_active' => true,
    ]);

    $id = otxCreate($business, $owner, $cashbox, ['gl_account_id' => $scrap->getKey()]);

    $journal = otxJournal($business, 'owner_transaction', $id);
    expect(otxLeg($journal, '4600'))->toBe(['debit' => '0.0000', 'credit' => '300.0000'])
        ->and(otxLeg($journal, '4500'))->toBeNull();
});

it('refuses sales and control accounts as the other-income account (E9.7)', function (): void {
    [$business, $owner, , , , $cashbox] = otxBusiness();

    foreach (['4000', '4100', '4200', '4300', '4400'] as $code) {
        actingAs($owner);
        postJson("/businesses/{$business->getKey()}/owner-transactions", [
            'kind' => 'other_income',
            'cash_account_id' => $cashbox->getKey(),
            'gl_account_id' => otxAccount($business, $code)->getKey(),
            'amount' => '100.0000',
            'occurred_at' => '2026-12-03',
        ])->assertStatus(422);
    }

    expect(OwnerTransaction::query()->count())->toBe(0)
        ->and(JournalEntry::query()->count())->toBe(0);
});

it('records an owner drawing: Dr 3200 / Cr cash, and refuses an overdraft drawing (E9.7)', function (): void {
    [$business, $owner, , , , $cashbox] = otxBusiness();

    $id = otxCreate($business, $owner, $cashbox, ['kind' => 'owner_drawing', 'amount' => '500.0000']);

    $record = OwnerTransaction::query()->findOrFail($id);
    expect($record->document_number)->toBe('DRW-0001')
        ->and($record->gl_account_id)->toBe(otxAccount($business, '3200')->getKey());

    $journal = otxJournal($business, 'owner_transaction', $id);
    expect(otxLeg($journal, '3200'))->toBe(['debit' => '500.0000', 'credit' => '0.0000'])
        ->and(otxLeg($journal, '1110'))->toBe(['debit' => '0.0000', 'credit' => '500.0000']);

    expect((string) BigDecimal::of(CashAccountMovement::balanceFor($cashbox))->toScale(4))->toBe('500.0000');

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/owner-transactions", [
        'kind' => 'owner_drawing',
        'cash_account_id' => $cashbox->getKey(),
        'amount' => '600.0000',
        'occurred_at' => '2026-12-03',
    ])->assertStatus(422);

    expect(OwnerTransaction::query()->count())->toBe(1);
});

it('records a capital injection: Dr bank / Cr 3100, bank balance rises (E9.7)', function (): void {
    [$business, $owner, , , , , $bank] = otxBusiness();

    $id = otxCreate($business, $owner, $bank, ['kind' => 'capital_injection', 'amount' => '2000.0000']);

    $record = OwnerTransaction::query()->findOrFail($id);
    expect($record->document_number)->toBe('CAP-0001')
        ->and($record->gl_account_id)->toBe(otxAccount($business, '3100')->getKey());

    $bankGlCode = AccountMappingResolver::accountFor($business, 'bank_account')?->code;
    $journal = otxJournal($business, 'owner_transaction', $id);
    expect($bankGlCode)->not->toBeNull()
        ->and(otxLeg($journal, (string) $bankGlCode))->toBe(['debit' => '2000.0000', 'credit' => '0.0000'])
        ->and(otxLeg($journal, '3100'))->toBe(['debit' => '0.0000', 'credit' => '2000.0000']);

    expect((string) BigDecimal::of(CashAccountMovement::balanceFor($bank))->toScale(4))->toBe('7000.0000');
});

it('refuses a frozen account, a foreign-currency account, a future date and a non-positive amount (E9.7)', function (): void {
    [$business, $owner, , , , $cashbox, , $usdBank] = otxBusiness();

    $frozen = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'status' => CashAccount::STATUS_FROZEN,
        'opening_balance' => '1000.0000',
    ]);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/owner-transactions", [
        'kind' => 'other_income',
        'cash_account_id' => $frozen->getKey(),
        'gl_account_id' => otxAccount($business, '4500')->getKey(),
        'amount' => '100.0000',
        'occurred_at' => '2026-12-03',
    ])->assertStatus(422);

    postJson("/businesses/{$business->getKey()}/owner-transactions", [
        'kind' => 'capital_injection',
        'cash_account_id' => $usdBank->getKey(),
        'amount' => '100.0000',
        'occurred_at' => '2026-12-03',
    ])->assertStatus(422);

    postJson("/businesses/{$business->getKey()}/owner-transactions", [
        'kind' => 'other_income',
        'cash_account_id' => $cashbox->getKey(),
        'gl_account_id' => otxAccount($business, '4500')->getKey(),
        'amount' => '100.0000',
        'occurred_at' => '2026-12-04',
    ])->assertStatus(422);

    postJson("/businesses/{$business->getKey()}/owner-transactions", [
        'kind' => 'other_income',
        'cash_account_id' => $cashbox->getKey(),
        'gl_account_id' => otxAccount($business, '4500')->getKey(),
        'amount' => '0.0000',
        'occurred_at' => '2026-12-03',
    ])->assertStatus(422);

    expect(OwnerTransaction::query()->count())->toBe(0);
});

it('reverses a record with a flipped journal and a compensating movement, and refuses a second reverse (E9.7)', function (): void {
    [$business, $owner, , , , $cashbox] = otxBusiness();

    $id = otxCreate($business, $owner, $cashbox);

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/owner-transactions/{$id}/reverse", [
        'reason' => '',
    ])->assertStatus(422);

    $response = post("/businesses/{$business->getKey()}/owner-transactions/{$id}/reverse", [
        'reason' => 'خطأ في المبلغ',
    ]);
    $response->assertRedirect();

    $record = OwnerTransaction::query()->findOrFail($id);
    expect($record->status)->toBe(OwnerTransaction::STATUS_REVERSED)
        ->and($record->reversal_reason)->toBe('خطأ في المبلغ')
        ->and($record->reversal_journal_entry_id)->not->toBeNull();

    // The two journals net to zero on both accounts.
    expect(otxGlNet($business, '1110'))->toBe('0.0000')
        ->and(otxGlNet($business, '4500'))->toBe('0.0000');

    $reversalJournal = otxJournal($business, 'owner_transaction_reverse', $id);
    expect(otxLeg($reversalJournal, '4500'))->toBe(['debit' => '300.0000', 'credit' => '0.0000'])
        ->and(otxLeg($reversalJournal, '1110'))->toBe(['debit' => '0.0000', 'credit' => '300.0000']);

    // The original movement is reversed with the link; the
    // compensating movement pays the 300 back out.
    $original = CashAccountMovement::query()
        ->where('source_type', 'owner_transaction')
        ->where('source_id', (string) $id)
        ->orderBy('id')
        ->firstOrFail();
    $compensating = CashAccountMovement::query()
        ->where('source_type', 'owner_transaction')
        ->where('source_id', (string) $id)
        ->orderBy('id', 'desc')
        ->firstOrFail();
    expect($original->posting_status)->toBe(CashAccountMovement::STATUS_REVERSED)
        ->and($original->reversal_id)->toBe($compensating->getKey())
        ->and($compensating->direction)->toBe(CashAccountMovement::DIRECTION_OUT)
        ->and((string) $compensating->signed_amount)->toBe('-300.0000')
        ->and((string) BigDecimal::of(CashAccountMovement::balanceFor($cashbox))->toScale(4))->toBe('1000.0000');

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/owner-transactions/{$id}/reverse", [
        'reason' => 'مرة أخرى',
    ])->assertStatus(422);
});

it('never shows sales, expenses or transfers in the owner-transactions list (E9.7)', function (): void {
    [$business, $owner, , , , $cashbox] = otxBusiness();

    otxCreate($business, $owner, $cashbox);

    // A sale receipt movement and an expense payout movement.
    app(RecordCashMovementAction::class)(
        $business, $cashbox, CashAccountMovement::DIRECTION_IN,
        '700.0000', 'EGP', 'sale_receipt', 'payment', 999, 'PAY-9999',
        [], $owner,
    );
    app(RecordCashMovementAction::class)(
        $business, $cashbox, CashAccountMovement::DIRECTION_OUT,
        '100.0000', 'EGP', 'expense_payout', 'expense', 998, 'EXP-9998',
        [], $owner,
    );

    actingAs($owner);
    get("/businesses/{$business->getKey()}/owner-transactions")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('records.data', 1)
            ->where('records.data.0.document_number', 'OIN-0001'));
});

it('attaches an evidence photo and refuses a non-image file (E9.7)', function (): void {
    [$business, $owner, , , , $cashbox] = otxBusiness();

    $id = otxCreate($business, $owner, $cashbox);

    actingAs($owner);
    $response = post("/businesses/{$business->getKey()}/owner-transactions/{$id}/attachments", [
        'file' => UploadedFile::fake()->image('evidence.jpg'),
    ]);
    $response->assertRedirect();

    expect(OwnerTransaction::query()->findOrFail($id)->attachments()->count())->toBe(1);

    postJson("/businesses/{$business->getKey()}/owner-transactions/{$id}/attachments", [
        'file' => UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload'),
    ])->assertStatus(422);
});

it('scopes owner transactions by permission: accountant views but cannot manage; manager and cashier cannot view (E9.7)', function (): void {
    [$business, $owner, $cashier, $accountant, $manager, $cashbox] = otxBusiness();

    $id = otxCreate($business, $owner, $cashbox);

    actingAs($accountant);
    get("/businesses/{$business->getKey()}/owner-transactions")->assertOk();
    get("/businesses/{$business->getKey()}/owner-transactions/{$id}")->assertOk();
    postJson("/businesses/{$business->getKey()}/owner-transactions", [
        'kind' => 'other_income',
        'cash_account_id' => $cashbox->getKey(),
        'gl_account_id' => otxAccount($business, '4500')->getKey(),
        'amount' => '100.0000',
        'occurred_at' => '2026-12-03',
    ])->assertStatus(403);

    actingAs($manager);
    get("/businesses/{$business->getKey()}/owner-transactions")->assertStatus(403);
    postJson("/businesses/{$business->getKey()}/owner-transactions", [
        'kind' => 'other_income',
        'cash_account_id' => $cashbox->getKey(),
        'gl_account_id' => otxAccount($business, '4500')->getKey(),
        'amount' => '100.0000',
        'occurred_at' => '2026-12-03',
    ])->assertStatus(403);

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/owner-transactions")->assertStatus(403);

    $stranger = createUser();
    actingAs($stranger);
    get("/businesses/{$business->getKey()}/owner-transactions")->assertStatus(404);
});
