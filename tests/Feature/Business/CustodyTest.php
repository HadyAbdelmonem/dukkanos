<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Models\EmployeeAdvance;
use App\Modules\Business\Models\EmployeeAdvanceInstallment;
use App\Modules\Business\Models\EmployeeCustody;
use App\Modules\Business\Models\EmployeeCustodySettlement;
use App\Modules\Business\Models\EmployeeShortageCharge;
use App\Modules\Business\Services\EmployeeLedgerService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ApplyStockCountAction;
use App\Modules\Inventory\Actions\CountStockCountAction;
use App\Modules\Inventory\Actions\CreateStockCountAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Actions\ReviewStockCountAction;
use App\Modules\Inventory\Actions\SnapshotStockCountAction;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Models\Warehouse;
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
 * E9.11/E9.12 — custody & advances. A business with a funded
 * bank account (opening 5000.00, EGP), a cashbox (1000.00), a
 * cashier, an accountant, a manager, and an employee member.
 * The chart and the 2026 fiscal periods are seeded so the
 * custody journals can post. The conversion product holds 10
 * units at 25.0000 in the warehouse, so a stock count can
 * produce a 2-unit shortage worth 50.0000. A 5210 rent account
 * is created under 5200 as the expense category.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: User, 6: CashAccount, 7: CashAccount, 8: Warehouse, 9: Product, 10: ChartOfAccount}
 */
function cusBusiness(): array
{
    [$product] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    $bank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'opening_balance' => '5000.0000',
    ]);
    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '1000.0000',
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    $employee = createUser();
    addMemberWithRole($employee, $business, RoleTemplates::TEMPLATE_CASHIER);

    app(PostOpeningStockAction::class)($business, [[
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'quantity' => '10.000',
        'unit_cost' => '25.0000',
    ]], $owner);

    // The seeded chart already carries the nine F9.3 expense
    // categories under 5200; 5210 rent is the fixture category.
    $rent = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '5210')
        ->firstOrFail();

    return [$business, $owner, $cashier, $accountant, $manager, $employee, $bank, $cashbox, $warehouse, $product, $rent];
}

/** The net debit − credit on the business's chart account for a code. */
function cusGlNet(Business $business, string $code): string
{
    $account = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();

    $debit = (string) JournalEntryLine::query()->where('gl_account_id', $account->getKey())->sum('debit');
    $credit = (string) JournalEntryLine::query()->where('gl_account_id', $account->getKey())->sum('credit');

    return (string) BigDecimal::of($debit)->minus(BigDecimal::of($credit))->toScale(4);
}

/** One journal's debit and credit on the account for a code. */
/** @return array{debit: string, credit: string} */
function cusLeg(Business $business, int $journalId, string $code): array
{
    $account = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();

    $line = JournalEntryLine::query()
        ->where('journal_entry_id', $journalId)
        ->where('gl_account_id', $account->getKey())
        ->first();

    if ($line === null) {
        return ['debit' => '0.0000', 'credit' => '0.0000'];
    }

    return ['debit' => (string) $line->debit, 'credit' => (string) $line->credit];
}

/**
 * Issues a custody as $user and returns the created custody id.
 *
 * @param  array<string, mixed>  $overrides
 */
function cusIssueCustody(Business $business, User $user, User $employee, CashAccount $account, array $overrides = []): int
{
    actingAs($user);

    $payload = array_merge([
        'employee_id' => (int) $employee->getKey(),
        'cash_account_id' => (int) $account->getKey(),
        'amount' => '100.0000',
        'issued_date' => '2026-12-03',
        'purpose' => 'مشتريات سوق',
    ], $overrides);

    postJson("/businesses/{$business->getKey()}/custody", $payload)->assertCreated();

    return (int) EmployeeCustody::query()->latest('id')->firstOrFail()->getKey();
}

/**
 * Issues an advance as $user and returns the created advance id.
 *
 * @param  array<string, mixed>  $overrides
 */
function cusIssueAdvance(Business $business, User $user, User $employee, CashAccount $account, array $overrides = []): int
{
    actingAs($user);

    $payload = array_merge([
        'employee_id' => (int) $employee->getKey(),
        'cash_account_id' => (int) $account->getKey(),
        'amount' => '100.0000',
        'issued_date' => '2026-12-03',
        'installments' => [
            ['due_date' => '2026-12-10', 'amount' => '60.0000'],
            ['due_date' => '2026-12-20', 'amount' => '40.0000'],
        ],
    ], $overrides);

    postJson("/businesses/{$business->getKey()}/advances", $payload)->assertCreated();

    return (int) EmployeeAdvance::query()->latest('id')->firstOrFail()->getKey();
}

/**
 * Applies a stock count on the fixture product counted at 8
 * of 10 units — a 2-unit shortage worth 50.0000 — and returns
 * the applied line id.
 */
function cusAppliedShortageLine(Business $business, User $owner, Warehouse $warehouse, Product $product): int
{
    $count = app(CreateStockCountAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    $snapshotted = app(SnapshotStockCountAction::class)($count, [], $owner);
    $line = $snapshotted->lines()->firstOrFail();

    app(CountStockCountAction::class)($snapshotted, [
        (int) $line->getKey() => '8.000',
    ], $owner);

    $reviewed = app(ReviewStockCountAction::class)($snapshotted->fresh(), $owner);
    app(ApplyStockCountAction::class)($reviewed, $owner);

    return (int) StockCountLine::query()
        ->where('stock_count_id', $reviewed->getKey())
        ->firstOrFail()
        ->getKey();
}

/** The approval payload for $approver (password 'password'). */
/** @return array{approver_email: string, approver_password: string, reason: string} */
function cusApproval(User $approver): array
{
    return [
        'approver_email' => (string) $approver->email,
        'approver_password' => 'password',
        'reason' => 'تحقيق موثق: العجز على الموظف',
    ];
}

it('issues a custody posting Dr 1421 / Cr cashbox with the employee as counterparty (E9.11)', function (): void {
    [$business, $owner, , , , $employee, , $cashbox] = cusBusiness();

    $custodyId = cusIssueCustody($business, $owner, $employee, $cashbox);

    $custody = EmployeeCustody::query()->findOrFail($custodyId);

    expect($custody->document_number)->toStartWith('CUS-')
        ->and($custody->status)->toBe(EmployeeCustody::STATUS_OPEN)
        ->and($custody->remainingAmount())->toBe('100.0000');

    $legs = cusLeg($business, (int) $custody->issue_journal_entry_id, '1421');
    expect($legs['debit'])->toBe('100.0000');

    $legs = cusLeg($business, (int) $custody->issue_journal_entry_id, '1110');
    expect($legs['credit'])->toBe('100.0000');

    $movement = CashAccountMovement::query()
        ->where('source_type', 'employee_custody')
        ->where('source_id', (string) $custodyId)
        ->firstOrFail();

    expect($movement->movement_type)->toBe('employee_custody_issue')
        ->and($movement->signed_amount)->toBe('-100.0000')
        ->and((int) $movement->counterparty_id)->toBe((int) $employee->getKey())
        ->and($movement->counterparty_type)->toBe('user');

    expect(cusGlNet($business, '1421'))->toBe('100.0000');
});

it('settles a receipt Dr category / Cr 1421 and refuses the same receipt twice (E9.11)', function (): void {
    [$business, $owner, , , , $employee, , $cashbox, , , $rent] = cusBusiness();

    $custodyId = cusIssueCustody($business, $owner, $employee, $cashbox);

    actingAs($owner);

    $payload = [
        'gl_account_id' => (int) $rent->getKey(),
        'amount' => '30.0000',
        'description' => 'إيجار مخزن',
        'receipt_number' => 'R-1',
        'settled_at' => '2026-12-03',
    ];

    postJson("/businesses/{$business->getKey()}/custody/{$custodyId}/settle", $payload)->assertCreated();

    $settlement = EmployeeCustodySettlement::query()->latest('id')->firstOrFail();

    $legs = cusLeg($business, (int) $settlement->journal_entry_id, '5210');
    expect($legs['debit'])->toBe('30.0000');

    $legs = cusLeg($business, (int) $settlement->journal_entry_id, '1421');
    expect($legs['credit'])->toBe('30.0000');

    expect(EmployeeCustody::query()->findOrFail($custodyId)->remainingAmount())->toBe('70.0000');
    expect(cusGlNet($business, '1421'))->toBe('70.0000');

    postJson("/businesses/{$business->getKey()}/custody/{$custodyId}/settle", $payload)->assertUnprocessable();
});

it('settles a receipt with a photo attached to the settlement (E9.11)', function (): void {
    [$business, $owner, , , , $employee, , $cashbox, , , $rent] = cusBusiness();

    $custodyId = cusIssueCustody($business, $owner, $employee, $cashbox);

    actingAs($owner);

    $response = post("/businesses/{$business->getKey()}/custody/{$custodyId}/settle", [
        'gl_account_id' => (int) $rent->getKey(),
        'amount' => '10.0000',
        'description' => 'إيجار',
        'settled_at' => '2026-12-03',
        'attachment' => UploadedFile::fake()->image('receipt.jpg'),
    ]);
    $response->assertRedirect();

    $settlement = EmployeeCustodySettlement::query()->latest('id')->firstOrFail();

    expect($settlement->attachments()->count())->toBe(1);
});

it('refuses a settlement and a return beyond the remaining balance (E9.11)', function (): void {
    [$business, $owner, , , , $employee, , $cashbox, , , $rent] = cusBusiness();

    $custodyId = cusIssueCustody($business, $owner, $employee, $cashbox);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/custody/{$custodyId}/settle", [
        'gl_account_id' => (int) $rent->getKey(),
        'amount' => '120.0000',
        'description' => 'أكثر من العهدة',
        'settled_at' => '2026-12-03',
    ])->assertUnprocessable();

    postJson("/businesses/{$business->getKey()}/custody/{$custodyId}/return", [
        'amount' => '120.0000',
    ])->assertUnprocessable();

    postJson("/businesses/{$business->getKey()}/custody/{$custodyId}/settle", [
        'gl_account_id' => (int) $rent->getKey(),
        'amount' => '100.0000',
        'description' => 'كل العهدة',
        'settled_at' => '2026-12-03',
    ])->assertCreated();

    expect(EmployeeCustody::query()->findOrFail($custodyId)->status)->toBe(EmployeeCustody::STATUS_SETTLED);

    postJson("/businesses/{$business->getKey()}/custody/{$custodyId}/settle", [
        'gl_account_id' => (int) $rent->getKey(),
        'amount' => '1.0000',
        'description' => 'بعد الإغلاق',
        'settled_at' => '2026-12-03',
    ])->assertUnprocessable();
});

it('returns the remainder Dr cashbox / Cr 1421 with a movement IN (E9.11)', function (): void {
    [$business, $owner, , , , $employee, , $cashbox] = cusBusiness();

    $custodyId = cusIssueCustody($business, $owner, $employee, $cashbox);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/custody/{$custodyId}/return", [
        'amount' => '40.0000',
        'returned_at' => '2026-12-03',
    ])->assertOk();

    $custody = EmployeeCustody::query()->findOrFail($custodyId);

    expect($custody->returned_amount)->toBe('40.0000')
        ->and($custody->remainingAmount())->toBe('60.0000')
        ->and($custody->status)->toBe(EmployeeCustody::STATUS_OPEN);

    $movement = CashAccountMovement::query()
        ->where('source_type', 'employee_custody')
        ->where('source_id', (string) $custodyId)
        ->where('movement_type', 'employee_custody_return')
        ->firstOrFail();

    expect($movement->signed_amount)->toBe('40.0000');
    expect(cusGlNet($business, '1421'))->toBe('60.0000');
});

it('keeps a carried balance open and shows it on the statement (E9.11)', function (): void {
    [$business, $owner, , , , $employee, , $cashbox, , , $rent] = cusBusiness();

    $custodyId = cusIssueCustody($business, $owner, $employee, $cashbox);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/custody/{$custodyId}/settle", [
        'gl_account_id' => (int) $rent->getKey(),
        'amount' => '30.0000',
        'description' => 'إيجار',
        'settled_at' => '2026-12-03',
    ])->assertCreated();

    postJson("/businesses/{$business->getKey()}/custody/{$custodyId}/return", [
        'amount' => '20.0000',
        'returned_at' => '2026-12-03',
    ])->assertOk();

    $custody = EmployeeCustody::query()->findOrFail($custodyId);

    expect($custody->status)->toBe(EmployeeCustody::STATUS_OPEN)
        ->and($custody->remainingAmount())->toBe('50.0000');

    $statement = app(EmployeeLedgerService::class)->statement($business, $employee);

    expect($statement)->toHaveCount(3)
        ->and($statement[0]['kind'])->toBe('custody_issue')
        ->and($statement[0]['amount'])->toBe('100.0000')
        ->and($statement[1]['kind'])->toBe('custody_settlement')
        ->and($statement[1]['amount'])->toBe('-30.0000')
        ->and($statement[2]['kind'])->toBe('custody_return')
        ->and($statement[2]['amount'])->toBe('-20.0000')
        ->and($statement[2]['balance'])->toBe('50.0000');

    get("/businesses/{$business->getKey()}/custody/employees/{$employee->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Custody/Employee')
            ->where('custodyBalance', '50.0000'));
});

it('issues an advance from the cashbox only and refuses the bank (E9.12)', function (): void {
    [$business, $owner, , , , $employee, $bank, $cashbox] = cusBusiness();

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/advances", [
        'employee_id' => (int) $employee->getKey(),
        'cash_account_id' => (int) $bank->getKey(),
        'amount' => '100.0000',
        'issued_date' => '2026-12-03',
        'installments' => [
            ['due_date' => '2026-12-10', 'amount' => '100.0000'],
        ],
    ])->assertUnprocessable();

    $advanceId = cusIssueAdvance($business, $owner, $employee, $cashbox);

    $advance = EmployeeAdvance::query()->findOrFail($advanceId);

    expect($advance->document_number)->toStartWith('ADV-')
        ->and($advance->status)->toBe(EmployeeAdvance::STATUS_OPEN);

    $legs = cusLeg($business, (int) $advance->issue_journal_entry_id, '1422');
    expect($legs['debit'])->toBe('100.0000');

    $legs = cusLeg($business, (int) $advance->issue_journal_entry_id, '1110');
    expect($legs['credit'])->toBe('100.0000');

    $movement = CashAccountMovement::query()
        ->where('source_type', 'employee_advance')
        ->where('source_id', (string) $advanceId)
        ->firstOrFail();

    expect($movement->movement_type)->toBe('employee_advance_issue')
        ->and($movement->signed_amount)->toBe('-100.0000')
        ->and((int) $movement->counterparty_id)->toBe((int) $employee->getKey());

    expect(cusGlNet($business, '1422'))->toBe('100.0000');
});

it('repays an advance Dr cash / Cr 1422, fills installments oldest-first, and refuses over-repayment (E9.12)', function (): void {
    [$business, $owner, , , , $employee, , $cashbox] = cusBusiness();

    $advanceId = cusIssueAdvance($business, $owner, $employee, $cashbox);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/advances/{$advanceId}/repay", [
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '101.0000',
        'repaid_at' => '2026-12-03',
    ])->assertUnprocessable();

    $advance = EmployeeAdvance::query()->findOrFail($advanceId);

    expect($advance->status)->toBe(EmployeeAdvance::STATUS_OPEN);

    postJson("/businesses/{$business->getKey()}/advances/{$advanceId}/repay", [
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '70.0000',
        'repaid_at' => '2026-12-03',
    ])->assertCreated();

    $advance->refresh();

    expect($advance->repaid_amount)->toBe('70.0000')
        ->and($advance->remainingAmount())->toBe('30.0000')
        ->and($advance->status)->toBe(EmployeeAdvance::STATUS_PARTIALLY_REPAID);

    $installments = EmployeeAdvanceInstallment::query()
        ->where('advance_id', $advanceId)
        ->orderBy('due_date')
        ->get();

    expect($installments[0]->status)->toBe(EmployeeAdvanceInstallment::STATUS_PAID)
        ->and($installments[0]->paid_amount)->toBe('60.0000')
        ->and($installments[1]->status)->toBe(EmployeeAdvanceInstallment::STATUS_PENDING)
        ->and($installments[1]->paid_amount)->toBe('10.0000');

    $repayment = $advance->repayments()->latest('id')->firstOrFail();

    $legs = cusLeg($business, (int) $repayment->journal_entry_id, '1110');
    expect($legs['debit'])->toBe('70.0000');

    $legs = cusLeg($business, (int) $repayment->journal_entry_id, '1422');
    expect($legs['credit'])->toBe('70.0000');

    expect(cusGlNet($business, '1422'))->toBe('30.0000');

    postJson("/businesses/{$business->getKey()}/advances/{$advanceId}/repay", [
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '31.0000',
        'repaid_at' => '2026-12-03',
    ])->assertUnprocessable();

    postJson("/businesses/{$business->getKey()}/advances/{$advanceId}/repay", [
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '30.0000',
        'repaid_at' => '2026-12-03',
    ])->assertCreated();

    $advance->refresh();

    expect($advance->status)->toBe(EmployeeAdvance::STATUS_REPAID)
        ->and($advance->remainingAmount())->toBe('0.0000');
    expect(cusGlNet($business, '1422'))->toBe('0.0000');
});

it('enforces the custody and advance limits at issue (E9.11, E9.12)', function (): void {
    [$business, $owner, , , , $employee, $bank, $cashbox] = cusBusiness();

    $business->settings->update([
        'employee_custody_limit' => '150.0000',
        'employee_advance_limit' => '50.0000',
    ]);

    cusIssueCustody($business, $owner, $employee, $cashbox);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/custody", [
        'employee_id' => (int) $employee->getKey(),
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '60.0000',
        'issued_date' => '2026-12-03',
    ])->assertUnprocessable();

    postJson("/businesses/{$business->getKey()}/advances", [
        'employee_id' => (int) $employee->getKey(),
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '60.0000',
        'issued_date' => '2026-12-03',
        'installments' => [
            ['due_date' => '2026-12-10', 'amount' => '60.0000'],
        ],
    ])->assertUnprocessable();

    $advanceId = cusIssueAdvance($business, $owner, $employee, $cashbox, [
        'amount' => '50.0000',
        'installments' => [
            ['due_date' => '2026-12-10', 'amount' => '50.0000'],
        ],
    ]);

    expect(EmployeeAdvance::query()->findOrFail($advanceId)->amount)->toBe('50.0000');
});

it('refuses a stock shortage charge without approval and when the maker approves it (E9.12)', function (): void {
    [$business, $owner, , , $manager, $employee, , , $warehouse, $product] = cusBusiness();

    $business->settings->update(['shortage_policy' => BusinessSettings::SHORTAGE_EMPLOYEE_RECEIVABLE]);

    $lineId = cusAppliedShortageLine($business, $owner, $warehouse, $product);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/shortage-charges", [
        'employee_id' => (int) $employee->getKey(),
        'stock_count_line_id' => $lineId,
        'amount' => '50.0000',
        'reason' => 'عجز جرد',
    ])->assertUnprocessable();

    postJson("/businesses/{$business->getKey()}/shortage-charges", [
        'employee_id' => (int) $employee->getKey(),
        'stock_count_line_id' => $lineId,
        'amount' => '50.0000',
        'reason' => 'عجز جرد',
        'approval' => cusApproval($owner),
    ])->assertUnprocessable();

    postJson("/businesses/{$business->getKey()}/shortage-charges", [
        'employee_id' => (int) $employee->getKey(),
        'stock_count_line_id' => $lineId,
        'amount' => '50.0000',
        'reason' => 'عجز جرد',
        'approval' => cusApproval($manager),
    ])->assertCreated();

    $charge = EmployeeShortageCharge::query()->latest('id')->firstOrFail();

    expect((int) $charge->approver_id)->toBe((int) $manager->getKey())
        ->and($charge->amount)->toBe('50.0000');

    $legs = cusLeg($business, (int) $charge->journal_entry_id, '1422');
    expect($legs['debit'])->toBe('50.0000');

    $legs = cusLeg($business, (int) $charge->journal_entry_id, '5300');
    expect($legs['credit'])->toBe('50.0000');
});

it('refuses a stock shortage charge under the business-loss policy (E9.12)', function (): void {
    [$business, $owner, , , $manager, $employee, , , $warehouse, $product] = cusBusiness();

    // The default policy is business_loss.
    $lineId = cusAppliedShortageLine($business, $owner, $warehouse, $product);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/shortage-charges", [
        'employee_id' => (int) $employee->getKey(),
        'stock_count_line_id' => $lineId,
        'amount' => '50.0000',
        'reason' => 'عجز جرد',
        'approval' => cusApproval($manager),
    ])->assertUnprocessable();

    expect(EmployeeShortageCharge::query()->count())->toBe(0);
});

it('refuses a second charge on the same line and caps the charge at the loss value (E9.12)', function (): void {
    [$business, $owner, , , $manager, $employee, , , $warehouse, $product] = cusBusiness();

    $business->settings->update(['shortage_policy' => BusinessSettings::SHORTAGE_EMPLOYEE_RECEIVABLE]);

    $lineId = cusAppliedShortageLine($business, $owner, $warehouse, $product);

    actingAs($owner);

    $payload = [
        'employee_id' => (int) $employee->getKey(),
        'stock_count_line_id' => $lineId,
        'amount' => '50.0001',
        'reason' => 'عجز جرد',
        'approval' => cusApproval($manager),
    ];

    postJson("/businesses/{$business->getKey()}/shortage-charges", $payload)->assertUnprocessable();

    $payload['amount'] = '50.0000';

    postJson("/businesses/{$business->getKey()}/shortage-charges", $payload)->assertCreated();

    postJson("/businesses/{$business->getKey()}/shortage-charges", $payload)->assertUnprocessable();

    expect(EmployeeShortageCharge::query()->count())->toBe(1);
});

it('lands a cash-session shortage on the holder statement under the employee policy (E9.12)', function (): void {
    [$business, $owner, $cashier, $accountant, , , , $cashbox] = cusBusiness();

    $business->settings->update(['shortage_policy' => BusinessSettings::SHORTAGE_EMPLOYEE_RECEIVABLE]);

    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions", [
        'float_amount' => '1000.0000',
    ])->assertRedirect();

    $sessionId = (int) CashSession::query()->latest('id')->firstOrFail()->getKey();

    app(RecordCashMovementAction::class)(
        $business, $cashbox, CashAccountMovement::DIRECTION_IN, '114.0000', 'EGP',
        'customer_collection', 'manual', 1, 'M-1', [], $owner,
    );

    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'counted_closing' => '1110.0000',
    ])->assertRedirect();

    actingAs($accountant);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/review", [
        'decision' => 'approve',
        'reason' => 'تحقيق موثق: العجز على الكاشير',
    ])->assertRedirect();

    expect(cusGlNet($business, '1422'))->toBe('4.0000');

    $statement = app(EmployeeLedgerService::class)->statement($business, $cashier);

    expect($statement)->toHaveCount(1)
        ->and($statement[0]['kind'])->toBe('cash_session_shortage')
        ->and($statement[0]['amount'])->toBe('4.0000')
        ->and($statement[0]['balance'])->toBe('4.0000');

    actingAs($owner);
    get("/businesses/{$business->getKey()}/custody/employees/{$cashier->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Custody/Employee')
            ->where('shortageBalance', '4.0000'));
});

it('reconciles both GL accounts to zero after custody, advance, repayment and charge (E9.11, E9.12)', function (): void {
    [$business, $owner, , , $manager, $employee, , $cashbox, $warehouse, $product, $rent] = cusBusiness();

    $business->settings->update(['shortage_policy' => BusinessSettings::SHORTAGE_EMPLOYEE_RECEIVABLE]);

    $custodyId = cusIssueCustody($business, $owner, $employee, $cashbox);
    $advanceId = cusIssueAdvance($business, $owner, $employee, $cashbox);

    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/advances/{$advanceId}/repay", [
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '20.0000',
        'repaid_at' => '2026-12-03',
    ])->assertCreated();

    $lineId = cusAppliedShortageLine($business, $owner, $warehouse, $product);

    postJson("/businesses/{$business->getKey()}/shortage-charges", [
        'employee_id' => (int) $employee->getKey(),
        'stock_count_line_id' => $lineId,
        'amount' => '50.0000',
        'reason' => 'عجز جرد',
        'approval' => cusApproval($manager),
    ])->assertCreated();

    // Custody 100 stays open; advance 100 − 20 repaid = 80;
    // shortage 50. GL 1421 = 100, GL 1422 = 80 + 50 = 130.
    expect(cusGlNet($business, '1421'))->toBe('100.0000')
        ->and(cusGlNet($business, '1422'))->toBe('130.0000');

    $reconcile = app(EmployeeLedgerService::class)->reconcile($business);

    expect($reconcile['custody_difference'])->toBe('0.0000')
        ->and($reconcile['receivables_difference'])->toBe('0.0000');

    get("/businesses/{$business->getKey()}/custody")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Custody/Index')
            ->where('reconcile.custody_difference', '0.0000')
            ->where('reconcile.receivables_difference', '0.0000'));
});

it('lets a cashier view but not manage, and hides the business from a stranger (E9.11)', function (): void {
    [$business, $owner, $cashier, , , $employee, , $cashbox] = cusBusiness();

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/custody")->assertOk();

    postJson("/businesses/{$business->getKey()}/custody", [
        'employee_id' => (int) $employee->getKey(),
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '10.0000',
        'issued_date' => '2026-12-03',
    ])->assertForbidden();

    $stranger = createUser();
    actingAs($stranger);
    get("/businesses/{$business->getKey()}/custody")->assertNotFound();
});
