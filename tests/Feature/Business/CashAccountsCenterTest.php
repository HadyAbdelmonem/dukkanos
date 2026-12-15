<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Models\Permission;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * A business with one product priced 10.00 a piece in the seeded
 * Retail list (14% sale tax armed), stocked with 100 pieces at
 * 6.00, a funded cashbox (opening 1000.00, EGP), an instapay
 * account (opening 500.00, EGP), a bank account in USD (opening
 * 200.00), a regular customer, a cashier and a manager.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: Product, 5: Unit, 6: Branch, 7: Warehouse, 8: Customer, 9: CashAccount, 10: CashAccount, 11: CashAccount}
 */
function ctrBusiness(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['barcode' => '6221234567890', 'tax_class' => 'standard']);

    TaxRate::create([
        'business_id' => $business->getKey(),
        'name' => 'ضريبة 14%',
        'rate' => '14',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
    ]);

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultPaymentMethodsAction::class)($business);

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
    $bank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'currency' => 'USD',
        'opening_balance' => '200.0000',
    ]);

    $customer = Customer::factory()->create(['business_id' => $business->getKey(), 'name' => 'عميل المركز']);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'freight_amount' => '0',
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '100',
            'unit_cost' => '6.0000',
        ]],
    ], $owner);
    app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'ctr-buy-'.$invoice->getKey(), $owner);

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    return [$business, $owner, $cashier, $manager, $product, $piece, $branch, $warehouse, $customer, $cashbox, $instapay, $bank];
}

function ctrMethod(Business $business, string $code): PaymentMethod
{
    return PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', $code)
        ->firstOrFail();
}

/** A posted credit invoice for 10 pieces (114.00 incl. 14% tax). */
function ctrPostedInvoice(Business $business, Customer $customer, Warehouse $warehouse, Product $product, Unit $piece): SalesInvoice
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ]);
    $response->assertCreated();
    $invoiceId = (int) $response->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A receipt of $amount against the invoice, from the instapay account. */
function ctrReceive(Business $business, User $owner, Customer $customer, SalesInvoice $invoice, string $amount, string $key): void
{
    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => $amount,
    ], [[
        'payment_method_id' => ctrMethod($business, 'instapay')->getKey(),
        'cash_account_id' => CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_INSTAPAY)->firstOrFail()->getKey(),
        'amount' => $amount,
        'external_reference' => 'INSTAPAY-CTR-1',
    ]], [[
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => $amount,
    ]], $key, $owner);
}

/**
 * @param  array<int, array<string, mixed>>  $rows
 * @return array<string, mixed>
 */
function ctrRowFor(array $rows, int $accountId): array
{
    foreach ($rows as $row) {
        if ((int) $row['id'] === $accountId) {
            return $row;
        }
    }

    throw new RuntimeException('No overview row for account '.$accountId);
}

/**
 * A user who may view cash accounts but NOT their balances: a
 * custom role carrying only `cash_account.view`.
 */
function ctrViewOnlyUser(Business $business): User
{
    $user = createUser();
    $role = Role::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عرض فقط',
        'template' => RoleTemplates::TEMPLATE_CUSTOM,
    ]);
    $role->permissions()->attach(
        Permission::query()->whereIn('name', ['business.view', 'cash_account.view'])->pluck('id')->all()
    );

    $member = BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $user->getKey(),
        'status' => BusinessMember::STATUS_ACTIVE,
        'invited_at' => now(),
        'joined_at' => now(),
    ]);
    MemberRole::create([
        'business_member_id' => $member->getKey(),
        'role_id' => $role->getKey(),
    ]);

    return $user;
}

it('shows opening, period inflows/outflows and the expected balance per account (F9.1)', function (): void {
    [$business, $owner, , , , , , , $customer, $cashbox] = ctrBusiness();

    // A receipt in the current month and a payout, plus a receipt
    // dated last month: the period columns count only December,
    // the expected balance counts everything.
    app(RecordCashMovementAction::class)($business, $cashbox, 'in', '114.0000', 'EGP', 'customer_collection', 'payment', 1, 'PAY-CTR-1', ['counterparty_id' => $customer->getKey(), 'counterparty_type' => 'customer'], $owner);
    app(RecordCashMovementAction::class)($business, $cashbox, 'out', '50.0000', 'EGP', 'expense_payout', 'manual', 'M-1', null, [], $owner);
    app(RecordCashMovementAction::class)($business, $cashbox, 'in', '200.0000', 'EGP', 'customer_collection', 'payment', 2, 'PAY-CTR-2', ['transaction_at' => CarbonImmutable::parse('2026-11-15 10:00:00')], $owner);

    actingAs($owner);
    get("/businesses/{$business->getKey()}/cash-accounts")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('accounts.data', function (Collection $rows) use ($cashbox): bool {
                $row = ctrRowFor($rows->all(), (int) $cashbox->getKey());
                expect($row['opening_balance'])->toBe('1000.0000')
                    ->and($row['period_inflows'])->toBe('114.0000')
                    ->and($row['period_outflows'])->toBe('50.0000')
                    ->and($row['expected_balance'])->toBe('1264.0000')
                    ->and($row['last_reconciliation_date'])->toBeNull();

                return true;
            })
            ->where('period.from', '2026-12-01')
            ->where('period.to', '2026-12-31'));
});

it('shows the last reconciliation date and hides money from a user without the balance permission (F9.1)', function (): void {
    [$business, $owner, , , , , , , , $cashbox] = ctrBusiness();

    CashReconciliation::factory()->create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $cashbox->getKey(),
        'reconciliation_date' => '2026-12-01',
        'status' => CashReconciliation::STATUS_COMPLETED,
    ]);

    // A view-only user sees the account and the reconciliation
    // date, but no money column.
    actingAs(ctrViewOnlyUser($business));
    get("/businesses/{$business->getKey()}/cash-accounts")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('accounts.data', function (Collection $rows) use ($cashbox): bool {
                $row = ctrRowFor($rows->all(), (int) $cashbox->getKey());
                expect($row['opening_balance'])->toBeNull()
                    ->and($row['period_inflows'])->toBeNull()
                    ->and($row['expected_balance'])->toBeNull()
                    ->and($row['last_reconciliation_date'])->toBe('2026-12-01');

                return true;
            }));
});

it('never collapses accounts of different currencies into one total (F9.1)', function (): void {
    [$business, $owner] = ctrBusiness();

    actingAs($owner);
    get("/businesses/{$business->getKey()}/cash-accounts")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('totals', null));
});

it('shows one combined total only when every visible account shares a currency (F9.1)', function (): void {
    [$business, $owner, , , , , , , , , , $bank] = ctrBusiness();

    $bank->update(['currency' => 'EGP']);

    actingAs($owner);
    get("/businesses/{$business->getKey()}/cash-accounts")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('totals.currency', 'EGP')
            ->where('totals.opening_balance', '1700.0000')
            ->where('totals.expected_balance', '1700.0000'));
});

it('shows the statement columns on the ledger: invoice totals, counterparty, method, reference, employee (F9.1)', function (): void {
    [$business, $owner, , , $product, $piece, , $warehouse, $customer, $cashbox, $instapay] = ctrBusiness();

    $invoice = ctrPostedInvoice($business, $customer, $warehouse, $product, $piece);
    ctrReceive($business, $owner, $customer, $invoice, '50.0000', 'ctr-rec-1');

    actingAs($owner);
    get("/businesses/{$business->getKey()}/cash-accounts/{$instapay->getKey()}/movements")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', function (Collection $rows) use ($invoice, $customer): bool {
                expect($rows)->toHaveCount(1);

                $row = $rows[0];
                expect($row['invoice_number'])->toBe($invoice->document_number)
                    ->and($row['source_document_date'])->toBe('2026-12-02')
                    ->and($row['invoice_total'])->toBe('114.0000')
                    ->and($row['invoice_paid_so_far'])->toBe('50.0000')
                    ->and($row['invoice_remaining'])->toBe('64.0000')
                    ->and($row['counterparty_name'])->toBe($customer->name)
                    ->and($row['method_code'])->toBe('instapay')
                    ->and($row['external_reference'])->toBe('INSTAPAY-CTR-1')
                    ->and($row['employee_name'])->not->toBeNull()
                    ->and($row['running_balance'])->toBe('550.0000');

                return true;
            }));

    // A transfer movement carries no invoice columns.
    app(RecordCashMovementAction::class)($business, $cashbox, 'out', '10.0000', 'EGP', 'internal_transfer_out', 'internal_transfer', 'TRF-1', null, ['counterparty_id' => $instapay->getKey(), 'counterparty_type' => 'cash_account'], $owner);

    get("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/movements")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', function (Collection $rows): bool {
                $row = $rows[0];
                expect($row['invoice_total'])->toBeNull()
                    ->and($row['invoice_paid_so_far'])->toBeNull()
                    ->and($row['invoice_remaining'])->toBeNull()
                    ->and($row['source_document_date'])->toBe('2026-12-02');

                return true;
            }));
});

it('searches by movement number, invoice number, payment reference, party name and exact amount (F9.1)', function (): void {
    [$business, $owner, , , $product, $piece, , $warehouse, $customer, $cashbox, $instapay] = ctrBusiness();

    $invoice = ctrPostedInvoice($business, $customer, $warehouse, $product, $piece);
    ctrReceive($business, $owner, $customer, $invoice, '50.0000', 'ctr-search-1');
    $movement = CashAccountMovement::query()->where('cash_account_id', $instapay->getKey())->firstOrFail();

    actingAs($owner);
    $base = "/businesses/{$business->getKey()}/cash/search";

    get($base.'?q='.$movement->movement_number)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', fn (Collection $rows) => count($rows) === 1 && (int) $rows[0]['id'] === (int) $movement->getKey()));

    get($base.'?q='.$invoice->document_number)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', fn (Collection $rows) => count($rows) === 1));

    get($base.'?q=INSTAPAY-CTR-1')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', fn (Collection $rows) => count($rows) === 1));

    get($base.'?q='.urlencode('عميل المركز'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', fn (Collection $rows) => count($rows) === 1));

    get($base.'?q=50')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', fn (Collection $rows) => count($rows) === 1));

    get($base.'?q=999999')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', fn (Collection $rows) => count($rows) === 0));
});

it('searches by date range, method and direction, and scopes results to the accounts the user may view (F9.1)', function (): void {
    [$business, $owner, $cashier, , $product, $piece, , $warehouse, $customer, $cashbox, $instapay] = ctrBusiness();

    $invoice = ctrPostedInvoice($business, $customer, $warehouse, $product, $piece);
    ctrReceive($business, $owner, $customer, $invoice, '50.0000', 'ctr-search-2');

    actingAs($owner);
    $base = "/businesses/{$business->getKey()}/cash/search";

    get($base.'?date_from=2026-12-01&date_to=2026-12-02')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', fn (Collection $rows) => count($rows) === 1));

    get($base.'?date_from=2026-11-01&date_to=2026-11-30')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', fn (Collection $rows) => count($rows) === 0));

    get($base.'?direction=out')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', fn (Collection $rows) => count($rows) === 0));

    // The cashier may view the cashbox but the instapay account is
    // outside their assignment, so the same query finds nothing
    // for them.
    $scopedCashier = createUser();
    addMemberWithRole($scopedCashier, $business, RoleTemplates::TEMPLATE_CASHIER, cashAccountId: $cashbox->getKey());

    actingAs($scopedCashier);
    get($base.'?q=INSTAPAY-CTR-1')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', fn (Collection $rows) => count($rows) === 0));
});

it('drill-down: a search result links to its account ledger and its source document (F9.1)', function (): void {
    [$business, $owner, , , $product, $piece, , $warehouse, $customer, , $instapay] = ctrBusiness();

    $invoice = ctrPostedInvoice($business, $customer, $warehouse, $product, $piece);
    ctrReceive($business, $owner, $customer, $invoice, '50.0000', 'ctr-drill-1');

    actingAs($owner);
    get("/businesses/{$business->getKey()}/cash/search?q=INSTAPAY-CTR-1")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('movements.data', function (Collection $rows) use ($business, $instapay): bool {
                $row = $rows[0];
                expect($row['ledger_url'])->toBe("/businesses/{$business->getKey()}/cash-accounts/{$instapay->getKey()}/movements")
                    ->and($row['source_url'])->not->toBeNull()
                    ->and($row['source_label'])->not->toBeNull();

                return true;
            }));
});
