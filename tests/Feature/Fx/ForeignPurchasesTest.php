<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Fx\Actions\RecordExchangeRateAction;
use App\Modules\Fx\Services\SupplierBalanceService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\PartyStatementService;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Tax\Models\WithholdingRule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\put;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-05 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User, 2: Warehouse} */
function fxpBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    return [$business, $owner, $warehouse];
}

function fxpRate(Business $business, User $actor, string $currency, string $rate, string $from): void
{
    app(RecordExchangeRateAction::class)(
        $business,
        $currency,
        $rate,
        CarbonImmutable::parse($from),
        $actor,
    );
}

function fxpCashAccount(Business $business, string $currency, string $opening = '100000.0000'): CashAccount
{
    return CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'currency' => $currency,
        'opening_balance' => $opening,
    ]);
}

/** @return array<int, array<string, mixed>> */
function fxpSplits(Business $business, CashAccount $account, string $amount): array
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    return [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => $amount,
    ]];
}

/** @param list<array<string, mixed>> $lines
 * @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function fxpInvoicePayload(int $supplierId, ?int $warehouseId, array $lines, array $overrides = []): array
{
    return array_merge([
        'supplier_id' => $supplierId,
        'warehouse_id' => $warehouseId,
        'branch_id' => null,
        'freight_amount' => '0',
        'freight_allocation' => 'by_value',
        'discount_amount' => '0',
        'is_tax_inclusive' => false,
        'notes' => null,
        'lines' => $lines,
    ], $overrides);
}

/** @param array<string, mixed> $overrides
 * @return array<string, mixed> */
function fxpInvoiceLine(int $productId, array $overrides = []): array
{
    return array_merge([
        'product_id' => $productId,
        'variant_id' => null,
        'unit_id' => null,
        'unit_quantity' => '10',
        'unit_cost' => '25',
        'discount_amount' => '0',
    ], $overrides);
}

/** @param array<string, mixed> $payload */
function fxpCreateDraft(Business $business, array $payload): PurchaseInvoice
{
    post("/businesses/{$business->getKey()}/purchasing/invoices", $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    return PurchaseInvoice::query()->latest('id')->firstOrFail();
}

function fxpPostInvoice(Business $business, PurchaseInvoice $invoice): PurchaseInvoice
{
    post("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}/post", [
        'idempotency_key' => 'fxp-post-'.$invoice->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    return $invoice->refresh();
}

/** Creates + posts a USD 250.00 invoice (10 x 25) and returns it. */
function fxpUsdInvoice(Business $business, Supplier $supplier, Warehouse $warehouse, int $productId): PurchaseInvoice
{
    $invoice = fxpCreateDraft($business, fxpInvoicePayload($supplier->getKey(), $warehouse->getKey(), [
        fxpInvoiceLine($productId),
    ], ['currency' => 'USD']));

    return fxpPostInvoice($business, $invoice);
}

/** @param array<string, mixed> $data
 * @param array<int, array<string, mixed>> $splits
 * @param array<int, array<string, mixed>> $allocations
 * @param array{rule_id?: int, base_amount?: string|null}|null $withholding */
function fxpPay(Business $business, User $owner, array $data, array $splits, array $allocations, string $key, ?array $withholding = null): Payment
{
    return app(RecordPaymentAction::class)(
        $business,
        $data,
        $splits,
        $allocations,
        $key,
        $owner,
        $withholding,
    );
}

function fxpJournal(string $sourceType, int $sourceId): JournalEntry
{
    return JournalEntry::query()
        ->where('source_type', $sourceType)
        ->where('source_id', $sourceId)
        ->firstOrFail();
}

it('creates a foreign invoice with the rate in force and posts its journal in base', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $invoice = fxpUsdInvoice($business, $supplier, $warehouse, (int) $product->getKey());

    expect($invoice->currency)->toBe('USD')
        ->and((string) $invoice->exchange_rate)->toBe('48.50000000')
        ->and((string) $invoice->total_amount)->toBe('250.0000')
        ->and($invoice->status)->toBe('posted');

    $journal = fxpJournal('purchase_invoice', (int) $invoice->getKey());

    expect($journal->currency)->toBe('USD')
        ->and((string) $journal->exchange_rate)->toBe('48.50000000');

    $payables = $journal->lines()->where('credit', '>', 0)->firstOrFail();
    expect((string) $payables->credit)->toBe('250.0000')
        ->and((string) $payables->base_credit)->toBe('12125.0000');
});

it('refuses a foreign invoice when no rate is in force', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    postJson("/businesses/{$business->getKey()}/purchasing/invoices", fxpInvoicePayload(
        $supplier->getKey(),
        $warehouse->getKey(),
        [fxpInvoiceLine((int) $product->getKey())],
        ['currency' => 'USD'],
    ))->assertStatus(422);

    expect(PurchaseInvoice::query()->count())->toBe(0);
});

it('uses an explicit exchange rate instead of the rate in force', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $invoice = fxpCreateDraft($business, fxpInvoicePayload($supplier->getKey(), $warehouse->getKey(), [
        fxpInvoiceLine((int) $product->getKey()),
    ], ['currency' => 'USD', 'exchange_rate' => '49.00000000']));

    expect((string) $invoice->exchange_rate)->toBe('49.00000000');
});

it('changing a draft currency re-resolves the rate; a header-only edit keeps it', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');
    fxpRate($business, $owner, 'EUR', '52.00000000', '2026-11-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $invoice = fxpCreateDraft($business, fxpInvoicePayload($supplier->getKey(), $warehouse->getKey(), [
        fxpInvoiceLine((int) $product->getKey()),
    ], ['currency' => 'USD']));

    // Header-only edit: the rate must NOT move.
    fxpRate($business, $owner, 'USD', '50.25000000', '2026-12-01');
    put("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}", fxpInvoicePayload(
        $supplier->getKey(),
        $warehouse->getKey(),
        [fxpInvoiceLine((int) $product->getKey())],
        ['currency' => 'USD', 'notes' => 'changed'],
    ))->assertRedirect();

    expect((string) $invoice->refresh()->exchange_rate)->toBe('48.50000000');

    // Currency change: the rate follows the new currency.
    put("/businesses/{$business->getKey()}/purchasing/invoices/{$invoice->getKey()}", fxpInvoicePayload(
        $supplier->getKey(),
        $warehouse->getKey(),
        [fxpInvoiceLine((int) $product->getKey())],
        ['currency' => 'EUR'],
    ))->assertRedirect();

    $invoice->refresh();
    expect($invoice->currency)->toBe('EUR')
        ->and((string) $invoice->exchange_rate)->toBe('52.00000000');
});

it('settles a foreign invoice with a same-currency payment at the payment-date rate', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');
    fxpRate($business, $owner, 'USD', '50.25000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxpUsdInvoice($business, $supplier, $warehouse, (int) $product->getKey());

    $account = fxpCashAccount($business, 'USD');

    $payment = fxpPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '100.0000',
        'currency' => 'USD',
    ], fxpSplits($business, $account, '100.0000'), [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], 'fxp-usd-pay-1');

    expect($payment->currency)->toBe('USD')
        ->and((string) $payment->exchange_rate)->toBe('50.25000000');

    $journal = fxpJournal('payment', (int) $payment->getKey());
    $cash = $journal->lines()->where('credit', '>', 0)->firstOrFail();
    expect((string) $cash->credit)->toBe('100.0000')
        ->and((string) $cash->base_credit)->toBe('5025.0000');

    $resolved = AllocatableDocumentRegistry::resolve(
        $business, 'purchase_invoice', $invoice->getKey()
    );
    expect($resolved['outstanding'])->toBe('150.0000');
});

it('refuses a foreign payment when no rate is in force', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxpUsdInvoice($business, $supplier, $warehouse, (int) $product->getKey());

    $account = fxpCashAccount($business, 'USD');

    expect(fn () => fxpPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '100.0000',
        'currency' => 'EUR',
    ], fxpSplits($business, $account, '100.0000'), [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], 'fxp-eur-norate'))
        ->toThrow(ValidationException::class);
});

it('settles a foreign invoice with a base-currency payment at the payment-date rate', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');
    fxpRate($business, $owner, 'USD', '50.25000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxpUsdInvoice($business, $supplier, $warehouse, (int) $product->getKey());

    $account = fxpCashAccount($business, 'EGP');

    // Allocate USD 100, pay EGP 5025 at the payment-date rate (50.25).
    $payment = fxpPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '5025.0000',
        'currency' => 'EGP',
    ], fxpSplits($business, $account, '5025.0000'), [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], 'fxp-egp-pay-1');

    expect($payment->currency)->toBe('EGP')
        ->and((string) $payment->exchange_rate)->toBe('1.00000000');

    $journal = fxpJournal('payment', (int) $payment->getKey());
    $payables = $journal->lines()->where('debit', '>', 0)->where('base_debit', '5025.0000')->first();
    expect($payables)->not->toBeNull();

    $resolved = AllocatableDocumentRegistry::resolve(
        $business, 'purchase_invoice', $invoice->getKey()
    );
    expect($resolved['outstanding'])->toBe('150.0000');
});

it('refuses a base settlement that does not cover the allocation at today’s rate', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');
    fxpRate($business, $owner, 'USD', '50.25000000', '2026-12-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxpUsdInvoice($business, $supplier, $warehouse, (int) $product->getKey());

    $account = fxpCashAccount($business, 'EGP');

    // USD 100 needs EGP 5025 at today's rate; EGP 4000 does not cover it.
    expect(fn () => fxpPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '4000.0000',
        'currency' => 'EGP',
    ], fxpSplits($business, $account, '4000.0000'), [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], 'fxp-egp-short'))
        ->toThrow(ValidationException::class);
});

it('refuses a foreign-to-foreign settlement', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');
    fxpRate($business, $owner, 'EUR', '52.00000000', '2026-11-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxpUsdInvoice($business, $supplier, $warehouse, (int) $product->getKey());

    $account = fxpCashAccount($business, 'EUR');

    expect(fn () => fxpPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '100.0000',
        'currency' => 'EUR',
    ], fxpSplits($business, $account, '100.0000'), [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], 'fxp-eur-vs-usd'))
        ->toThrow(ValidationException::class);
});

it('refuses a foreign payment from a base-currency cash account', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxpUsdInvoice($business, $supplier, $warehouse, (int) $product->getKey());

    $account = fxpCashAccount($business, 'EGP');

    expect(fn () => fxpPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '100.0000',
        'currency' => 'USD',
    ], fxpSplits($business, $account, '100.0000'), [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], 'fxp-wrong-account'))
        ->toThrow(ValidationException::class);
});

it('reports supplier balances per currency at each document’s stored rate', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $usd = fxpUsdInvoice($business, $supplier, $warehouse, (int) $product->getKey());

    // An EGP invoice for the same supplier (10 x 100).
    $egp = fxpCreateDraft($business, fxpInvoicePayload($supplier->getKey(), $warehouse->getKey(), [
        fxpInvoiceLine((int) $product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '100']),
    ]));
    fxpPostInvoice($business, $egp);

    // Pay USD 100 of the USD invoice (same currency).
    $usdAccount = fxpCashAccount($business, 'USD');
    fxpPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '100.0000',
        'currency' => 'USD',
    ], fxpSplits($business, $usdAccount, '100.0000'), [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $usd->getKey(), 'allocated_amount' => '100.0000'],
    ], 'fxp-bal-pay-1');

    $balances = app(SupplierBalanceService::class)->balancesFor($business, $supplier);

    expect($balances)->toHaveCount(2)
        ->and($balances[0]['currency'])->toBe('EGP')
        ->and($balances[0]['outstanding'])->toBe('1000.0000')
        ->and($balances[0]['base_outstanding'])->toBe('1000.0000')
        ->and($balances[1]['currency'])->toBe('USD')
        ->and($balances[1]['outstanding'])->toBe('150.0000')
        ->and($balances[1]['base_outstanding'])->toBe('7275.0000');
});

it('shows currency on statement lines and per-currency closings', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    fxpUsdInvoice($business, $supplier, $warehouse, (int) $product->getKey());

    $statement = app(PartyStatementService::class)->forParty(
        $business,
        'supplier',
        (int) $supplier->getKey(),
        CarbonImmutable::parse('2026-12-01'),
        CarbonImmutable::parse('2026-12-31'),
    );

    $documentLine = collect($statement['lines'])->firstWhere('type', 'document');
    expect($documentLine['currency'])->toBe('USD')
        ->and($statement['currency_balances'])->toHaveCount(2);

    $usdRow = collect($statement['currency_balances'])->firstWhere('currency', 'USD');
    expect($usdRow['charges'])->toBe('250.0000')
        ->and($usdRow['closing'])->toBe('250.0000');
});

it('keeps the legacy closing for a single-currency party', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $invoice = fxpCreateDraft($business, fxpInvoicePayload($supplier->getKey(), $warehouse->getKey(), [
        fxpInvoiceLine((int) $product->getKey(), ['unit_quantity' => '10', 'unit_cost' => '100']),
    ]));
    fxpPostInvoice($business, $invoice);

    $statement = app(PartyStatementService::class)->forParty(
        $business,
        'supplier',
        (int) $supplier->getKey(),
        CarbonImmutable::parse('2026-12-01'),
        CarbonImmutable::parse('2026-12-31'),
    );

    expect($statement['closing_balance'])->toBe('1000.0000')
        ->and($statement['currency_balances'])->toHaveCount(1)
        ->and($statement['currency_balances'][0]['currency'])->toBe('EGP')
        ->and($statement['currency_balances'][0]['closing'])->toBe('1000.0000');
});

it('refuses withholding on a cross-currency payment', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxpUsdInvoice($business, $supplier, $warehouse, (int) $product->getKey());

    $rule = WithholdingRule::query()->create([
        'business_id' => $business->getKey(),
        'category' => WithholdingRule::CATEGORY_SUPPLIES,
        'rate' => '1.00',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'minimum_amount' => '300.0000',
        'is_active' => true,
    ]);

    $account = fxpCashAccount($business, 'EGP');

    expect(fn () => fxpPay($business, $owner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => '4850.0000',
        'currency' => 'EGP',
    ], fxpSplits($business, $account, '4850.0000'), [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], 'fxp-wht-cross', ['rule_id' => $rule->getKey()]))
        ->toThrow(ValidationException::class);
});

it('does not let another business settle this invoice', function (): void {
    [$business, $owner, $warehouse] = fxpBusiness();
    fxpRate($business, $owner, 'USD', '48.50000000', '2026-11-01');

    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = fxpUsdInvoice($business, $supplier, $warehouse, (int) $product->getKey());

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);
    app(SeedDefaultPaymentMethodsAction::class)($other);
    fxpRate($other, $otherOwner, 'USD', '48.50000000', '2026-11-01');

    $otherSupplier = Supplier::factory()->create(['business_id' => $other->getKey()]);
    $otherAccount = fxpCashAccount($other, 'USD');

    // The other business's own chart is not seeded; the guard must
    // refuse before any posting happens (the document is unknown
    // to this business).
    expect(fn () => fxpPay($other, $otherOwner, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $otherSupplier->getKey(),
        'total_amount' => '100.0000',
        'currency' => 'USD',
    ], fxpSplits($other, $otherAccount, '100.0000'), [
        ['allocatable_type' => 'purchase_invoice', 'allocatable_id' => $invoice->getKey(), 'allocated_amount' => '100.0000'],
    ], 'fxp-tenant'))
        ->toThrow(ValidationException::class);
});
