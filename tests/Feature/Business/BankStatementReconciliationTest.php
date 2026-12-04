<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\BankStatement;
use App\Modules\Business\Models\BankStatementItem;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Services\ReportService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-09 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * Fixture: a business with a bank account (opening 0) and a
 * cashbox. At Dec 3 (test-now pinned there while building): a
 * customer receipt +100 into the bank (unapplied) and a supplier
 * payment −50 out of the bank — plus a 500 capital injection
 * into the cashbox, which the statement report must ignore.
 *
 * @return array{0: Business, 1: User, 2: CashAccount, 3: CashAccount, 4: CashAccountMovement, 5: CashAccountMovement, 6: User}
 */
function bstBusiness(): array
{
    CarbonImmutable::setTestNow('2026-12-03 12:00:00');

    [$p1] = conversionProduct();
    $business = $p1->business;
    $owner = auth()->user();

    $p1->update(['tax_class' => 'exempt']);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '0.0000',
    ]);
    $bank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'opening_balance' => '0.0000',
    ]);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل الكشف',
        'phone' => '01001234567',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 30,
    ]);
    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'payment_terms_days' => 30,
    ]);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER, cashAccountId: (int) $cashbox->getKey());

    actingAs($owner);

    bstReceive($business, $owner, $customer, '100.0000', 'bst-in-1', $bank, 'cash');
    bstPaySupplier($business, $owner, $supplier, '50.0000', 'bst-out-1', $bank, 'cash');

    // 500 into the cashbox — the statement report must ignore it.
    $capital = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '3100')
        ->firstOrFail();
    post("/businesses/{$business->getKey()}/owner-transactions", [
        'kind' => 'capital_injection',
        'cash_account_id' => (int) $cashbox->getKey(),
        'gl_account_id' => (int) $capital->getKey(),
        'amount' => '500',
        'occurred_at' => '2026-12-03',
    ])->assertRedirect();

    CarbonImmutable::setTestNow('2026-12-09 12:00:00');

    $in = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('cash_account_id', $bank->getKey())
        ->where('signed_amount', '100.0000')
        ->firstOrFail();
    $out = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('cash_account_id', $bank->getKey())
        ->where('signed_amount', '-50.0000')
        ->firstOrFail();

    return [$business, $owner, $bank, $cashbox, $in, $out, $cashier];
}

function bstReceive(Business $business, User $owner, Customer $customer, string $amount, string $key, CashAccount $account, string $methodCode): void
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $methodCode)
        ->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => $amount,
        'branch_id' => (int) $account->branch_id,
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $account->getKey(),
        'amount' => $amount,
        'external_reference' => 'BST-REF-IN',
    ]], [], $key, $owner);
}

function bstPaySupplier(Business $business, User $owner, Supplier $supplier, string $amount, string $key, CashAccount $account, string $methodCode): void
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $methodCode)
        ->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => $amount,
        'branch_id' => (int) $account->branch_id,
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $account->getKey(),
        'amount' => $amount,
        'external_reference' => 'BST-REF-OUT',
    ]], [], $key, $owner);
}

function bstCsv(): string
{
    return "date,reference,description,amount\n"
        ."2026-12-03,BST-IN-1,تحصيل عميل,100.0000\n"
        ."2026-12-03,BST-OUT-1,دفعة مورد,-50.0000\n";
}

/** @return array{statement: BankStatement, items: Collection<int, BankStatementItem>} */
function bstImport(Business $business, CashAccount $bank, string $csv, string $opening = '0', string $closing = '50', string $from = '2026-12-01', string $to = '2026-12-09'): array
{
    // post() (multipart), not postJson: the endpoint takes a file.
    $response = post("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements", [
        'period_from' => $from,
        'period_to' => $to,
        'opening_balance' => $opening,
        'closing_balance' => $closing,
        'file' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
    ]);

    $response->assertRedirect();

    $statement = BankStatement::query()
        ->where('business_id', $business->getKey())
        ->where('cash_account_id', $bank->getKey())
        ->latest('id')
        ->firstOrFail();

    return ['statement' => $statement, 'items' => $statement->items()->orderBy('id')->get()];
}

/** @return array<string, mixed> */
function bstReport(Business $business, User $owner): array
{
    return app(ReportService::class)->run($business, 'unmatched_statement_items', '2026-12-01', '2026-12-09', null, $owner);
}

it('imports a CSV statement and ties opening + lines to the stated closing', function (): void {
    [$business, $owner, $bank] = bstBusiness();

    // The import posts NOTHING: no new journal, no new movement.
    $journals = JournalEntry::query()->where('business_id', $business->getKey())->count();
    $movements = CashAccountMovement::query()->where('business_id', $business->getKey())->count();
    expect($movements)->toBe(3);

    $imported = bstImport($business, $bank, bstCsv());

    expect($imported['statement']->status)->toBe(BankStatement::STATUS_DRAFT)
        ->and($imported['items'])->toHaveCount(2)
        ->and($imported['items'][0]->amount)->toBe('100.0000')
        ->and($imported['items'][1]->amount)->toBe('-50.0000')
        ->and($imported['statement']->source_filename)->toBe('statement.csv')
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe($journals)
        ->and(CashAccountMovement::query()->where('business_id', $business->getKey())->count())->toBe($movements);
});

it('refuses an import whose lines do not sum to the stated closing', function (): void {
    [$business, , $bank] = bstBusiness();

    post("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements", [
        'period_from' => '2026-12-01',
        'period_to' => '2026-12-09',
        'opening_balance' => '0',
        'closing_balance' => '999',
        'file' => UploadedFile::fake()->createWithContent('statement.csv', bstCsv()),
    ])->assertSessionHasErrors('closing_balance');

    expect(BankStatement::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses an overlapping statement for the same account', function (): void {
    [$business, , $bank] = bstBusiness();

    bstImport($business, $bank, bstCsv());

    post("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements", [
        'period_from' => '2026-12-05',
        'period_to' => '2026-12-12',
        'opening_balance' => '50',
        'closing_balance' => '50',
        'file' => UploadedFile::fake()->createWithContent('statement.csv', "date,reference,description,amount\n2026-12-06,X,none,0.0000\n"),
    ])->assertSessionHasErrors('period_from');

    // A non-overlapping range passes (an earlier period — the
    // fixture pins "now" to Dec 9, so a later line would be a
    // future date and refused for that reason instead).
    $second = bstImport($business, $bank, "date,reference,description,amount\n2026-11-25,Y,none,0.0000\n", '0', '0', '2026-11-20', '2026-11-30');
    expect($second['statement']->period_from->toDateString())->toBe('2026-11-20');
});

it('refuses a bad header, a bad date and a non-numeric amount', function (): void {
    [$business, , $bank] = bstBusiness();

    $base = [
        'period_from' => '2026-12-01',
        'period_to' => '2026-12-09',
        'opening_balance' => '0',
        'closing_balance' => '50',
    ];

    post("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements", [
        ...$base,
        'file' => UploadedFile::fake()->createWithContent('statement.csv', "date,ref,description,amount\n2026-12-03,X,none,100\n"),
    ])->assertSessionHasErrors('file');

    post("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements", [
        ...$base,
        'file' => UploadedFile::fake()->createWithContent('statement.csv', "date,reference,description,amount\n03/12/2026,X,none,100\n"),
    ])->assertSessionHasErrors('file');

    post("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements", [
        ...$base,
        'file' => UploadedFile::fake()->createWithContent('statement.csv', "date,reference,description,amount\n2026-12-03,X,none,abc\n"),
    ])->assertSessionHasErrors('file');

    expect(BankStatement::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('adds a manual line to a draft statement and refuses new lines once completed', function (): void {
    [$business, $owner, $bank, , $in, $out] = bstBusiness();

    $imported = bstImport($business, $bank, bstCsv());
    $statement = $imported['statement'];

    // Match both lines first so the statement can complete.
    foreach ($imported['items'] as $index => $item) {
        postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/match", [
            'item_id' => (int) $item->getKey(),
            'movement_id' => (int) ($index === 0 ? $in->getKey() : $out->getKey()),
        ])->assertRedirect();
    }

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/complete")
        ->assertRedirect();
    expect($statement->refresh()->status)->toBe(BankStatement::STATUS_COMPLETED);

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/items", [
        'occurred_on' => '2026-12-04',
        'reference' => 'LATE',
        'description' => 'too late',
        'amount' => '1',
    ])->assertUnprocessable();
});

it('adds a manual line to a draft statement', function (): void {
    [$business, , $bank] = bstBusiness();

    $imported = bstImport($business, $bank, bstCsv());
    $statement = $imported['statement'];

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/items", [
        'occurred_on' => '2026-12-04',
        'reference' => 'MANUAL-1',
        'description' => 'يدوي',
        'amount' => '25',
    ])->assertRedirect();

    expect($statement->refresh()->items()->count())->toBe(3);
});

it('matches a line to its movement and drops it from the unmatched report', function (): void {
    [$business, $owner, $bank, , $in] = bstBusiness();

    $imported = bstImport($business, $bank, bstCsv());
    $statement = $imported['statement'];
    $item = $imported['items'][0];

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/match", [
        'item_id' => (int) $item->getKey(),
        'movement_id' => (int) $in->getKey(),
    ])->assertRedirect();

    expect($item->refresh()->match)->not->toBeNull()
        ->and((int) $item->match->cash_account_movement_id)->toBe((int) $in->getKey());

    $report = bstReport($business, $owner);
    /** @var list<array<string, mixed>> $rows */
    $rows = $report['rows'];
    $kinds = collect($rows)->pluck('kind')->all();

    // The matched line is gone; the −50 line and the −50 movement remain.
    expect($report['rows'])->toHaveCount(2)
        ->and($kinds)->toContain(trans('reports.unmatched_kind_statement_line'))
        ->and($kinds)->toContain(trans('reports.unmatched_kind_movement'));
});

it('refuses a match with a different amount (the bank-fee case)', function (): void {
    [$business, , $bank, , $in] = bstBusiness();

    $imported = bstImport($business, $bank, "date,reference,description,amount\n2026-12-03,FEE-1,رسوم بنكية,98.0000\n", '0', '98');
    $statement = $imported['statement'];
    $item = $imported['items'][0];

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/match", [
        'item_id' => (int) $item->getKey(),
        'movement_id' => (int) $in->getKey(),
    ])->assertUnprocessable();

    expect($item->refresh()->match)->toBeNull();
});

it('refuses matching the same movement twice and the same line twice', function (): void {
    [$business, , $bank, , $in, $out] = bstBusiness();

    // Two +100 lines, so the same-movement case hits the
    // double-match guard instead of the amount guard.
    $imported = bstImport($business, $bank, "date,reference,description,amount\n2026-12-03,DUP-1,first,100.0000\n2026-12-03,DUP-2,second,100.0000\n", '0', '200');
    $statement = $imported['statement'];

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/match", [
        'item_id' => (int) $imported['items'][0]->getKey(),
        'movement_id' => (int) $in->getKey(),
    ])->assertRedirect();

    // Same movement again, for the second line.
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/match", [
        'item_id' => (int) $imported['items'][1]->getKey(),
        'movement_id' => (int) $in->getKey(),
    ])->assertUnprocessable();

    // Same line again, with the other movement.
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/match", [
        'item_id' => (int) $imported['items'][0]->getKey(),
        'movement_id' => (int) $out->getKey(),
    ])->assertUnprocessable();
});

it('refuses matching a movement from another account and a reversed movement', function (): void {
    [$business, , $bank, $cashbox, , $out] = bstBusiness();

    $imported = bstImport($business, $bank, bstCsv());
    $statement = $imported['statement'];

    $cashboxMovement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('cash_account_id', $cashbox->getKey())
        ->firstOrFail();

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/match", [
        'item_id' => (int) $imported['items'][0]->getKey(),
        'movement_id' => (int) $cashboxMovement->getKey(),
    ])->assertUnprocessable();

    $reversed = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('cash_account_id', $bank->getKey())
        ->where('signed_amount', '100.0000')
        ->firstOrFail();
    $reversed->update(['posting_status' => CashAccountMovement::STATUS_REVERSED]);

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/match", [
        'item_id' => (int) $imported['items'][0]->getKey(),
        'movement_id' => (int) $reversed->getKey(),
    ])->assertUnprocessable();
});

it('unmatches a line and the report regains the row', function (): void {
    [$business, $owner, $bank, , $in] = bstBusiness();

    $imported = bstImport($business, $bank, bstCsv());
    $statement = $imported['statement'];
    $item = $imported['items'][0];

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/match", [
        'item_id' => (int) $item->getKey(),
        'movement_id' => (int) $in->getKey(),
    ])->assertRedirect();

    expect(bstReport($business, $owner)['rows'])->toHaveCount(2);

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/unmatch", [
        'item_id' => (int) $item->getKey(),
    ])->assertRedirect();

    expect($item->refresh()->match)->toBeNull()
        ->and(bstReport($business, $owner)['rows'])->toHaveCount(4);
});

it('refuses to complete with unmatched lines and completes when all are matched', function (): void {
    [$business, , $bank, , $in, $out] = bstBusiness();

    $imported = bstImport($business, $bank, bstCsv());
    $statement = $imported['statement'];

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/complete")
        ->assertUnprocessable();

    foreach ($imported['items'] as $index => $item) {
        postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/match", [
            'item_id' => (int) $item->getKey(),
            'movement_id' => (int) ($index === 0 ? $in->getKey() : $out->getKey()),
        ])->assertRedirect();
    }

    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/complete")
        ->assertRedirect();

    expect($statement->refresh()->status)->toBe(BankStatement::STATUS_COMPLETED);

    // Read-only after completion: matching is refused.
    postJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements/{$statement->getKey()}/unmatch", [
        'item_id' => (int) $imported['items'][0]->getKey(),
    ])->assertUnprocessable();
});

it('lists unmatched statement lines and unmatched movements, never cashbox movements', function (): void {
    [$business, $owner, $bank] = bstBusiness();

    bstImport($business, $bank, bstCsv());

    $report = bstReport($business, $owner);

    // 2 statement lines + 2 bank movements; the 500 cashbox
    // movement never appears.
    expect($report['rows'])->toHaveCount(4)
        ->and($report['totals']['statement_lines'])->toBe('50.0000')
        ->and($report['totals']['movements'])->toBe('50.0000');

    /** @var list<array<string, mixed>> $rows */
    $rows = $report['rows'];
    $references = collect($rows)->pluck('reference')->all();
    $amounts = collect($rows)->pluck('amount')->all();
    expect($references)->toContain('BST-IN-1')
        ->and($references)->toContain('BST-OUT-1')
        ->and($amounts)->not->toContain('500.0000');
});

it('refuses the bank statement page and mutations to a cashier scoped to the cashbox', function (): void {
    [$business, , $bank, $cashbox, , , $cashier] = bstBusiness();

    actingAs($cashier);

    get("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements")->assertForbidden();
    getJson("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements")->assertForbidden();

    post("/businesses/{$business->getKey()}/cash-accounts/{$bank->getKey()}/statements", [
        'period_from' => '2026-12-01',
        'period_to' => '2026-12-09',
        'opening_balance' => '0',
        'closing_balance' => '50',
        'file' => UploadedFile::fake()->createWithContent('statement.csv', bstCsv()),
    ])->assertForbidden();
});
