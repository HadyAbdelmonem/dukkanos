<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\AgingService;
use App\Modules\Parties\Services\PartyBalanceService;
use App\Modules\Parties\Services\PartyStatementService;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\ReversePaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    AllocatableDocumentRegistry::forgetAll();
});

/** @return array{0: Business, 1: User} */
function statementsBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    return [$business, $owner];
}

function statementsCustomer(Business $business, User $owner, string $opening = '0.0000'): int
{
    return (int) app(CreateCustomerAction::class)($business, [
        'name' => 'عميل اختبار',
        'phone' => '+201000000001',
        'opening_balance' => $opening,
    ], [], [], $owner)->getKey();
}

function statementsReceipt(Business $business, User $owner, int $customerId, string $total): void
{
    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customerId,
        'total_amount' => $total,
    ], [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => $total,
    ]], [], 'key-'.fake()->uuid(), $owner);
}

/** Registers one fake invoice document (with a lister) for the party. */
function registerInvoice(int $customerId, string $total, string $issuedAt, ?string $dueAt): void
{
    $document = [
        'total' => $total,
        'currency' => 'EGP',
        'party_id' => $customerId,
        'party_type' => 'customer',
        'document_number' => 'INV-0001',
        'issued_at' => $issuedAt,
        'due_at' => $dueAt,
    ];

    AllocatableDocumentRegistry::register('sales_invoice', fn () => $document);
    AllocatableDocumentRegistry::registerLister('sales_invoice', fn () => [[
        'type' => 'sales_invoice',
        'id' => 1,
        'document_number' => 'INV-0001',
        'total' => $total,
        'currency' => 'EGP',
        'issued_at' => $issuedAt,
        'due_at' => $dueAt,
    ]]);
}

it('builds a statement whose running balance equals opening plus charges minus receipts', function (): void {
    [$business, $owner] = statementsBusiness();
    $customerId = statementsCustomer($business, $owner, '1000.0000');

    statementsReceipt($business, $owner, $customerId, '300.0000');

    $statement = app(PartyStatementService::class)->forParty(
        $business, 'customer', $customerId,
        CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'),
    );

    expect($statement['closing_balance'])->toBe('700.0000')
        ->and($statement['lines'])->toHaveCount(2)
        ->and($statement['lines'][0]['running_balance'])->toBe('1000.0000')
        ->and($statement['lines'][1]['running_balance'])->toBe('700.0000')
        ->and($statement['lines'][1]['type'])->toBe('payment');
});

it('includes registry documents as charges in the statement', function (): void {
    [$business, $owner] = statementsBusiness();
    $customerId = statementsCustomer($business, $owner, '0.0000');

    registerInvoice($customerId, '500.0000', '2026-06-10', '2026-07-10');

    $statement = app(PartyStatementService::class)->forParty(
        $business, 'customer', $customerId,
        CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'),
    );

    expect($statement['closing_balance'])->toBe('500.0000')
        ->and($statement['lines'])->toHaveCount(2)
        ->and($statement['lines'][1]['number'])->toBe('INV-0001')
        ->and($statement['lines'][1]['debit'])->toBe('500.0000');
});

it('excludes payments outside the date range', function (): void {
    [$business, $owner] = statementsBusiness();
    $customerId = statementsCustomer($business, $owner, '1000.0000');

    statementsReceipt($business, $owner, $customerId, '300.0000');

    // The range is 2020: the receipt, created "now", is always
    // outside it — the statement closes at the opening balance.
    $statement = app(PartyStatementService::class)->forParty(
        $business, 'customer', $customerId,
        CarbonImmutable::parse('2020-01-01'), CarbonImmutable::parse('2020-01-31'),
    );

    expect($statement['closing_balance'])->toBe('1000.0000')
        ->and($statement['lines'])->toHaveCount(1);
});

it('ages the opening balance from its creation date and the buckets sum to the outstanding', function (): void {
    [$business, $owner] = statementsBusiness();
    $customerId = statementsCustomer($business, $owner, '1000.0000');

    $aging = app(AgingService::class)->forParty(
        $business, 'customer', $customerId, CarbonImmutable::parse('2026-12-02'),
    );

    $buckets = $aging['buckets'];

    // The buckets sum to the outstanding (summed with BigDecimal,
    // never a float).
    $sum = BigDecimal::zero();

    foreach ($buckets as $amount) {
        $sum = $sum->plus(BigDecimal::of($amount));
    }

    expect($aging['total_outstanding'])->toBe('1000.0000')
        ->and((string) $sum->toScale(4))->toBe('1000.0000')
        ->and($aging['rows'])->toHaveCount(1)
        ->and($aging['rows'][0]['type'])->toBe('opening_balance');
});

it('puts a document due 31 days ago in the 31-60 bucket', function (): void {
    [$business, $owner] = statementsBusiness();
    $customerId = statementsCustomer($business, $owner, '0.0000');

    registerInvoice($customerId, '500.0000', '2026-10-01', '2026-11-01');

    $aging = app(AgingService::class)->forParty(
        $business, 'customer', $customerId, CarbonImmutable::parse('2026-12-02'),
    );

    expect($aging['buckets']['days_31_60'])->toBe('500.0000')
        ->and($aging['total_outstanding'])->toBe('500.0000')
        ->and($aging['rows'][0]['bucket'])->toBe('days_31_60');
});

it('keeps a document due today in the current bucket', function (): void {
    [$business, $owner] = statementsBusiness();
    $customerId = statementsCustomer($business, $owner, '0.0000');

    registerInvoice($customerId, '200.0000', '2026-12-02', '2026-12-02');

    $aging = app(AgingService::class)->forParty(
        $business, 'customer', $customerId, CarbonImmutable::parse('2026-12-02'),
    );

    expect($aging['buckets']['current'])->toBe('200.0000')
        ->and($aging['rows'][0]['bucket'])->toBe('current');
});

it('reduces the opening balance by the unapplied credit for aging', function (): void {
    [$business, $owner] = statementsBusiness();
    $customerId = statementsCustomer($business, $owner, '1000.0000');

    statementsReceipt($business, $owner, $customerId, '300.0000');

    $aging = app(AgingService::class)->forParty(
        $business, 'customer', $customerId, CarbonImmutable::parse('2026-12-02'),
    );

    expect($aging['total_outstanding'])->toBe('700.0000');
});

it('refuses a statement for a foreign party', function (): void {
    [$business] = statementsBusiness();
    [$otherBusiness] = statementsBusiness();

    $customerId = statementsCustomer($otherBusiness, actingAsOwner(), '100.0000');

    app(PartyStatementService::class)->forParty(
        $business, 'customer', $customerId,
        CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'),
    );
})->throws(ValidationException::class);

it('renders the statement and aging pages', function (): void {
    [$business, $owner] = statementsBusiness();
    $customerId = statementsCustomer($business, $owner, '100.0000');

    get("/businesses/{$business->getKey()}/parties/customer/{$customerId}/statement")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Statements/PartyShow'));

    get("/businesses/{$business->getKey()}/parties/customer/aging")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Statements/Aging'));
});

it('itemizes customer sales returns and cancellation at actual dates without changing the owed balance', function (int $attempt, string $scenario) {
    [$business, $owner] = statementsBusiness();
    $customer = statementsCustomer($business, $owner, '0');
    $invoice = SalesInvoice::factory()->create([
        'business_id' => $business->id, 'customer_id' => $customer,
        'document_number' => 'INV-QA', 'total_amount' => '34.2000', 'currency' => 'EGP',
        'status' => $scenario === 'returned' || $scenario === 'refunded' ? 'posted' : 'cancelled',
        'posted_at' => '2026-10-04 16:00:00',
        'cancelled_at' => $scenario === 'returned' || $scenario === 'refunded' ? null : '2026-11-11 09:00:00',
    ]);
    $entry = static fn (string $type, int $id, string $at) => JournalEntry::query()->forceCreate([
        'business_id' => $business->id,
        'source_type' => $type, 'source_id' => $id, 'document_number' => 'GL-QA',
        'currency' => 'EGP', 'exchange_rate' => '1', 'status' => 'posted', 'created_by' => $owner->id,
        'period_id' => AccountingPeriod::query()->where('business_id', $business->id)->firstOrFail()->id,
        'payload_hash' => str_repeat('a', 64), 'created_at' => $at, 'updated_at' => $at,
    ]);
    if (in_array($scenario, ['returned', 'refunded', 'partial-then-cancelled'], true)) {
        $warehouse = Warehouse::factory()->create(['business_id' => $business->id]);
        $return = SalesReturn::factory()->create([
            'business_id' => $business->id, 'customer_id' => $customer, 'sales_invoice_id' => $invoice->id,
            'warehouse_id' => $warehouse->id, 'total_amount' => '17.1000', 'status' => 'posted',
            'document_number' => 'SRT-QA', 'created_at' => '2026-10-30 08:00:00',
        ]);
        $entry('sales_return', $return->id, '2026-11-10 12:00:00');
    }
    if (in_array($scenario, ['paid-cancelled', 'refunded'], true)) {
        CarbonImmutable::setTestNow('2026-10-05 13:00:00');
        try {
            statementsReceipt($business, $owner, $customer, '34.2000');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
    if ($scenario === 'refunded') {
        Payment::query()->forceCreate([
            'business_id' => $business->id, 'party_type' => 'customer', 'party_id' => $customer,
            'payment_type' => 'payment', 'status' => 'posted', 'document_number' => 'REF-QA',
            'idempotency_key' => 'statement-refund-fixture', 'request_hash' => str_repeat('b', 64),
            'currency' => 'EGP', 'total_amount' => '17.1000', 'created_by' => $owner->id,
            'created_at' => '2026-11-10 14:00:00', 'updated_at' => '2026-11-10 14:00:00',
        ]);
    }
    $service = app(PartyStatementService::class);
    $build = static fn (string $from, string $to) => $service->forParty($business, 'customer', $customer, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
    $whole = $build('2026-10-01', '2026-11-30');
    $nov = $build('2026-11-01', '2026-11-30');
    [$expectedOpening, $expectedClosing, $types] = match ($scenario) {
        'returned' => ['34.2000', '17.1000', ['sales_return']],
        'refunded' => ['0.0000', '0.0000', ['sales_return', 'refund']],
        'paid-cancelled' => ['0.0000', '-34.2000', ['document_cancelled']],
        'unpaid-cancelled' => ['34.2000', '0.0000', ['document_cancelled']],
        'partial-then-cancelled' => ['34.2000', '0.0000', ['sales_return', 'document_cancelled']],
        default => throw new InvalidArgumentException("Unknown scenario: {$scenario}"),
    };
    expect($whole['lines'][1]['date'])->toBe('2026-10-04')
        ->and($whole['lines'][1]['debit'])->toBe('34.2000')
        ->and($whole['closing_balance'])->toBe($expectedClosing)
        ->and($nov['opening_balance'])->toBe($expectedOpening)
        ->and($nov['closing_balance'])->toBe($expectedClosing)
        ->and($nov['currency_balances'][0]['closing'])->toBe($expectedClosing)
        ->and(array_slice(array_column($nov['lines'], 'type'), 1))->toBe($types);
    if ($types[0] === 'sales_return') {
        expect($nov['lines'][1]['number'])->toBe('SRT-QA')
            ->and($nov['lines'][1]['date'])->toBe('2026-11-10')
            ->and($nov['lines'][1]['credit'])->toBe('17.1000');
    }
})->with(function () {
    foreach (['returned', 'refunded', 'unpaid-cancelled', 'paid-cancelled', 'partial-then-cancelled'] as $scenario) {
        foreach (range(1, 5) as $attempt) {
            yield [$attempt, $scenario];
        }
    }
});

it('returns a valid PDF through the statement download endpoint', function () {
    app()->setLocale('ar');
    [$business, $owner] = statementsBusiness();
    $customer = statementsCustomer($business, $owner);
    registerInvoice($customer, '34.2000', '2026-10-04', '2026-10-20');
    /** @var TestResponse<BinaryFileResponse> $redirect */
    $redirect = get("/businesses/{$business->id}/parties/customer/{$customer}/statement/pdf?from=2026-10-01&to=2026-11-30");
    $redirect->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($redirect->baseResponse->getFile()->getSize())->toBeGreaterThan(1024);
});

it('shows a payment and its reversal on their actual periods without shifting the party or cash balance', function (int $attempt, string $partyType, string $paymentType) {
    [$business, $owner] = statementsBusiness();
    $id = $partyType === 'customer'
        ? statementsCustomer($business, $owner, '500.0000')
        : Supplier::factory()->create(['business_id' => $business->id, 'opening_balance' => '500'])->id;
    $account = CashAccount::factory()->create(['business_id' => $business->id, 'type' => CashAccount::TYPE_CASHBOX, 'opening_balance' => '1000']);
    $method = PaymentMethod::query()->where('business_id', $business->id)->where('code', 'cash')->firstOrFail();
    CarbonImmutable::setTestNow('2026-10-15 12:00:00');
    try {
        $payment = app(RecordPaymentAction::class)($business, [
            'payment_type' => $paymentType, 'party_type' => $partyType, 'party_id' => $id, 'total_amount' => '100.0000',
        ], [['payment_method_id' => $method->id, 'cash_account_id' => $account->id, 'amount' => '100.0000']], [], 'statement-reversal-'.$attempt, $owner);
        CarbonImmutable::setTestNow('2026-11-10 14:00:00');
        $reverse = app(ReversePaymentAction::class);
        $reversal = $reverse($business, $payment->fresh(), $owner);
        expect(fn () => $reverse($business, $payment->fresh(), $owner))->toThrow(ValidationException::class)
            ->and(fn () => $reverse($business, $reversal->fresh(), $owner))->toThrow(ValidationException::class);
        $statements = app(PartyStatementService::class);
        $build = fn (string $from, string $to) => $statements->forParty($business, $partyType, $id, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
        $october = $build('2026-10-01', '2026-10-31');
        $november = $build('2026-11-01', '2026-11-30');
        $whole = $build('2026-10-01', '2026-11-30');
        $priorBalance = $partyType === 'customer' && $paymentType === 'payment' ? '600.0000' : '400.0000';
        expect($october['lines'][1]['number'] ?? null)->toBe($payment->document_number)
            ->and($october['closing_balance'])->toBe($priorBalance)
            ->and($november['opening_balance'])->toBe($priorBalance)
            ->and($november['lines'][1]['number'])->toBe($reversal->document_number)
            ->and($november['lines'][1]['type'])->toBe('payment_reversal')
            ->and($november['closing_balance'])->toBe('500.0000')
            ->and($whole['closing_balance'])->toBe('500.0000')
            ->and(app(PartyBalanceService::class)->forParty($business, $partyType, $id)['balance'])->toBe('500.0000')
            ->and(CashAccountMovement::balanceFor($account))->toBe('1000.0000')
            ->and(Payment::query()->where('business_id', $business->id)->count())->toBe(2);
    } finally {
        CarbonImmutable::setTestNow();
    }
})->with(function () {
    foreach ([['customer', 'receipt'], ['customer', 'payment'], ['supplier', 'payment']] as [$party, $type]) {
        foreach (range(1, 5) as $attempt) {
            yield [$attempt, $party, $type];
        }
    }
});
