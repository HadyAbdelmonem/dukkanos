<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Alert;
use App\Modules\Business\Models\AlertRule;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Models\DayClose;
use App\Modules\Business\Models\EmployeeCustody;
use App\Modules\Business\Services\AlertEvaluationService;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ApplyStockCountAction;
use App\Modules\Inventory\Actions\CountStockCountAction;
use App\Modules\Inventory\Actions\CreateStockCountAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Actions\ReviewStockCountAction;
use App\Modules\Inventory\Actions\SnapshotStockCountAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\CreateSupplierRmaAction;
use App\Modules\Purchasing\Actions\LogSupplierRmaAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\SendSupplierRmaAction;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-03 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/*
 * Alert center (F10.5, E10.6). Fixture: one business where
 * EVERY available rule fires exactly where it should — 16
 * open alerts across the 14 available rules (cash_variance
 * fires twice: a locked session at -75.0000 and a locked
 * day-close at -60.0000). Time is pinned to 2026-12-03
 * 12:00 Cairo.
 */

it('triggers every configured alert at its threshold (E10.6)', function (): void {
    [$business, $owner] = alrSetup();

    $result = app(AlertEvaluationService::class)->evaluate($business);

    expect($result['created'])->toBe(16)
        ->and($result['resolved'])->toBe(0);

    $alerts = Alert::query()->where('business_id', $business->getKey())->orderBy('rule_key')->get();

    expect($alerts)->toHaveCount(16);

    $byRule = $alerts->groupBy('rule_key')->map->count()->all();

    expect($byRule)->toBe([
        'below_cost_sale' => 1,
        'cash_variance' => 2,
        'cheque_bounced' => 1,
        'cheque_due' => 1,
        'credit_limit_exceeded' => 1,
        'high_count_variance' => 1,
        'large_discount' => 2,
        'low_stock' => 1,
        'negative_stock' => 1,
        'old_employee_custody' => 1,
        'out_of_stock' => 1,
        'overdue_receivables' => 1,
        'rma_open_too_long' => 1,
        'supplier_payment_due' => 1,
    ]);

    // Severities come from the registry, not the data.
    expect($alerts->where('rule_key', 'out_of_stock')->firstOrFail()->severity)->toBe('critical')
        ->and($alerts->where('rule_key', 'negative_stock')->firstOrFail()->severity)->toBe('critical')
        ->and($alerts->where('rule_key', 'cheque_bounced')->firstOrFail()->severity)->toBe('critical')
        ->and($alerts->where('rule_key', 'below_cost_sale')->firstOrFail()->severity)->toBe('critical')
        ->and($alerts->where('rule_key', 'low_stock')->firstOrFail()->severity)->toBe('warning');

    // The below-cost alert names the invoice only — no cost
    // figure anywhere in it (the F8.11 cost-leak rule).
    $belowCost = $alerts->where('rule_key', 'below_cost_sale')->firstOrFail();
    expect(json_encode($belowCost->meta))->not->toContain('6.0000')
        ->and(json_encode($belowCost->title_params))->not->toContain('6.0000');

    // Every alert carries a deep link under this business.
    foreach ($alerts as $alert) {
        expect($alert->url)->toStartWith('/businesses/'.$business->getKey().'/');
    }

    // Spot-check the numbers the rules computed.
    expect($alerts->where('rule_key', 'low_stock')->firstOrFail()->meta['on_hand'])->toBe('5.000')
        ->and($alerts->where('rule_key', 'negative_stock')->firstOrFail()->meta['on_hand'])->toBe('-2.000')
        ->and($alerts->where('rule_key', 'overdue_receivables')->firstOrFail()->meta['max_age_days'])->toBe('13')
        ->and($alerts->where('rule_key', 'high_count_variance')->firstOrFail()->meta['variance_value'])->toBe('200.0000')
        ->and($alerts->where('rule_key', 'credit_limit_exceeded')->firstOrFail()->meta['outstanding'])->toBe('100.0000');
});

it('fires nothing below the thresholds (E10.6)', function (): void {
    [$business] = alrQuietBusiness();

    $result = app(AlertEvaluationService::class)->evaluate($business);

    expect($result['created'])->toBe(0)
        ->and(Alert::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('de-duplicates: a second evaluation creates nothing new (E10.6)', function (): void {
    [$business] = alrSetup();

    app(AlertEvaluationService::class)->evaluate($business);
    $first = Alert::query()->where('business_id', $business->getKey())->orderBy('id')->pluck('id')->all();

    $second = app(AlertEvaluationService::class)->evaluate($business);

    expect($second['created'])->toBe(0)
        ->and($second['resolved'])->toBe(0)
        ->and(Alert::query()->where('business_id', $business->getKey())->orderBy('id')->pluck('id')->all())->toBe($first);
});

it('resolves alerts when the condition clears and re-fires when it breaks again (E10.6)', function (): void {
    [$business, $owner, $warehouse, $p2, $chequeDueId, $overdueCustomer, $overdueInvoice] = alrSetup();

    app(AlertEvaluationService::class)->evaluate($business);
    expect(Alert::query()->where('business_id', $business->getKey())->where('status', 'open')->count())->toBe(16);

    // Restock P2 to its minimum, collect the due cheque, and
    // settle the overdue invoice.
    actingAs($owner);
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p2->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-RESTOCK',
        'unit_quantity' => '5.000',
        'unit_cost' => '6.0000',
    ], $owner);

    $bank = alrBank($business);
    postJson("/businesses/{$business->getKey()}/cheques/{$chequeDueId}/deposit", ['deposit_account_id' => (int) $bank->getKey()])->assertRedirect();
    postJson("/businesses/{$business->getKey()}/cheques/{$chequeDueId}/collect", [])->assertRedirect();

    alrReceive($business, $owner, $overdueCustomer, $overdueInvoice, '100.0000', $bank, 'alr-settle-1');

    $result = app(AlertEvaluationService::class)->evaluate($business);

    expect($result['resolved'])->toBe(3)
        ->and($result['created'])->toBe(0)
        ->and(Alert::query()->where('business_id', $business->getKey())->where('status', 'open')->count())->toBe(13)
        ->and(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'out_of_stock')->where('status', 'resolved')->count())->toBe(1)
        ->and(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'cheque_due')->where('status', 'resolved')->count())->toBe(1)
        ->and(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'overdue_receivables')->where('status', 'resolved')->count())->toBe(1);

    // The resolved rows keep their resolution time.
    expect(Alert::query()->where('business_id', $business->getKey())->where('status', 'resolved')->firstOrFail()->resolved_at)->not->toBeNull();

    // Break the condition again: P2 back to zero restocks
    // a NEW alert (a new row — the old one stays resolved).
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p2->getKey(),
        'movement_type' => StockMovement::TYPE_ADJUSTMENT_OUT,
        'source_type' => 'adjustment',
        'source_number' => 'ADJ-1',
        'unit_quantity' => '-5.000',
        'unit_cost' => '6.0000',
    ], $owner);

    $third = app(AlertEvaluationService::class)->evaluate($business);

    expect($third['created'])->toBe(1)
        ->and(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'out_of_stock')->count())->toBe(2);
});

it('delivers each alert only to subscribed, permitted members (E10.6)', function (): void {
    [$business, $owner, $manager, $cashier, $accountant, $warehouseUser] = alrSetupWithMembers();

    app(AlertEvaluationService::class)->evaluate($business);

    // The owner and the manager hold every permission: all 16.
    alrAssertVisibleCount($business, $owner, 16);
    alrAssertVisibleCount($business, $manager, 16);
    alrAssertVisibleCount($business, $accountant, 16);

    // The cashier holds cheques/collections/custody/cash/
    // sales.view but NOT stock.view, purchase.view or
    // sales.view_profit: 2 cheques + credit + overdue +
    // custody + 2 cash variances + 2 large discounts = 9.
    alrAssertVisibleCount($business, $cashier, 9);

    // The warehouse user holds stock.view only: the three
    // stock rules + the count variance = 4.
    alrAssertVisibleCount($business, $warehouseUser, 4);

    // Unsubscribing from one rule removes exactly that
    // rule's alerts for that user — and nobody else's.
    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/alerts/subscriptions/cheque_due", ['enabled' => false])->assertOk();

    app(AlertEvaluationService::class)->evaluate($business);

    alrAssertVisibleCount($business, $cashier, 8);
    alrAssertVisibleCount($business, $owner, 16);
});

it('tracks read/unread per user and counts only open, unread alerts (E10.6)', function (): void {
    [$business, $owner] = alrSetup();

    app(AlertEvaluationService::class)->evaluate($business);

    actingAs($owner);

    $index = get("/businesses/{$business->getKey()}/alerts");
    $index->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('unreadCount', 16)
            ->where('pagination.total', 16));

    $first = Alert::query()->where('business_id', $business->getKey())->orderBy('id')->firstOrFail();

    postJson("/businesses/{$business->getKey()}/alerts/{$first->getKey()}/read")->assertOk();

    get("/businesses/{$business->getKey()}/alerts")
        ->assertInertia(fn ($page) => $page->where('unreadCount', 15));

    postJson("/businesses/{$business->getKey()}/alerts/read-all")->assertOk()
        ->assertJsonPath('marked', 15);

    get("/businesses/{$business->getKey()}/alerts")
        ->assertInertia(fn ($page) => $page->where('unreadCount', 0));

    // A member who is NOT a recipient of the alert cannot
    // mark it read — and must not learn it exists (404,
    // not 403). The warehouse user is a member but holds
    // no cheques.view, so they never received this alert.
    [, , , , , $warehouseUser] = alrSetupWithMembers();
    actingAs($warehouseUser);
    postJson("/businesses/{$business->getKey()}/alerts/{$first->getKey()}/read")->assertNotFound();
});

it('deep-links every alert to its source document (E10.6)', function (): void {
    [$business, $owner] = alrSetup();

    app(AlertEvaluationService::class)->evaluate($business);

    actingAs($owner);

    $alerts = Alert::query()->where('business_id', $business->getKey())->orderBy('id')->get();

    foreach ($alerts as $alert) {
        get($alert->url)->assertOk();
    }
});

it('groups alerts by rule with counts that sum to the total (E10.6)', function (): void {
    [$business, $owner] = alrSetup();

    app(AlertEvaluationService::class)->evaluate($business);

    actingAs($owner);

    get("/businesses/{$business->getKey()}/alerts?group=rule")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('groups', function (mixed $groups): bool {
                $groups = alrAsArray($groups);

                if (count($groups) !== 14) {
                    return false;
                }

                $total = 0;
                foreach ($groups as $group) {
                    $total += (int) $group['count'];
                    if (count(alrAsArray($group['alerts'])) !== (int) $group['count']) {
                        return false;
                    }
                }

                return $total === 16;
            }));
});

it('manages rules: toggle, thresholds, and the unavailable backup rule (E10.6)', function (): void {
    [$business, $owner, , $cashier] = alrSetupWithMembers();

    actingAs($owner);

    // The rules page lists all 15, with the backup rule
    // unavailable and the rest enabled.
    get("/businesses/{$business->getKey()}/alerts/rules")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('rules', function (mixed $rules): bool {
                $rules = alrAsArray($rules);

                if (count($rules) !== 15) {
                    return false;
                }

                $backup = collect($rules)->firstWhere('key', 'backup_missed');

                return $backup !== null
                    && $backup['available'] === false
                    && $backup['unavailable_reason'] === 'requires F12.11 backups';
            })
            ->where('canManage', true));

    // Disabling cheque_due stops it firing on the next run.
    patchJson("/businesses/{$business->getKey()}/alerts/rules/cheque_due", ['enabled' => false])->assertOk();

    app(AlertEvaluationService::class)->evaluate($business);

    expect(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'cheque_due')->count())->toBe(0)
        ->and(Alert::query()->where('business_id', $business->getKey())->count())->toBe(15);

    // Re-enable with a wider threshold (10 days): the
    // stored thresholds change, and the next evaluation
    // fires the cheque rule again.
    patchJson("/businesses/{$business->getKey()}/alerts/rules/cheque_due", [
        'enabled' => true,
        'thresholds' => ['days' => 10],
    ])->assertOk();

    $rule = AlertRule::query()->where('business_id', $business->getKey())->where('key', 'cheque_due')->firstOrFail();
    expect($rule->thresholds)->toBe(['days' => 10]);

    app(AlertEvaluationService::class)->evaluate($business);
    expect(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'cheque_due')->count())->toBe(1)
        ->and(Alert::query()->where('business_id', $business->getKey())->count())->toBe(16);

    // An unknown threshold key is a 422, never stored.
    patchJson("/businesses/{$business->getKey()}/alerts/rules/cheque_due", [
        'thresholds' => ['bogus' => 5],
    ])->assertUnprocessable();

    // A negative threshold is a 422.
    patchJson("/businesses/{$business->getKey()}/alerts/rules/cheque_due", [
        'thresholds' => ['days' => -1],
    ])->assertUnprocessable();

    // An unknown rule is a 404.
    patchJson("/businesses/{$business->getKey()}/alerts/rules/nope", ['enabled' => false])->assertNotFound();

    // The cashier cannot manage rules.
    actingAs($cashier);
    patchJson("/businesses/{$business->getKey()}/alerts/rules/cheque_due", ['enabled' => false])->assertForbidden();
});

it('evaluates manually and from the command (E10.6)', function (): void {
    [$business, $owner, , $cashier] = alrSetupWithMembers();

    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/alerts/evaluate")
        ->assertOk()
        ->assertJsonPath('created', 16);
    postJson("/businesses/{$business->getKey()}/alerts/evaluate")
        ->assertOk()
        ->assertJsonPath('created', 0);

    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/alerts/evaluate")->assertForbidden();

    // artisan() returns a PendingCommand, not the exit
    // code — assert on it directly.
    artisan('alerts:evaluate', ['--business' => (string) $business->getKey()])->assertExitCode(0);
    expect(Alert::query()->where('business_id', $business->getKey())->count())->toBe(16);
});

it('never fires the backup rule: no backup system exists in v1 (E10.6)', function (): void {
    [$business] = alrSetup();

    app(AlertEvaluationService::class)->evaluate($business);

    expect(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'backup_missed')->count())->toBe(0);
});

it('refuses non-members and roleless members (E10.6)', function (): void {
    [$business, $owner] = alrSetup();

    app(AlertEvaluationService::class)->evaluate($business);

    // A user with no membership at all: 404, not 403.
    $stranger = User::factory()->create();
    actingAs($stranger);
    get("/businesses/{$business->getKey()}/alerts")->assertNotFound();
    get("/businesses/{$business->getKey()}/alerts/rules")->assertNotFound();

    // A member with no role holds no alerts.view: 403.
    $roleless = User::factory()->create();
    BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $roleless->getKey(),
        'status' => BusinessMember::STATUS_ACTIVE,
        'invited_at' => now(),
        'joined_at' => now(),
    ]);
    actingAs($roleless);
    get("/businesses/{$business->getKey()}/alerts")->assertForbidden();
});

it('renders the center with the alerts prop and the shared unread count (E10.6)', function (): void {
    [$business, $owner] = alrSetup();

    app(AlertEvaluationService::class)->evaluate($business);

    actingAs($owner);

    get("/businesses/{$business->getKey()}/alerts")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Alerts/Index')
            ->where('alerts', function (mixed $alerts): bool {
                $alerts = alrAsArray($alerts);

                return count($alerts) === 16
                    && $alerts[0]['title'] !== ''
                    && str_starts_with((string) $alerts[0]['url'], '/businesses/');
            })
            ->where('alertsUnreadCount', 16));

    get("/businesses/{$business->getKey()}/alerts/rules")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Alerts/Rules'));
});

/**
 * The full F10.5 fixture: every available rule fires.
 * Order matters: all credit sales post BEFORE any
 * backdating (the F8.6 overdue rule refuses a checkout
 * once the customer has an overdue invoice), the purchase
 * posts AFTER the sales (its receipt changes P1's average
 * cost, and the sales' cost_snapshot is fixed at checkout),
 * and the cash session + day-close lock come LAST (the
 * locked day refuses backdated postings).
 *
 * @return array{0: Business, 1: User, 2: Warehouse, 3: Product, 4: int, 5: Customer, 6: SalesInvoice, 7: User, 8: User}
 */
function alrSetup(): array
{
    [$p1, $piece] = conversionProduct();
    $business = $p1->business;
    $owner = auth()->user();

    $p1->update(['tax_class' => 'exempt', 'minimum_stock' => '10.000']);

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
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);
    Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'warehouse_type' => Warehouse::TYPE_QUARANTINE,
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

    // Negative stock is only possible when the business
    // allows it (F6.x): P4 goes to -2 on purpose.
    $business->settings->update(['negative_stock_allowed' => true]);

    // P1: 100 on hand @6.00.
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p1->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

    // P2: minimum 5, never stocked → out of stock.
    $p2 = createProduct(['business_id' => $business->getKey(), 'minimum_stock' => '5.000']);

    // P3: minimum 10, 5 on hand → low stock.
    $p3 = createProduct(['business_id' => $business->getKey(), 'minimum_stock' => '10.000']);
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p3->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0002',
        'unit_quantity' => '5.000',
        'unit_cost' => '6.0000',
    ], $owner);

    // P4: minimum 0 — its −2 balance is created AFTER the
    // stock count below, or the count would "fix" it back
    // to 0 by counting it at 0 (a counted quantity may
    // not be negative) and the negative-stock alert would
    // never fire.
    $p4 = createProduct(['business_id' => $business->getKey(), 'minimum_stock' => '0.000']);

    // P5: the count product — 10 on hand @25.00, minimum
    // 0 (the count, not a stock rule, watches it — after
    // the count it sits at 2, which would trip low stock
    // against any positive minimum).
    $p5 = createProduct(['business_id' => $business->getKey(), 'minimum_stock' => '0.000']);
    app(PostOpeningStockAction::class)($business, [[
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p5->getKey(),
        'quantity' => '10.000',
        'unit_cost' => '25.0000',
    ]], $owner);

    $c1 = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل التنبيهات',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);
    $c2 = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل تجاوز الحد',
        'credit_limit' => '50.0000',
        'payment_terms_days' => 30,
    ]);
    $c3 = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل متأخر',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);

    // All credit sales post before any backdating.
    $c1Invoice = alrCreditSale($business, $warehouse, $c1, $p1, $piece, '10');
    alrCreditSale($business, $warehouse, $c2, $p1, $piece, '10');
    $c3Invoice = alrCreditSale($business, $warehouse, $c3, $p1, $piece, '10');
    alrCashSale($business, $owner, $warehouse, $c1, $p1, $piece, $cashbox, '8');

    // The two discount sales (owner: no discount limit).
    // 25% off: net 7.50 ≥ cost 6.00 — large discount only.
    alrDiscountSale($business, $warehouse, $c1, $p1, $piece, '25');
    // 50% off: net 5.00 < cost 6.00 — large discount AND
    // below cost (below-cost policy defaults to warn).
    alrDiscountSale($business, $warehouse, $c1, $p1, $piece, '50');

    // C3's invoice is overdue: posted Nov 20, terms 0,
    // so it is 13 days past due on Dec 3.
    $c3Invoice->update(['posted_at' => CarbonImmutable::parse('2026-11-20 12:00:00')]);

    // An unallocated 100.00 receipt into the bank (a
    // customer advance): the bank's day-close expected,
    // and no invoice is paid off by it.
    alrAdvance($business, $owner, $c1, '100.0000', $bank);

    // Cheque #1: due Dec 5 (within 3 days), 50.00
    // allocated to C1's invoice.
    $chequeDueId = alrReceivedCheque($business, $owner, $c1, $c1Invoice, '100001', '50.0000', '2026-12-05');

    // Cheque #2: bounced (30.00, also allocated to C1's
    // invoice before the bounce reverses it). A bounce is
    // only allowed from DEPOSITED, so it is deposited
    // first (the deposit itself posts nothing).
    $chequeBouncedId = alrReceivedCheque($business, $owner, $c1, $c1Invoice, '100002', '30.0000', '2026-12-10');
    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/cheques/{$chequeBouncedId}/deposit", ['deposit_account_id' => (int) $bank->getKey()])->assertRedirect();
    postJson("/businesses/{$business->getKey()}/cheques/{$chequeBouncedId}/bounce", ['reason' => 'رصيد غير كافٍ'])->assertRedirect();

    // Purchase invoice: 10×P1 @40 = 400.00, posted Dec 1,
    // supplier terms 5 → due Dec 6, within 7 days.
    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'payment_terms_days' => 5,
    ]);
    $purchase = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $p1->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '10',
            'unit_cost' => '40',
        ]],
    ], $owner);
    $purchase = app(PostPurchaseInvoiceAction::class)($business, $purchase->fresh(), 'alr-purchase-1', $owner);
    $purchase->update(['posted_at' => CarbonImmutable::parse('2026-12-01 12:00:00')]);

    // RMA on that purchase: 4 units, logged + sent 20
    // days ago (Nov 13) → open too long (14 days).
    $rma = app(CreateSupplierRmaAction::class)($business, $purchase, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'reason' => 'defective batch',
        'lines' => [[
            'purchase_invoice_line_id' => (int) $purchase->lines->firstOrFail()->getKey(),
            'unit_id' => null,
            'unit_quantity' => '4',
            'defect_description' => 'dead on arrival',
            'serial_number' => 'SN-123',
        ]],
    ], $owner);
    $rma = app(LogSupplierRmaAction::class)($business, $rma, [], $owner);
    $rma = app(SendSupplierRmaAction::class)($business, $rma, $owner);
    $rma->update([
        'created_at' => CarbonImmutable::parse('2026-11-13 12:00:00'),
        'logged_at' => CarbonImmutable::parse('2026-11-13 12:00:00'),
        'sent_at' => CarbonImmutable::parse('2026-11-13 12:00:00'),
    ]);

    // Custody: 100.00 issued to the cashier, created 40
    // days ago (Oct 24) → old open custody (30 days).
    $cashier = User::factory()->create();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/custody", [
        'employee_id' => (int) $cashier->getKey(),
        'cash_account_id' => (int) $cashbox->getKey(),
        'amount' => '100.0000',
        'issued_date' => '2026-12-03',
        'purpose' => 'مشتريات سوق',
    ])->assertCreated();
    // Query-builder update: `created_at` is not in the
    // model's #[Fillable], so a model update() silently
    // drops it.
    $custodyId = (int) EmployeeCustody::query()->latest('id')->value('id');
    EmployeeCustody::query()->whereKey($custodyId)
        ->update(['created_at' => CarbonImmutable::parse('2026-10-24 12:00:00')]);

    // Stock count: P5 counted at 2 instead of 10 → the
    // variance is 8 × 25.0000 = 200.0000 (threshold 100).
    // Every other line is counted at its snapshot.
    $count = app(CreateStockCountAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);
    $snapshotted = app(SnapshotStockCountAction::class)($count, [], $owner);
    $counts = [];
    foreach ($snapshotted->lines()->get() as $line) {
        $counts[(int) $line->getKey()] = (int) $line->product_id === (int) $p5->getKey()
            ? '2.000'
            : (string) $line->snapshot_quantity;
    }
    app(CountStockCountAction::class)($snapshotted, $counts, $owner);
    $reviewed = app(ReviewStockCountAction::class)($snapshotted->fresh(), $owner);
    app(ApplyStockCountAction::class)($reviewed, $owner);

    // P4 to −2 on hand → negative stock. (After the count,
    // so the count cannot "fix" it — see above.)
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p4->getKey(),
        'movement_type' => StockMovement::TYPE_ADJUSTMENT_OUT,
        'source_type' => 'adjustment',
        'source_number' => 'ADJ-NEG',
        'unit_quantity' => '-2.000',
        'unit_cost' => '6.0000',
    ], $owner);

    // Cash session: the cashbox ledger is 1000 + 80 (cash
    // sale) − 100 (custody) = 980.00 at open; +114 in,
    // −50 out → expected 1044.00; counted 969.00 →
    // variance −75.00. Closed by the cashier, approved by
    // the accountant (the closer cannot approve).
    $accountant = User::factory()->create();
    addMemberWithRole($accountant, $business, 'accountant');
    $sessionId = alrOpenSession($business, $cashier, $cashbox, '980.0000');
    alrMove($business, $owner, $cashbox, 'in', '114.0000');
    alrMove($business, $owner, $cashbox, 'out', '50.0000', 'expense_payout');
    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'counted_closing' => '969.0000',
    ])->assertRedirect();
    actingAs($accountant);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/review", [
        'decision' => 'approve',
        'reason' => 'فرق عدّ — خسارة نشاط',
    ])->assertRedirect();
    expect(CashSession::query()->findOrFail($sessionId)->status)->toBe(CashSession::STATUS_LOCKED);

    // Day close: cashbox exact (969.00), bank 60.00 short
    // (expected 100.00, actual 40.00) → variance −60.00.
    actingAs($owner);
    $closeResponse = postJson("/businesses/{$business->getKey()}/day-closes", ['date' => '2026-12-03']);
    $closeResponse->assertCreated();
    $closeId = (int) $closeResponse->json('close.id');
    patchJson("/businesses/{$business->getKey()}/day-closes/{$closeId}/actuals", [
        'actuals' => [
            ['cash_account_id' => (int) $cashbox->getKey(), 'actual_close' => '969.0000'],
            ['cash_account_id' => (int) $bank->getKey(), 'actual_close' => '40.0000'],
        ],
    ])->assertOk();
    postJson("/businesses/{$business->getKey()}/day-closes/{$closeId}/lock", [])->assertOk();
    expect(DayClose::query()->findOrFail($closeId)->status)->toBe(DayClose::STATUS_LOCKED);

    return [$business, $owner, $warehouse, $p2, $chequeDueId, $c3, $c3Invoice, $cashier, $accountant];
}

/**
 * The full fixture plus the four role members for the
 * recipient-scope tests.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: User}
 */
function alrSetupWithMembers(): array
{
    [$business, $owner, , , , , , $cashier, $accountant] = alrSetup();

    $manager = User::factory()->create();
    addMemberWithRole($manager, $business, 'manager');

    $warehouseUser = User::factory()->create();
    addMemberWithRole($warehouseUser, $business, 'warehouse');

    return [$business, $owner, $manager, $cashier, $accountant, $warehouseUser];
}

/**
 * Normalize an assertInertia array prop (Collection or
 * array) to a plain array.
 *
 * @return array<int|string, mixed>
 */
function alrAsArray(mixed $value): array
{
    if ($value instanceof Collection) {
        return $value->all();
    }

    return is_array($value) ? $value : [];
}

/** Assert the center lists exactly $expected alerts for $user. */
function alrAssertVisibleCount(Business $business, User $user, int $expected): void
{
    actingAs($user);

    get("/businesses/{$business->getKey()}/alerts")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('pagination.total', $expected));
}

/**
 * A quiet business: everything sits just below its
 * threshold, so the evaluator must create nothing.
 *
 * @return array{0: Business, 1: User}
 */
function alrQuietBusiness(): array
{
    [$p1, $piece] = conversionProduct();
    $business = $p1->business;
    $owner = auth()->user();

    $p1->update(['tax_class' => 'exempt', 'minimum_stock' => '10.000']);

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
    $warehouse = Warehouse::factory()->create([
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

    // 21 on hand: the two sales below take 11, leaving
    // exactly 10 — not low, not out, not negative.
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p1->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-Q',
        'unit_quantity' => '21.000',
        'unit_cost' => '6.0000',
    ], $owner);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل هادئ',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);

    $invoice = alrCreditSale($business, $warehouse, $customer, $p1, $piece, '10');

    // Cheque due Dec 13: 10 days out, past the 3-day window.
    alrReceivedCheque($business, $owner, $customer, $invoice, '900001', '50.0000', '2026-12-13');

    // A 10% discount is below the 20% threshold (and the
    // net 9.00 stays above the 6.00 cost).
    alrDiscountSale($business, $warehouse, $customer, $p1, $piece, '10');

    // A locked session with variance −10.00, below the 50
    // threshold.
    $cashier = User::factory()->create();
    addMemberWithRole($cashier, $business, 'cashier');
    $accountant = User::factory()->create();
    addMemberWithRole($accountant, $business, 'accountant');
    $sessionId = alrOpenSession($business, $cashier, $cashbox, '1000.0000');
    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/close", [
        'counted_closing' => '990.0000',
    ])->assertRedirect();
    actingAs($accountant);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$sessionId}/review", [
        'decision' => 'approve',
        'reason' => 'فرق صغير',
    ])->assertRedirect();

    return [$business, $owner];
}

/** The bank account of the fixture business (type bank). */
function alrBank(Business $business): CashAccount
{
    return CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_BANK)
        ->firstOrFail();
}

function alrDraft(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity, ?string $discountPercent = null): int
{
    $line = [
        'product_id' => (int) $product->getKey(),
        'unit_id' => (int) $piece->getKey(),
        'unit_quantity' => $quantity,
    ];

    if ($discountPercent !== null) {
        $line['discount_percent'] = $discountPercent;
    }

    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'branch_id' => (int) $warehouse->branch_id,
        'lines' => [$line],
    ]);
    $response->assertCreated();

    return (int) $response->json('invoice.id');
}

/** A credit sale of $quantity pieces (no receipt at sale time). */
function alrCreditSale(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity): SalesInvoice
{
    $invoiceId = alrDraft($business, $warehouse, $customer, $product, $piece, $quantity);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A cash sale of $quantity pieces, paid into the cashbox. */
function alrCashSale(Business $business, User $owner, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, CashAccount $cashbox, string $quantity): SalesInvoice
{
    $invoiceId = alrDraft($business, $warehouse, $customer, $product, $piece, $quantity);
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

/** One discounted credit sale of a single piece. */
function alrDiscountSale(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $discountPercent): SalesInvoice
{
    $invoiceId = alrDraft($business, $warehouse, $customer, $product, $piece, '1', $discountPercent);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** An unallocated receipt into $account (a customer advance). */
function alrAdvance(Business $business, User $owner, Customer $customer, string $amount, CashAccount $account): void
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'instapay')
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
        'external_reference' => 'ALR-ADV-1',
    ]], [], 'alr-advance-1', $owner);
}

/** A receipt allocated to $invoice (settles it, in full or part). */
function alrReceive(Business $business, User $owner, Customer $customer, SalesInvoice $invoice, string $amount, CashAccount $account, string $key): void
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'instapay')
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
        'external_reference' => 'ALR-REC-'.$key,
    ]], [[
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => $amount,
    ]], $key, $owner);
}

/** A received cheque allocated to $invoice; returns its id. */
function alrReceivedCheque(Business $business, User $user, Customer $customer, SalesInvoice $invoice, string $number, string $amount, string $dueDate): int
{
    actingAs($user);

    $response = post("/businesses/{$business->getKey()}/cheques", [
        'direction' => 'received',
        'customer_id' => (int) $customer->getKey(),
        'bank_name' => 'البنك الأهلي',
        'cheque_number' => $number,
        'amount' => $amount,
        'received_at' => '2026-12-03',
        'due_date' => $dueDate,
        'allocations' => [[
            'invoice_id' => (int) $invoice->getKey(),
            'amount' => $amount,
        ]],
    ]);
    $response->assertRedirect();

    return (int) Cheque::query()->latest('id')->firstOrFail()->getKey();
}

/** Opens a cash session as $user; returns its id. */
function alrOpenSession(Business $business, User $user, CashAccount $account, string $float): int
{
    actingAs($user);

    $response = post("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/sessions", [
        'float_amount' => $float,
    ]);
    $response->assertRedirect();

    return (int) CashSession::query()->latest('id')->firstOrFail()->getKey();
}

/** Records a manual movement on $account as $owner. */
function alrMove(Business $business, User $owner, CashAccount $account, string $direction, string $amount, string $type = 'customer_collection'): void
{
    app(RecordCashMovementAction::class)(
        $business, $account, $direction, $amount, 'EGP', $type, 'manual', '1', 'M-1', [], $owner
    );
}
