<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Actions\SendDigestAction;
use App\Modules\Business\Mail\OwnerDigestMail;
use App\Modules\Business\Models\Alert;
use App\Modules\Business\Models\AlertRecipient;
use App\Modules\Business\Models\AlertRule;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\DigestDelivery;
use App\Modules\Business\Models\DigestRecipient;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse as InventoryWarehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    // Fixture day: Wed 2026-12-02. Tests re-pin to their
    // own "now" after digSetup().
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

test('daily digest is sent when due, with the right period and numbers', function (): void {
    [$business, $owner, $cashier, $accountant, $manager] = digSetup();

    DigestRecipient::create([
        'business_id' => $business->getKey(),
        'user_id' => $owner->getKey(),
        'frequency' => 'daily',
        'weekday' => null,
        'time' => '08:00',
        'enabled' => true,
    ]);

    Mail::fake();
    CarbonImmutable::setTestNow('2026-12-03 06:30:00'); // Thu 08:30 Cairo

    artisan('digest:send')->assertExitCode(0);

    Mail::assertSent(OwnerDigestMail::class, 1);
    // The payload carries the BUSINESS id — comparing it to the
    // owner's USER id only passed on SQLite, where the two
    // counters coincide; on MySQL they drift apart (CI #15).
    Mail::assertSent(OwnerDigestMail::class, function (OwnerDigestMail $mail) use ($business): bool {
        return $mail->payload['business_id'] === (int) $business->getKey()
            && $mail->payload['sales']['net_sales'] === '80.0000';
    });

    /** @var DigestDelivery $delivery */
    $delivery = DigestDelivery::query()->firstOrFail();

    expect($delivery->status)->toBe(DigestDelivery::STATUS_SENT)
        ->and($delivery->period_from)->toBe('2026-12-02')
        ->and($delivery->period_to)->toBe('2026-12-02')
        ->and($delivery->payload['sales']['net_sales'])->toBe('80.0000')
        ->and($delivery->payload['sales']['invoice_count'])->toBe(1)
        ->and($delivery->payload['collections']['total'])->toBe('130.0000')
        ->and($delivery->payload['expenses'])->toBe('500.0000')
        ->and($delivery->payload['gross_profit'])->toBe('32.0000')
        ->and($delivery->payload['open_alerts'])->toBe(1)
        ->and($delivery->payload['top_exceptions'])->toHaveCount(2)
        ->and($delivery->payload['top_exceptions'][0]['user'])->toBe($manager->name)
        ->and($delivery->payload['top_exceptions'][0]['score'])->toBe('3')
        // The owner scores 2: the Dec 2 cash sale's cashbox
        // movement falls outside any cash session (no
        // session was ever opened in this fixture).
        ->and($delivery->payload['top_exceptions'][1]['user'])->toBe($owner->name)
        ->and($delivery->payload['top_exceptions'][1]['score'])->toBe('2')
        ->and($delivery->subject)->toContain('02/12/2026')
        ->and($delivery->subject)->not->toContain('2026-12-02')
        ->and($delivery->whatsapp_text)->toContain('02/12/2026')
        ->and($delivery->whatsapp_text)->toContain('80.0000')
        ->and($delivery->whatsapp_text)->toContain('130.0000');
});

test('daily digest is not sent before the scheduled hour', function (): void {
    [$business, $owner] = digSetup();

    DigestRecipient::create([
        'business_id' => $business->getKey(),
        'user_id' => $owner->getKey(),
        'frequency' => 'daily',
        'weekday' => null,
        'time' => '08:00',
        'enabled' => true,
    ]);

    Mail::fake();
    CarbonImmutable::setTestNow('2026-12-03 05:30:00'); // Thu 07:30 Cairo

    artisan('digest:send')->assertExitCode(0);

    Mail::assertNotSent(OwnerDigestMail::class);
    expect(DigestDelivery::query()->count())->toBe(0);
});

test('weekly digest is sent on its weekday with a 7-day period, and not on other days', function (): void {
    [$business, $owner, $cashier, $accountant, $manager] = digSetup();

    DigestRecipient::create([
        'business_id' => $business->getKey(),
        'user_id' => $manager->getKey(),
        'frequency' => 'weekly',
        'weekday' => 6, // Saturday
        'time' => '08:00',
        'enabled' => true,
    ]);

    Mail::fake();
    CarbonImmutable::setTestNow('2026-12-05 06:30:00'); // Sat 08:30 Cairo

    artisan('digest:send')->assertExitCode(0);

    Mail::assertSent(OwnerDigestMail::class, 1);

    /** @var DigestDelivery $delivery */
    $delivery = DigestDelivery::query()->firstOrFail();

    expect($delivery->period_from)->toBe('2026-11-28')
        ->and($delivery->period_to)->toBe('2026-12-04')
        ->and($delivery->payload['sales']['net_sales'])->toBe('90.0000'); // Dec 2 cash 80 + Dec 3 cash 10

    CarbonImmutable::setTestNow('2026-12-06 06:30:00'); // Sun 08:30 Cairo

    artisan('digest:send')->assertExitCode(0);

    Mail::assertSent(OwnerDigestMail::class, 1);
    expect(DigestDelivery::query()->count())->toBe(1);
});

test('a period is never sent twice', function (): void {
    [$business, $owner] = digSetup();

    DigestRecipient::create([
        'business_id' => $business->getKey(),
        'user_id' => $owner->getKey(),
        'frequency' => 'daily',
        'weekday' => null,
        'time' => '08:00',
        'enabled' => true,
    ]);

    Mail::fake();
    CarbonImmutable::setTestNow('2026-12-03 06:30:00');

    artisan('digest:send')->assertExitCode(0);
    artisan('digest:send')->assertExitCode(0);

    Mail::assertSent(OwnerDigestMail::class, 1);
    expect(DigestDelivery::query()->count())->toBe(1);
});

test('a disabled recipient receives nothing', function (): void {
    [$business, $owner] = digSetup();

    DigestRecipient::create([
        'business_id' => $business->getKey(),
        'user_id' => $owner->getKey(),
        'frequency' => 'daily',
        'weekday' => null,
        'time' => '08:00',
        'enabled' => false,
    ]);

    Mail::fake();
    CarbonImmutable::setTestNow('2026-12-03 06:30:00');

    artisan('digest:send')->assertExitCode(0);

    Mail::assertNotSent(OwnerDigestMail::class);
    expect(DigestDelivery::query()->count())->toBe(0);
});

test('profit is hidden from a viewer without sales.view_profit', function (): void {
    [$business, $owner, $cashier] = digSetup();

    Mail::fake();

    $delivery = app(SendDigestAction::class)($business, $cashier, '2026-12-02', '2026-12-02', 'daily');

    expect($delivery->payload['gross_profit'])->toBeNull()
        ->and($delivery->whatsapp_text)->not->toContain('الربح الإجمالي');

    Mail::assertSent(OwnerDigestMail::class, function (OwnerDigestMail $mail): bool {
        return ! str_contains($mail->render(), '32.0000');
    });

    // The owner (who holds the permission) sees the profit.
    $ownerDelivery = app(SendDigestAction::class)($business, $owner, '2026-12-02', '2026-12-02', 'daily');

    expect($ownerDelivery->payload['gross_profit'])->toBe('32.0000');

    Mail::assertSent(OwnerDigestMail::class, function (OwnerDigestMail $mail): bool {
        return str_contains($mail->render(), '32.0000');
    });
});

test('a cashbox-scoped recipient sees only the cashbox, never the bank', function (): void {
    [$business, $owner, $cashier, $accountant, $manager, $warehouseUser, $cashbox, $bank] = digSetup();

    $scoped = User::factory()->create();
    addMemberWithRole($scoped, $business, 'manager', cashAccountId: (int) $cashbox->getKey());

    DigestRecipient::create([
        'business_id' => $business->getKey(),
        'user_id' => $scoped->getKey(),
        'frequency' => 'daily',
        'weekday' => null,
        'time' => '08:00',
        'enabled' => true,
    ]);

    Mail::fake();
    CarbonImmutable::setTestNow('2026-12-03 06:30:00');

    artisan('digest:send')->assertExitCode(0);

    /** @var DigestDelivery $delivery */
    $delivery = DigestDelivery::query()->firstOrFail();

    expect($delivery->payload['accounts'])->toHaveCount(1)
        ->and($delivery->payload['accounts'][0]['id'])->toBe((int) $cashbox->getKey())
        ->and($delivery->payload['collections']['total'])->toBe('80.0000')
        ->and($delivery->payload['collections']['by_method'])->toHaveCount(1);
});

test('manual send-now delivers once, then refuses the same period', function (): void {
    [$business, $owner] = digSetup();

    Mail::fake();
    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/digests/send-now", ['frequency' => 'daily'])
        ->assertCreated()
        ->assertJsonPath('delivery.status', 'sent');

    expect(DigestDelivery::query()->count())->toBe(1);

    postJson("/businesses/{$business->getKey()}/digests/send-now", ['frequency' => 'daily'])
        ->assertUnprocessable();

    expect(DigestDelivery::query()->count())->toBe(1);
    Mail::assertSent(OwnerDigestMail::class, 1);
});

test('the WhatsApp text is share-ready, never auto-sent', function (): void {
    [$business, $owner] = digSetup();

    Mail::fake();
    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/digests/send-now", ['frequency' => 'daily'])
        ->assertCreated();

    /** @var DigestDelivery $delivery */
    $delivery = DigestDelivery::query()->firstOrFail();

    expect($delivery->channel)->toBe('email')
        ->and(DigestDelivery::query()->where('channel', 'whatsapp')->count())->toBe(0);

    Mail::assertSent(OwnerDigestMail::class, function (OwnerDigestMail $mail): bool {
        return str_contains($mail->render(), 'لا يرسل أي رسالة واتساب');
    });

    get("/businesses/{$business->getKey()}/digests/{$delivery->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('delivery.whatsapp_text', $delivery->whatsapp_text)
            ->where('delivery.whatsapp_url', 'https://wa.me/?text='.urlencode($delivery->whatsapp_text)));
});

test('digest history is visible to viewers, 403 for cashiers, 404 for non-members', function (): void {
    [$business, $owner, $cashier] = digSetup();

    Mail::fake();
    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/digests/send-now", ['frequency' => 'daily'])
        ->assertCreated();

    get("/businesses/{$business->getKey()}/digests")->assertOk();

    actingAs($cashier);
    get("/businesses/{$business->getKey()}/digests")->assertForbidden();

    $stranger = User::factory()->create();
    actingAs($stranger);
    get("/businesses/{$business->getKey()}/digests")->assertNotFound();
});

test('recipients can be created, updated and deleted, with validation', function (): void {
    [$business, $owner, $cashier, $accountant] = digSetup();

    actingAs($owner);

    // Weekly without a weekday → 422.
    postJson("/businesses/{$business->getKey()}/digests/recipients", [
        'user_id' => $accountant->getKey(),
        'frequency' => 'weekly',
        'time' => '09:00',
    ])->assertUnprocessable();

    // Bad time → 422.
    postJson("/businesses/{$business->getKey()}/digests/recipients", [
        'user_id' => $accountant->getKey(),
        'frequency' => 'daily',
        'time' => '25:00',
    ])->assertUnprocessable();

    // A user without digest.view → 422.
    postJson("/businesses/{$business->getKey()}/digests/recipients", [
        'user_id' => $cashier->getKey(),
        'frequency' => 'daily',
        'time' => '08:00',
    ])->assertUnprocessable();

    $response = postJson("/businesses/{$business->getKey()}/digests/recipients", [
        'user_id' => $accountant->getKey(),
        'frequency' => 'daily',
        'time' => '08:00',
    ]);
    $response->assertCreated();
    $recipientId = (int) $response->json('recipient.id');

    // Duplicate user → 422.
    postJson("/businesses/{$business->getKey()}/digests/recipients", [
        'user_id' => $accountant->getKey(),
        'frequency' => 'daily',
        'time' => '09:00',
    ])->assertUnprocessable();

    patchJson("/businesses/{$business->getKey()}/digests/recipients/{$recipientId}", [
        'time' => '09:30',
    ])->assertOk()->assertJsonPath('recipient.time', '09:30');

    // Switching to weekly without a weekday → 422.
    patchJson("/businesses/{$business->getKey()}/digests/recipients/{$recipientId}", [
        'frequency' => 'weekly',
    ])->assertUnprocessable();

    patchJson("/businesses/{$business->getKey()}/digests/recipients/{$recipientId}", [
        'frequency' => 'weekly',
        'weekday' => 6,
    ])->assertOk()->assertJsonPath('recipient.weekday', 6);

    deleteJson("/businesses/{$business->getKey()}/digests/recipients/{$recipientId}")
        ->assertNoContent();

    expect(DigestRecipient::query()->count())->toBe(0);

    // A cashier cannot manage recipients at all.
    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/digests/recipients", [
        'user_id' => $accountant->getKey(),
        'frequency' => 'daily',
        'time' => '08:00',
    ])->assertForbidden();
});

test('the daily digest totals only the completed day', function (): void {
    [$business, $owner] = digSetup();

    DigestRecipient::create([
        'business_id' => $business->getKey(),
        'user_id' => $owner->getKey(),
        'frequency' => 'daily',
        'weekday' => null,
        'time' => '08:00',
        'enabled' => true,
    ]);

    Mail::fake();
    CarbonImmutable::setTestNow('2026-12-03 06:30:00');

    artisan('digest:send')->assertExitCode(0);

    /** @var DigestDelivery $delivery */
    $delivery = DigestDelivery::query()->firstOrFail();

    // The Dec 3 sale (10.0000) is NOT in yesterday's digest.
    expect($delivery->payload['sales']['net_sales'])->toBe('80.0000')
        ->and($delivery->payload['sales']['invoice_count'])->toBe(1);
});

test('collections are separated by method and accounts are separate rows', function (): void {
    [$business, $owner] = digSetup();

    DigestRecipient::create([
        'business_id' => $business->getKey(),
        'user_id' => $owner->getKey(),
        'frequency' => 'daily',
        'weekday' => null,
        'time' => '08:00',
        'enabled' => true,
    ]);

    Mail::fake();
    CarbonImmutable::setTestNow('2026-12-03 06:30:00');

    artisan('digest:send')->assertExitCode(0);

    /** @var DigestDelivery $delivery */
    $delivery = DigestDelivery::query()->firstOrFail();

    /** @var list<array<string, mixed>> $byMethod */
    $byMethod = $delivery->payload['collections']['by_method'];

    expect($byMethod)->toHaveCount(2)
        ->and(collect($byMethod)->sortBy('code')->values()->all())->toEqual([
            ['code' => 'cash', 'name_ar' => 'نقدي', 'name_en' => 'Cash', 'total' => '80.0000'],
            ['code' => 'instapay', 'name_ar' => 'إنستا باي', 'name_en' => 'InstaPay', 'total' => '50.0000'],
        ]);

    /** @var list<array<string, mixed>> $accounts */
    $accounts = $delivery->payload['accounts'];

    expect($accounts)->toHaveCount(2)
        // Balances are point-in-time (as of now): the cashbox
        // holds the opening 1000 + both cash sales (80 + 10).
        ->and($accounts[0]['balance'])->toBe('1090.0000')
        ->and($accounts[1]['balance'])->toBe('50.0000');
});

test('a recipient who lost digest.view is skipped, not mailed', function (): void {
    [$business, $owner, $cashier, $accountant] = digSetup();

    DigestRecipient::create([
        'business_id' => $business->getKey(),
        'user_id' => $owner->getKey(),
        'frequency' => 'daily',
        'weekday' => null,
        'time' => '08:00',
        'enabled' => true,
    ]);
    DigestRecipient::create([
        'business_id' => $business->getKey(),
        'user_id' => $accountant->getKey(),
        'frequency' => 'daily',
        'weekday' => null,
        'time' => '08:00',
        'enabled' => true,
    ]);

    // The accountant loses digest.view (role grant removed).
    $permissionId = (int) DB::table('permissions')->where('name', 'digest.view')->value('id');
    $roleId = (int) $business->roles()->where('template', 'accountant')->firstOrFail()->getKey();
    DB::table('role_permissions')
        ->where('role_id', $roleId)
        ->where('permission_id', $permissionId)
        ->delete();

    Mail::fake();
    CarbonImmutable::setTestNow('2026-12-03 06:30:00');

    artisan('digest:send')->assertExitCode(0);

    Mail::assertSent(OwnerDigestMail::class, 1);
    expect(DigestDelivery::query()->count())->toBe(1)
        ->and((int) DigestDelivery::query()->firstOrFail()->user_id)->toBe((int) $owner->getKey());
});

/**
 * Fixture day is Wed 2026-12-02 (clock pinned by
 * beforeEach). Sales, receipt, expense and cancellation
 * all happen on Dec 2; then the clock moves to Thu
 * 2026-12-03 noon and one more cash sale is posted
 * (today's sale — it must NOT appear in yesterday's
 * digest).
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: User, 6: CashAccount, 7: CashAccount, 8: Customer}
 */
function digSetup(): array
{
    [$p1, $piece] = conversionProduct();
    $business = $p1->business;
    $owner = auth()->user();

    $p1->update(['tax_class' => 'exempt']);

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $p1->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = InventoryWarehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '1000.0000',
    ]);
    $bank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'opening_balance' => '0.0000',
    ]);

    $cashier = User::factory()->create();
    addMemberWithRole($cashier, $business, 'cashier');
    $accountant = User::factory()->create();
    addMemberWithRole($accountant, $business, 'accountant');
    $manager = User::factory()->create();
    addMemberWithRole($manager, $business, 'manager');
    $warehouseUser = User::factory()->create();
    addMemberWithRole($warehouseUser, $business, 'warehouse');

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p1->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل الملخص',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);

    // Cash sale: 8 pieces x 10 = 80.0000, paid into the cashbox.
    digCashSale($business, $owner, $warehouse, $customer, $p1, $piece, $cashbox, '8');

    // Instapay receipt 50.0000, unallocated (customer_advance).
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'instapay')
        ->firstOrFail();
    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => '50.0000',
        'branch_id' => (int) $branch->getKey(),
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $bank->getKey(),
        'amount' => '50.0000',
        'external_reference' => 'DIG-RCPT-1',
    ]], [], 'dig-advance-1', $owner);

    // Expense 500.0000 incurred Dec 2.
    actingAs($owner);
    $category = ChartOfAccount::query()
        ->where('business_id', $business->getKey())
        ->where('code', '5210')
        ->firstOrFail();
    post("/businesses/{$business->getKey()}/expenses", [
        'gl_account_id' => $category->getKey(),
        'total_amount' => '500.0000',
        'tax_amount' => '0.0000',
        'incurred_at' => '2026-12-02',
    ])->assertRedirect();

    // Cancelled credit sale: 10 pieces = 100.0000, the
    // cashier's, cancelled by the manager (the cashier
    // template has no sales.cancel_invoice) — manager
    // suspicion score 3.
    $cancel = digCreditSale($business, $warehouse, $customer, $p1, $piece, $cashier, '10');
    actingAs($manager);
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$cancel->getKey()}/cancel", [
        'cancel_reason' => 'ألغاها العميل',
    ])->assertOk();

    // One open alert for the owner.
    $rule = AlertRule::query()
        ->where('business_id', $business->getKey())
        ->where('key', 'large_discount')
        ->firstOrFail();
    $alert = Alert::create([
        'business_id' => $business->getKey(),
        'alert_rule_id' => $rule->getKey(),
        'rule_key' => 'large_discount',
        'severity' => Alert::SEVERITY_WARNING,
        'title_key' => 'alerts.titles.large_discount',
        'title_params' => [],
        'entity_type' => 'sales_invoice',
        'entity_id' => '1',
        'dedup_key' => 'large_discount:sales_invoice:1',
        'status' => Alert::STATUS_OPEN,
        'url' => "/businesses/{$business->getKey()}/sales/invoices/1",
        'meta' => [],
    ]);
    AlertRecipient::create(['alert_id' => $alert->getKey(), 'user_id' => $owner->getKey()]);

    // Today's sale (Thu Dec 3): 1 piece = 10.0000 — must
    // NOT appear in yesterday's digest.
    CarbonImmutable::setTestNow('2026-12-03 12:00:00');
    digCashSale($business, $owner, $warehouse, $customer, $p1, $piece, $cashbox, '1');

    return [$business, $owner, $cashier, $accountant, $manager, $warehouseUser, $cashbox, $bank, $customer];
}

/** A cash sale of $quantity pieces, paid into the cashbox. */
function digCashSale(Business $business, User $owner, InventoryWarehouse $warehouse, Customer $customer, Product $product, Unit $piece, CashAccount $cashbox, string $quantity): SalesInvoice
{
    $invoiceId = digDraft($business, $warehouse, $customer, $product, $piece, $quantity);
    $invoice = SalesInvoice::query()->findOrFail($invoiceId);

    actingAs($owner);

    $cashMethod = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) $cashMethod->getKey(),
            'cash_account_id' => (int) $cashbox->getKey(),
            'amount' => (string) $invoice->total_amount,
        ]],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A credit sale of $quantity pieces by $actor (no receipt). */
function digCreditSale(Business $business, InventoryWarehouse $warehouse, Customer $customer, Product $product, Unit $piece, User $actor, string $quantity): SalesInvoice
{
    actingAs($actor);

    $invoiceId = digDraft($business, $warehouse, $customer, $product, $piece, $quantity);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

function digDraft(Business $business, InventoryWarehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'branch_id' => (int) $warehouse->branch_id,
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => $quantity,
        ]],
    ]);
    $response->assertCreated();

    return (int) $response->json('invoice.id');
}
