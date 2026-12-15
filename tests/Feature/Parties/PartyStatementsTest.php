<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Parties\Services\AgingService;
use App\Modules\Parties\Services\PartyStatementService;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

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
