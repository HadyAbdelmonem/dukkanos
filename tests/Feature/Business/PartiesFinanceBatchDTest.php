<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Models\DayClose;
use App\Modules\Business\Models\EmployeeCustody;
use App\Modules\Business\Models\Expense;
use App\Modules\Business\Models\RecurringExpense;
use App\Modules\Fx\Models\ExchangeRate;
use App\Modules\Fx\Models\FxRevaluation;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Projects\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-09 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User} */
function batchDFinanceBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    return [$business, $owner];
}

function batchDFinanceCategory(Business $business, string $code): ChartOfAccount
{
    return ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

it('dates a backdated payment journal and movement by payment_date and refuses a future date', function (): void {
    [$business, $owner] = batchDFinanceBusiness();
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
    ]);
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    $payload = [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'payment_date' => '2026-11-15',
        'total_amount' => '250.0000',
        'idempotency_key' => 'batch-d-date-1',
        'splits' => [[
            'payment_method_id' => $method->getKey(),
            'cash_account_id' => $account->getKey(),
            'amount' => '250.0000',
            'external_reference' => null,
        ]],
        'allocations' => [],
    ];

    post("/businesses/{$business->getKey()}/payments", $payload)->assertRedirect();

    $payment = Payment::query()->where('business_id', $business->getKey())->firstOrFail();
    expect($payment->payment_date?->format('Y-m-d'))->toBe('2026-11-15');

    $journal = JournalEntry::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', $payment->getKey())
        ->firstOrFail();
    // Journals carry no date column: the payment date lands
    // the journal in the November accounting period.
    expect($journal->period->period_start->format('Y-m-d'))->toBe('2026-11-01');

    $movement = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('source_type', 'payment')
        ->where('source_id', (string) $payment->getKey())
        ->firstOrFail();
    expect($movement->transaction_at->format('Y-m-d'))->toBe('2026-11-15');

    $payload['payment_date'] = '2026-12-10';
    $payload['idempotency_key'] = 'batch-d-date-2';
    postJson("/businesses/{$business->getKey()}/payments", $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('payment_date');
});

it('filters the payments index by search, type, status, party, account and period', function (): void {
    [$business] = batchDFinanceBusiness();
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $account = CashAccount::factory()->create(['business_id' => $business->getKey()]);
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->firstOrFail();

    $wanted = Payment::factory()->create([
        'business_id' => $business->getKey(),
        'document_number' => 'PAY-WANTED',
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'payment_date' => '2026-12-02',
        'status' => 'posted',
    ]);
    $wanted->splits()->create([
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => $wanted->total_amount,
        'external_reference' => 'REF-WANTED',
        'verification_status' => 'staff_recorded',
    ]);
    Payment::factory()->create([
        'business_id' => $business->getKey(),
        'document_number' => 'PAY-OTHER',
        'payment_type' => 'payment',
        'payment_date' => '2026-11-02',
        'status' => 'reversed',
    ]);

    $query = http_build_query([
        'search' => 'REF-WANTED',
        'payment_type' => 'receipt',
        'status' => 'posted',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'cash_account_id' => $account->getKey(),
        'date_from' => '2026-12-01',
        'date_to' => '2026-12-09',
    ]);

    get("/businesses/{$business->getKey()}/payments?{$query}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Payments/Index')
            ->has('payments.data', 1)
            ->where('payments.data.0.document_number', 'PAY-WANTED')
            ->where('canCreate', true));
});

it('creates an expense with a project and an attachment, and searches expenses by text', function (): void {
    Storage::fake('local');
    [$business, $owner] = batchDFinanceBusiness();
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $project = Project::query()->create([
        'business_id' => $business->getKey(),
        'customer_id' => $customer->getKey(),
        'code' => 'PRJ-D1',
        'name' => 'مشروع الدفعة د',
        'status' => Project::STATUS_ACTIVE,
        'created_by' => $owner->getKey(),
    ]);

    post("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => batchDFinanceCategory($business, '5210')->getKey(),
        'project_id' => $project->getKey(),
        'total_amount' => '100.0000',
        'tax_amount' => '14.0000',
        'incurred_at' => '2026-12-05',
        'notes' => 'إيصال قابل للبحث',
        'attachment' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertRedirect();

    $expense = Expense::query()->where('business_id', $business->getKey())->firstOrFail();
    expect((int) $expense->project_id)->toBe((int) $project->getKey())
        ->and($expense->attachments()->count())->toBe(1);

    get("/businesses/{$business->getKey()}/expenses?search=".urlencode('قابل للبحث'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('expenses.data', 1));
});

it('stores a recurring default account, filters templates, previews dates and generates now', function (): void {
    [$business] = batchDFinanceBusiness();
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_BANK,
    ]);

    post("/businesses/{$business->getKey()}/recurring-expenses", [
        'gl_account_id' => batchDFinanceCategory($business, '5210')->getKey(),
        'default_cash_account_id' => $account->getKey(),
        'amount' => '300.0000',
        'tax_amount' => '0.0000',
        'frequency' => 'monthly',
        'interval' => 1,
        'next_due_at' => '2026-12-01',
    ])->assertRedirect();

    $template = RecurringExpense::query()->where('business_id', $business->getKey())->firstOrFail();
    expect((int) $template->default_cash_account_id)->toBe((int) $account->getKey())
        ->and($template->upcomingDates(3))->toBe(['2026-12-01', '2027-01-01', '2027-02-01']);

    get("/businesses/{$business->getKey()}/recurring-expenses?status=active&gl_account_id={$template->gl_account_id}&due_from=2026-11-01&due_to=2026-12-31")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('templates.data', 1));

    get("/businesses/{$business->getKey()}/recurring-expenses/{$template->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('upcomingDates.0', '2026-12-01')
            ->where('template.default_cash_account.id', $account->getKey()));

    post("/businesses/{$business->getKey()}/recurring-expenses/{$template->getKey()}/generate")
        ->assertRedirect();

    expect(Expense::query()->where('recurring_expense_id', $template->getKey())->count())->toBe(1)
        ->and($template->fresh()->next_due_at->format('Y-m-d'))->toBe('2027-01-01');
});

it('searches cheques by number and filters by party', function (): void {
    [$business, $owner] = batchDFinanceBusiness();
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    Cheque::query()->create([
        'business_id' => $business->getKey(),
        'direction' => Cheque::DIRECTION_RECEIVED,
        'document_number' => 'CHQ-D1',
        'customer_id' => $customer->getKey(),
        'bank_name' => 'بنك الاختبار',
        'cheque_number' => '998877',
        'amount' => '500.0000',
        'currency' => $business->base_currency,
        'received_at' => '2026-12-01',
        'due_date' => '2026-12-20',
        'status' => Cheque::STATUS_IN_HAND,
        'created_by' => $owner->getKey(),
    ]);

    get("/businesses/{$business->getKey()}/cheques?search=998877&party_id={$customer->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('cheques.data', 1)
            ->where('cheques.data.0.cheque_number', '998877')
            ->has('customers', 1));
});

it('searches and paginates payment methods and honours is_active on create', function (): void {
    [$business] = batchDFinanceBusiness();

    post("/businesses/{$business->getKey()}/payment-methods", [
        'code' => 'batch_d_method',
        'name_ar' => 'طريقة الدفعة د',
        'name_en' => 'Batch D Method',
        'is_active' => false,
    ])->assertRedirect();

    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'batch_d_method')
        ->firstOrFail();
    expect($method->is_active)->toBeFalse();

    get("/businesses/{$business->getKey()}/payment-methods?search=batch_d")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('methods.data', 1)
            ->where('methods.data.0.code', 'batch_d_method')
            ->where('canManage', true));
});

it('searches custody employees with server totals and filters the employee statement by period', function (): void {
    [$business, $owner] = batchDFinanceBusiness();
    $account = CashAccount::factory()->create(['business_id' => $business->getKey()]);

    EmployeeCustody::query()->create([
        'business_id' => $business->getKey(),
        'employee_id' => $owner->getKey(),
        'cash_account_id' => $account->getKey(),
        'document_number' => 'CUS-D1',
        'amount' => '400.0000',
        'settled_amount' => '100.0000',
        'returned_amount' => '0.0000',
        'currency' => $business->base_currency,
        'issued_date' => '2026-12-02',
        'status' => EmployeeCustody::STATUS_OPEN,
        'created_by' => $owner->getKey(),
    ]);

    get("/businesses/{$business->getKey()}/custody?search=".urlencode($owner->name))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('rows.data', 1)
            ->where('rows.data.0.total_balance', '300.0000'));

    get("/businesses/{$business->getKey()}/custody/employees/{$owner->getKey()}?date_from=2026-12-01&date_to=2026-12-09")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('statement.data', 1)
            ->has('custodies.data', 1));

    get("/businesses/{$business->getKey()}/custody/employees/{$owner->getKey()}?date_from=2026-11-01&date_to=2026-11-30")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('statement.data', 0)
            ->has('custodies.data', 0));
});

it('filters and paginates day closes by status and period', function (): void {
    [$business] = batchDFinanceBusiness();

    DayClose::query()->create([
        'business_id' => $business->getKey(),
        'date' => '2026-12-02',
        'status' => DayClose::STATUS_LOCKED,
    ]);
    DayClose::query()->create([
        'business_id' => $business->getKey(),
        'date' => '2026-11-02',
        'status' => DayClose::STATUS_OPEN,
    ]);

    get("/businesses/{$business->getKey()}/day-closes?status=locked&date_from=2026-12-01&date_to=2026-12-09")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('closes.data', 1)
            ->where('closes.data.0.status', 'locked'));
});

it('filters exchange rates and revaluations, and previews a revaluation without posting', function (): void {
    [$business, $owner] = batchDFinanceBusiness();

    ExchangeRate::query()->create([
        'business_id' => $business->getKey(),
        'currency' => 'USD',
        'rate' => '48.50000000',
        'effective_from' => '2026-12-01',
        'is_active' => true,
        'created_by' => $owner->getKey(),
    ]);
    ExchangeRate::query()->create([
        'business_id' => $business->getKey(),
        'currency' => 'EUR',
        'rate' => '52.00000000',
        'effective_from' => '2026-12-01',
        'is_active' => true,
        'created_by' => $owner->getKey(),
    ]);

    get("/businesses/{$business->getKey()}/exchange-rates?currency=USD")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('rates.data', 1)
            ->where('rates.data.0.currency', 'USD')
            ->where('canManage', true));

    FxRevaluation::query()->create([
        'business_id' => $business->getKey(),
        'revalued_at' => '2026-12-05',
        'currency' => 'USD',
        'rate' => '48.50000000',
        'status' => FxRevaluation::STATUS_POSTED,
        'created_by' => $owner->getKey(),
    ]);

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    unset($supplier);

    get("/businesses/{$business->getKey()}/fx-revaluations?currency=USD&status=posted&preview_date=2026-12-09")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('revaluations.data', 1)
            ->where('preview.date', '2026-12-09')
            ->where('canManage', true));

    // The preview is read-only: no new revaluation or journal.
    expect(FxRevaluation::query()->where('business_id', $business->getKey())->count())->toBe(1);
});
