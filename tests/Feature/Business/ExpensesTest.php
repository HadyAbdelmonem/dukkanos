<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Actions\CreateExpenseAction;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\Expense;
use App\Modules\Business\Models\RecurringExpense;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;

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
 * instapay account (opening 500.00, EGP), a USD bank account
 * (opening 100.00), a supplier, a cashier, an accountant and a
 * manager. The chart (with the F9.3 category accounts + 2120)
 * and the 2026 fiscal periods are seeded so accrual journals
 * can post.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: CashAccount, 6: CashAccount, 7: CashAccount, 8: Supplier}
 */
function expBusiness(): array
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
    $usdBank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'currency' => 'USD',
        'opening_balance' => '100.0000',
    ]);

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $accountant, $manager, $cashbox, $instapay, $usdBank, $supplier];
}

/** The business's chart account for a code. */
function expCategory(Business $business, string $code): ChartOfAccount
{
    return ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

/**
 * Creates an expense as $user and returns the created expense
 * id. $overrides replace the default payload.
 *
 * @param  array<string, mixed>  $overrides
 */
function expCreate(Business $business, User $user, array $overrides = []): int
{
    actingAs($user);

    $payload = array_merge([
        'gl_account_id' => expCategory($business, '5210')->getKey(),
        'total_amount' => '500.0000',
        'tax_amount' => '0.0000',
        'incurred_at' => '2026-12-03',
    ], $overrides);

    $response = post("/businesses/{$business->getKey()}/expenses", $payload);
    $response->assertRedirect();

    return (int) Expense::query()->latest('id')->firstOrFail()->getKey();
}

/** Pays $amount on an expense as $user. */
function expPay(Business $business, User $user, int $expenseId, CashAccount $account, string $amount): void
{
    actingAs($user);
    $response = post("/businesses/{$business->getKey()}/expenses/{$expenseId}/pay", [
        'cash_account_id' => $account->getKey(),
        'amount' => $amount,
    ]);
    $response->assertRedirect();
}

/** The journal posted for a source (expense / expense_payment / expense_cancel). */
function expJournal(Business $business, string $sourceType, int $sourceId): JournalEntry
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
function expLeg(JournalEntry $entry, string $code): ?array
{
    $entry->loadMissing('lines.account');

    $line = $entry->lines->first(fn ($line) => $line->account->code === $code);

    if ($line === null) {
        return null;
    }

    return ['debit' => (string) $line->debit, 'credit' => (string) $line->credit];
}

/**
 * The GL balance of one account code (credits minus debits for
 * a liability, debits minus credits for an asset/expense — here
 * the caller compares the signed net the way the test needs).
 * Returns debits − credits, scaled to 4.
 */
function expGlNet(Business $business, string $code): string
{
    $account = expCategory($business, $code);
    $debit = (string) JournalEntryLine::query()->where('gl_account_id', $account->getKey())->sum('debit');
    $credit = (string) JournalEntryLine::query()->where('gl_account_id', $account->getKey())->sum('credit');

    return (string) BigDecimal::of($debit)->minus(BigDecimal::of($credit))->toScale(4);
}

it('creates an unpaid expense with an accrual journal and zero cash outflow (E9.5)', function (): void {
    [$business, $owner, , , , $cashbox] = expBusiness();

    $id = expCreate($business, $owner);

    $expense = Expense::query()->findOrFail($id);
    expect($expense->expense_number)->toBe('EXP-0001')
        ->and($expense->status)->toBe(Expense::STATUS_UNPAID)
        ->and($expense->paidAmount())->toBe('0.0000');

    $journal = expJournal($business, 'expense', $id);
    expect(expLeg($journal, '5210'))->toBe(['debit' => '500.0000', 'credit' => '0.0000'])
        ->and(expLeg($journal, '2120'))->toBe(['debit' => '0.0000', 'credit' => '500.0000']);

    // The accrual moves no cash: the cashbox still holds 1000.
    expect((string) BigDecimal::of(CashAccountMovement::balanceFor($cashbox))->toScale(4))->toBe('1000.0000');
});

it('creates a paid expense at creation: movement + payment journal, cashbox reduced (E9.5)', function (): void {
    [$business, $owner, , , , $cashbox] = expBusiness();

    $id = expCreate($business, $owner, [
        'total_amount' => '300.0000',
        'pay_now' => ['cash_account_id' => $cashbox->getKey(), 'amount' => '300.0000'],
    ]);

    $expense = Expense::query()->findOrFail($id);
    expect($expense->status)->toBe(Expense::STATUS_PAID)
        ->and($expense->paidAmount())->toBe('300.0000');

    $movement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'expense')
        ->where('source_id', (string) $id)
        ->where('movement_type', 'expense_payout')
        ->firstOrFail();
    expect((string) $movement->signed_amount)->toBe('-300.0000');

    $journal = expJournal($business, 'expense_payment', (int) $movement->getKey());
    expect(expLeg($journal, '2120'))->toBe(['debit' => '300.0000', 'credit' => '0.0000'])
        ->and(expLeg($journal, '1110'))->toBe(['debit' => '0.0000', 'credit' => '300.0000']);

    expect((string) BigDecimal::of(CashAccountMovement::balanceFor($cashbox))->toScale(4))->toBe('700.0000');
});

it('pays partially then fully from two different accounts; the payable nets to zero (E9.5)', function (): void {
    [$business, $owner, , , , $cashbox, $instapay] = expBusiness();

    $id = expCreate($business, $owner);

    expPay($business, $owner, $id, $instapay, '200.0000');

    $expense = Expense::query()->findOrFail($id);
    expect($expense->status)->toBe(Expense::STATUS_PARTIALLY_PAID)
        ->and($expense->remainingAmount())->toBe('300.0000');

    expPay($business, $owner, $id, $cashbox, '300.0000');

    $expense = Expense::query()->findOrFail($id);
    expect($expense->status)->toBe(Expense::STATUS_PAID)
        ->and($expense->remainingAmount())->toBe('0.0000');

    // 2120: credited 500.00 at accrual, debited 200 + 300 — nets zero.
    expect(expGlNet($business, '2120'))->toBe('0.0000');
});

it('refuses overpayment and leaves no movement or journal behind (E9.5)', function (): void {
    [$business, $owner, , , , $cashbox] = expBusiness();

    $id = expCreate($business, $owner);

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/expenses/{$id}/pay", [
        'cash_account_id' => $cashbox->getKey(),
        'amount' => '500.0100',
    ])->assertStatus(422);

    expPay($business, $owner, $id, $cashbox, '500.0000');

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/expenses/{$id}/pay", [
        'cash_account_id' => $cashbox->getKey(),
        'amount' => '0.0100',
    ])->assertStatus(422);

    expect(CashAccountMovement::query()->where('source_type', 'expense')->count())->toBe(1)
        ->and(JournalEntry::query()->where('source_type', 'expense_payment')->count())->toBe(1);
});

it('refuses payment from a frozen account, a foreign-currency account, or an overdraft (E9.5)', function (): void {
    [$business, $owner, , , , $cashbox, , $usdBank] = expBusiness();

    $frozen = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'status' => CashAccount::STATUS_FROZEN,
        'opening_balance' => '1000.0000',
    ]);

    $id = expCreate($business, $owner);

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/expenses/{$id}/pay", [
        'cash_account_id' => $frozen->getKey(),
        'amount' => '10.0000',
    ])->assertStatus(422);

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/expenses/{$id}/pay", [
        'cash_account_id' => $usdBank->getKey(),
        'amount' => '10.0000',
    ])->assertStatus(422);

    // Overdraft, isolated: the expense is bigger than the cashbox
    // balance, so the refusal comes from the overdraft rule, not
    // from the remaining-balance cap.
    $bigId = expCreate($business, $owner, ['total_amount' => '1500.0000']);

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/expenses/{$bigId}/pay", [
        'cash_account_id' => $cashbox->getKey(),
        'amount' => '1000.0100',
    ])->assertStatus(422);

    expect(CashAccountMovement::query()->where('source_type', 'expense')->count())->toBe(0);
});

it('splits tax into the VAT input leg and refuses tax at or above the total (E9.5)', function (): void {
    [$business, $owner] = expBusiness();

    $id = expCreate($business, $owner, ['total_amount' => '114.0000', 'tax_amount' => '14.0000']);

    $journal = expJournal($business, 'expense', $id);
    expect(expLeg($journal, '5210'))->toBe(['debit' => '100.0000', 'credit' => '0.0000'])
        ->and(expLeg($journal, '1510'))->toBe(['debit' => '14.0000', 'credit' => '0.0000'])
        ->and(expLeg($journal, '2120'))->toBe(['debit' => '0.0000', 'credit' => '114.0000']);

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => expCategory($business, '5210')->getKey(),
        'total_amount' => '100.0000',
        'tax_amount' => '100.0000',
        'incurred_at' => '2026-12-03',
    ])->assertStatus(422);
});

it('validates category, vendor, branch and incurred date (E9.5)', function (): void {
    [$business, $owner, , , , , , , $supplier] = expBusiness();

    // A revenue account is not an expense category.
    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => expCategory($business, '4100')->getKey(),
        'total_amount' => '10.0000',
        'incurred_at' => '2026-12-03',
    ])->assertStatus(422);

    // A future incurred date is refused.
    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => expCategory($business, '5210')->getKey(),
        'total_amount' => '10.0000',
        'incurred_at' => '2026-12-04',
    ])->assertStatus(422);

    // A branch of another business is refused. (conversionProduct
    // returns [$product, ...] — destructuring it as a business
    // fed the PRODUCT's id in as business_id, which only passed
    // on SQLite by cross-table id coincidence; on MySQL it is a
    // 1452 — CI #15.)
    $otherBusiness = Business::factory()->create();
    $foreignBranch = createBranch(['business_id' => $otherBusiness->getKey()]);
    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => expCategory($business, '5210')->getKey(),
        'total_amount' => '10.0000',
        'incurred_at' => '2026-12-03',
        'branch_id' => $foreignBranch->getKey(),
    ])->assertStatus(422);

    // Vendor is optional (null ok) and links when given.
    $withoutVendor = expCreate($business, $owner, ['total_amount' => '10.0000']);
    expect(Expense::query()->findOrFail($withoutVendor)->supplier_id)->toBeNull();

    $withVendor = expCreate($business, $owner, ['total_amount' => '10.0000', 'supplier_id' => $supplier->getKey()]);
    expect(Expense::query()->findOrFail($withVendor)->supplier_id)->toBe($supplier->getKey());
});

it('cancels an unpaid expense by reversing its accrual, and refuses cancelling a paid one (E9.5)', function (): void {
    [$business, $owner, , , , $cashbox] = expBusiness();

    $id = expCreate($business, $owner);

    // A reason is required.
    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/expenses/{$id}/cancel", [])
        ->assertStatus(422);

    actingAs($owner);
    post("/businesses/{$business->getKey()}/expenses/{$id}/cancel", ['reason' => 'خطأ في الإدخال'])
        ->assertRedirect();

    $expense = Expense::query()->findOrFail($id);
    expect($expense->status)->toBe(Expense::STATUS_CANCELLED);

    $journal = expJournal($business, 'expense_cancel', $id);
    expect(expLeg($journal, '2120'))->toBe(['debit' => '500.0000', 'credit' => '0.0000'])
        ->and(expLeg($journal, '5210'))->toBe(['debit' => '0.0000', 'credit' => '500.0000']);
    expect(expGlNet($business, '2120'))->toBe('0.0000');

    // A partially paid expense cannot be cancelled.
    $paidId = expCreate($business, $owner, ['total_amount' => '100.0000']);
    expPay($business, $owner, $paidId, $cashbox, '40.0000');

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/expenses/{$paidId}/cancel", ['reason' => 'too late'])
        ->assertStatus(422);
});

it('attaches a receipt photo and refuses a non-image file (E9.5)', function (): void {
    [$business, $owner] = expBusiness();

    $id = expCreate($business, $owner);

    actingAs($owner);
    $response = post("/businesses/{$business->getKey()}/expenses/{$id}/attachments", [
        'file' => UploadedFile::fake()->image('receipt.jpg'),
    ]);
    $response->assertRedirect();

    expect(Attachment::query()->where('attachable_type', Expense::class)->where('attachable_id', $id)->count())->toBe(1);

    get("/businesses/{$business->getKey()}/expenses/{$id}")->assertOk();

    actingAs($owner);
    post("/businesses/{$business->getKey()}/expenses/{$id}/attachments", [
        'file' => UploadedFile::fake()->create('receipt.exe', 100, 'application/x-msdownload'),
    ])->assertSessionHasErrors('file');
});

it('generates one accrued expense per due occurrence and never duplicates on re-run (E9.6)', function (): void {
    [$business, $owner] = expBusiness();

    actingAs($owner);
    post("/businesses/{$business->getKey()}/recurring-expenses", [
        'gl_account_id' => expCategory($business, '5210')->getKey(),
        'amount' => '200.0000',
        'tax_amount' => '0.0000',
        'frequency' => 'monthly',
        'interval' => 1,
        'next_due_at' => '2026-12-03',
    ])->assertRedirect();

    $template = RecurringExpense::query()->latest('id')->firstOrFail();

    Artisan::call('expenses:generate-recurring');

    $generated = Expense::query()->where('recurring_expense_id', $template->getKey())->get();
    expect($generated)->toHaveCount(1);

    $expense = $generated->first();
    expect($expense->occurrence_date->format('Y-m-d'))->toBe('2026-12-03')
        ->and($expense->status)->toBe(Expense::STATUS_UNPAID)
        ->and($expense->total_amount)->toBe('200.0000');

    // The generated expense accrued: its journal exists.
    expJournal($business, 'expense', (int) $expense->getKey());

    // Generation moved the template forward one month.
    expect($template->fresh()->next_due_at->format('Y-m-d'))->toBe('2027-01-03');

    // A second run generates nothing.
    Artisan::call('expenses:generate-recurring');
    expect(Expense::query()->where('recurring_expense_id', $template->getKey())->count())->toBe(1);
});

it('skips an occurrence that already exists instead of duplicating it (E9.6)', function (): void {
    [$business, $owner] = expBusiness();

    actingAs($owner);
    post("/businesses/{$business->getKey()}/recurring-expenses", [
        'gl_account_id' => expCategory($business, '5210')->getKey(),
        'amount' => '200.0000',
        'frequency' => 'monthly',
        'interval' => 1,
        'next_due_at' => '2026-12-03',
    ])->assertRedirect();

    $template = RecurringExpense::query()->latest('id')->firstOrFail();

    // The occurrence already exists (created directly, as a
    // racing worker would have left it).
    app(CreateExpenseAction::class)(
        $business,
        [
            'gl_account_id' => expCategory($business, '5210')->getKey(),
            'total_amount' => '200.0000',
            'tax_amount' => '0.0000',
            'incurred_at' => '2026-12-03',
            'recurring_expense_id' => (int) $template->getKey(),
            'occurrence_date' => '2026-12-03',
        ],
        $owner,
    );

    Artisan::call('expenses:generate-recurring');

    expect(Expense::query()->where('recurring_expense_id', $template->getKey())->count())->toBe(1)
        ->and($template->fresh()->next_due_at->format('Y-m-d'))->toBe('2027-01-03');
});

it('pauses generation, resumes without backfill, and edits leave generated expenses untouched (E9.6)', function (): void {
    [$business, $owner] = expBusiness();

    actingAs($owner);
    post("/businesses/{$business->getKey()}/recurring-expenses", [
        'gl_account_id' => expCategory($business, '5210')->getKey(),
        'amount' => '200.0000',
        'frequency' => 'monthly',
        'interval' => 1,
        'next_due_at' => '2026-12-03',
    ])->assertRedirect();

    $template = RecurringExpense::query()->latest('id')->firstOrFail();

    // Pause: the due template generates nothing.
    actingAs($owner);
    post("/businesses/{$business->getKey()}/recurring-expenses/{$template->getKey()}/status", ['status' => 'paused'])
        ->assertRedirect();

    Artisan::call('expenses:generate-recurring');
    expect(Expense::query()->where('recurring_expense_id', $template->getKey())->count())->toBe(0);

    // Resume: the missed December occurrence is skipped, not
    // backfilled — the next due date jumps past today.
    actingAs($owner);
    post("/businesses/{$business->getKey()}/recurring-expenses/{$template->getKey()}/status", ['status' => 'active'])
        ->assertRedirect();

    $template = $template->fresh();
    expect($template->status)->toBe(RecurringExpense::STATUS_ACTIVE)
        ->and($template->next_due_at->format('Y-m-d'))->toBe('2027-01-03');

    Artisan::call('expenses:generate-recurring');
    expect(Expense::query()->where('recurring_expense_id', $template->getKey())->count())->toBe(0);

    // Edit the amount: future occurrences use it, and the change
    // is audited. (Move the due date to today first so the next
    // run actually generates.)
    actingAs($owner);
    $response = post("/businesses/{$business->getKey()}/recurring-expenses/{$template->getKey()}", [
        '_method' => 'PATCH',
        'gl_account_id' => expCategory($business, '5210')->getKey(),
        'amount' => '250.0000',
        'frequency' => 'monthly',
        'interval' => 1,
        'next_due_at' => '2026-12-03',
    ]);
    $response->assertRedirect();

    Artisan::call('expenses:generate-recurring');

    $generated = Expense::query()->where('recurring_expense_id', $template->getKey())->get();
    expect($generated)->toHaveCount(1)
        ->and($generated->first()->total_amount)->toBe('250.0000');

    expect(AuditLog::query()->where('auditable_type', RecurringExpense::class)->where('auditable_id', $template->getKey())->count())->toBeGreaterThanOrEqual(3);
});

it('scopes expenses by permission: cashier views but cannot create; a stranger sees nothing', function (): void {
    [$business, , $cashier] = expBusiness();

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/expenses")->assertOk();

    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => expCategory($business, '5210')->getKey(),
        'total_amount' => '10.0000',
        'incurred_at' => '2026-12-03',
    ])->assertStatus(403);

    $stranger = createUser();
    actingAs($stranger);
    get("/businesses/{$business->getKey()}/expenses")->assertNotFound();
});
