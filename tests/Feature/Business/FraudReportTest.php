<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Models\DayClose;
use App\Modules\Catalog\Actions\SetProductPriceAction;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Actions\SetStockCostAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierPrice;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\put;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-03 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * @param  array<string, mixed>  $report
 * @return list<array<string, mixed>>
 */
function frdRows(array $report): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = $report['rows'];

    return $rows;
}

/**
 * @return array<string, mixed>
 */
function frdJson(Business $business, User $user, string $report, string $query = '?from=2026-12-01&to=2026-12-03'): array
{
    actingAs($user);

    $response = getJson("/businesses/{$business->getKey()}/reports/{$report}{$query}");
    $response->assertOk();

    return $response->json('report');
}

it('lists cancelled invoices by user with reasons (E10.7)', function (): void {
    [$business, $owner, , , $manager] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_cancelled_invoices');

    expect($report['basis'])->toBe('point_in_time')
        ->and(frdRows($report))->toHaveCount(2)
        ->and($report['totals']['total_amount'])->toBe('200.0000');

    $byUser = collect(frdRows($report))->keyBy('cancelled_by')->all();
    expect($byUser[$manager->name]['name'])->toStartWith('INV-')
        ->and($byUser[$manager->name]['reason'])->toBe('ألغاها العميل')
        ->and($byUser[$owner->name]['reason'])->toBe('خطأ في الفاتورة')
        ->and((string) $byUser[$manager->name]['url'])->toStartWith("/businesses/{$business->getKey()}/sales/invoices/");
});

it('lists high discounts by cashier, honouring the configured threshold (E10.7)', function (): void {
    [$business, $owner, $cashier] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_discounts_by_cashier');

    // 25% and 50% are in (threshold 20%); the 4% line is not.
    expect(frdRows($report))->toHaveCount(2)
        ->and($report['totals']['discount_amount'])->toBe('7.5000');

    $percents = collect(frdRows($report))->pluck('discount_percent')->sort()->values()->all();
    expect($percents)->toBe(['25.0000', '50.0000'])
        ->and(collect(frdRows($report))->pluck('cashier')->unique()->all())->toBe([$cashier->name]);

    // Lowering the threshold to 5 brings the 4% line in — the
    // threshold is really read from settings, not hardcoded.
    $business->settings->update(['fraud_high_discount_percent' => 4]);
    $report = frdJson($business, $owner, 'fraud_discounts_by_cashier');
    expect(frdRows($report))->toHaveCount(3);
});

it('lists approved price overrides with maker and checker (E10.7)', function (): void {
    [$business, $owner, $cashier] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_price_overrides');

    // Two approved overrides (the 25% and 50% sales); no
    // rejected or pending request appears.
    expect(frdRows($report))->toHaveCount(2)
        ->and(collect(frdRows($report))->pluck('requested_by')->unique()->all())->toBe([$cashier->name])
        ->and(collect(frdRows($report))->pluck('approved_by')->unique()->all())->toBe([$owner->name]);
});

it('lists below-cost sales with the loss, profit-gated (E10.7)', function (): void {
    [$business, $owner, $cashier] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_below_cost_sales');

    // Only the 50% line: net 5.00 < cost 6.00, loss 1.00.
    // The 25% line nets 7.50 ≥ 6.00 and stays out.
    expect(frdRows($report))->toHaveCount(1)
        ->and(frdRows($report)[0]['loss_amount'])->toBe('1.0000')
        ->and(frdRows($report)[0]['cashier'])->toBe($cashier->name)
        ->and($report['totals']['loss_amount'])->toBe('1.0000');

    // A viewer without sales.view_profit gets 403, not rows.
    actingAs($cashier);
    getJson("/businesses/{$business->getKey()}/reports/fraud_below_cost_sales?from=2026-12-01&to=2026-12-03")->assertForbidden();
});

it('lists returns without an invoice only (E10.7)', function (): void {
    [$business, $owner] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_returns_without_invoice');

    expect(frdRows($report))->toHaveCount(1)
        ->and(frdRows($report)[0]['total_amount'])->toBe('5.0000')
        ->and(frdRows($report)[0]['reason'])->toBe('إرجاع بدون فاتورة');
});

it('lists money documents created outside business hours (E10.7)', function (): void {
    [$business, $owner] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_after_hours');

    // 07:30 invoice, 23:15 payment, 23:30 purchase — the
    // noon invoice, noon payment and noon purchase stay out.
    expect(frdRows($report))->toHaveCount(3)
        ->and(collect(frdRows($report))->pluck('kind')->sort()->values()->all())
        ->toBe(collect(['فاتورة بيع', 'فاتورة مشتريات', 'دفعة'])->sort()->values()->all())
        ->and($report['totals']['amount'])->toBe('530.0000');
});

it('lists locked sessions with a large variance, by holder (E10.7)', function (): void {
    [$business, $owner, $cashier] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_cash_variances');

    // Variance −75.00 is in (|−75| ≥ 50); −10.00 is not.
    expect(frdRows($report))->toHaveCount(1)
        ->and(frdRows($report)[0]['variance'])->toBe('-75.0000')
        ->and(frdRows($report)[0]['holder'])->toBe($cashier->name)
        ->and($report['totals']['variance'])->toBe('-75.0000');

    // Raising the threshold to 100 empties the report.
    $business->settings->update(['fraud_cash_variance_amount' => '100.0000']);
    $report = frdJson($business, $owner, 'fraud_cash_variances');
    expect(frdRows($report))->toHaveCount(0);
});

it('links duplicate references to the existing report instead of duplicating it (E10.7)', function (): void {
    [$business, $owner] = frdSetup();

    actingAs($owner);
    getJson("/businesses/{$business->getKey()}/reports/fraud_duplicate_references")
        ->assertRedirect("/businesses/{$business->getKey()}/reports/duplicate_reference_warnings");
});

it('lists backdated postings after a locked close, and refuses them for non-owners (E10.7)', function (): void {
    [$business, $owner, $cashier] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_reversals_after_close');

    // Exactly the owner's override (the cashier's attempt was
    // refused and wrote no audit row).
    expect(frdRows($report))->toHaveCount(1)
        ->and(frdRows($report)[0]['name'])->toBe('2026-12-03')
        ->and(frdRows($report)[0]['user'])->toBe($owner->name);
});

it('lists cashbox movements outside any session window (E10.7)', function (): void {
    [$business, $owner] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_outside_session');

    // 19:30 and 06:00 are outside both sessions — and so is
    // the noon cash sale: the sessions open at 13:00 and
    // 15:00, so no session covered noon. The session in/out
    // movements and the approval adjustments are inside their
    // sessions. Bank movements never appear.
    expect(frdRows($report))->toHaveCount(3)
        ->and(collect(frdRows($report))->pluck('amount')->sort()->values()->all())
        ->toBe(['-15.0000', '25.0000', '80.0000']);
});

it('lists manual stock adjustments, not system receipts (E10.7)', function (): void {
    [$business, $owner, $cashier, , $manager] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_manual_stock_adjustments');

    expect(frdRows($report))->toHaveCount(2)
        ->and(collect(frdRows($report))->pluck('user')->sort()->values()->all())
        ->toBe(collect([$cashier->name, $manager->name])->sort()->values()->all());
});

it('lists price and cost edits from all three sources, profit-gated (E10.7)', function (): void {
    [$business, $owner, $cashier] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_price_cost_edits');

    // Price history (10 → 12), cost adjustment (6 → 7),
    // supplier price update (no old/new values recorded).
    expect(frdRows($report))->toHaveCount(3)
        ->and(collect(frdRows($report))->pluck('source')->sort()->values()->all())
        ->toBe(['تعديل متوسط التكلفة', 'سعر قائمة', 'سعر مورد']);

    $priceRow = collect(frdRows($report))->firstWhere('source', 'سعر قائمة');
    expect($priceRow['old_value'])->toBe('10.0000')
        ->and($priceRow['new_value'])->toBe('12.0000');

    actingAs($cashier);
    getJson("/businesses/{$business->getKey()}/reports/fraud_price_cost_edits?from=2026-12-01&to=2026-12-03")->assertForbidden();
});

it('lists archived and merged products from the audit log (E10.7)', function (): void {
    [$business, $owner] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_archived_products');

    expect(frdRows($report))->toHaveCount(1)
        ->and(frdRows($report)[0]['action'])->toBe('أرشفة')
        ->and(frdRows($report)[0]['user'])->toBe($owner->name);
});

it('lists failed logins only for accounts belonging to this business (E10.7)', function (): void {
    [$business, $owner, $cashier] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_failed_logins');

    // The cashier's failed + locked rows; the unknown-email
    // row is excluded (it cannot be attributed to a tenant).
    expect(frdRows($report))->toHaveCount(2)
        ->and(collect(frdRows($report))->pluck('email')->unique()->all())->toBe([$cashier->email])
        ->and(collect(frdRows($report))->pluck('event')->sort()->values()->all())->toBe(['فشل', 'قفل مؤقت']);
});

it('scores users by weighted exceptions, informational only (E10.7)', function (): void {
    [$business, $owner, $cashier, , $manager] = frdSetup();

    $report = frdJson($business, $owner, 'fraud_suspicion_scores');

    // Cashier: overrides 2×2 + discounts 2×2 + below-cost 3
    // + return 2 + after-hours 1 + variance 2 +
    // outside-session 2 + adjustment 1 + logins 2×2 = 23
    // (12 events — the cancellation was the manager's, not
    // the cashier's; the 07:30 invoice is the cashier's
    // because frdCashSale drafts as the acting user).
    // Owner: cancel 3 + after-hours 2×1 + backdated 3 +
    // outside-session 2×2 + price-edits 3×1 + archived 1 =
    // 16 (10 events). Manager: cancel 3 + one manual
    // adjustment 1 = 4 (2 events).
    $byUser = collect(frdRows($report))->keyBy('user')->all();
    expect($byUser)->toHaveCount(3)
        ->and($byUser[$cashier->name]['score'])->toBe('23')
        ->and($byUser[$cashier->name]['total_events'])->toBe('12')
        ->and($byUser[$owner->name]['score'])->toBe('16')
        ->and($byUser[$owner->name]['total_events'])->toBe('10')
        ->and($byUser[$manager->name]['score'])->toBe('4')
        ->and($byUser[$manager->name]['total_events'])->toBe('2')
        ->and((string) $report['note'])->toContain('استرشادية فقط');

    // The cashier (no sales.view_profit) sees the same score
    // MINUS the below-cost component: 23 − 3 = 20.
    $cashierReport = frdJson($business, $cashier, 'fraud_suspicion_scores');
    $cashierByUser = collect(frdRows($cashierReport))->keyBy('user')->all();
    expect($cashierByUser[$cashier->name]['score'])->toBe('20')
        ->and($cashierByUser[$cashier->name]['count_below_cost'])->toBe('0')
        ->and((string) $cashierReport['note'])->toContain('بدون صلاحية عرض الربح');
});

it('lists the library with the fraud group, voided lines greyed, and enforces access', function (): void {
    [$business, $owner, $cashier] = frdSetup();

    actingAs($owner);
    /** @var list<array<string, mixed>> $index */
    $index = getJson("/businesses/{$business->getKey()}/reports")->assertOk()->json('reports');
    expect($index)->toHaveCount(81) // Phase 20: +13 by-user attribution reports
        ->and(collect($index)->where('kind', 'unavailable')->pluck('id')->sort()->values()->all())
        ->toBe(['delivery_performance', 'fraud_voided_lines', 'promotion_usage'])
        ->and(collect($index)->where('group', 'anti_fraud')->pluck('id')->sort()->values()->all())
        ->toBe([
            'fraud_after_hours', 'fraud_archived_products', 'fraud_below_cost_sales',
            'fraud_cancelled_invoices', 'fraud_cash_variances', 'fraud_discounts_by_cashier',
            'fraud_duplicate_references', 'fraud_failed_logins', 'fraud_manual_stock_adjustments',
            'fraud_outside_session', 'fraud_price_cost_edits', 'fraud_price_overrides',
            'fraud_returns_without_invoice', 'fraud_reversals_after_close',
            'fraud_suspicion_scores', 'fraud_voided_lines',
        ]);

    // The cashier sees everything except the 6 profit-gated
    // reports (4 pre-existing + below-cost + price/cost edits).
    actingAs($cashier);
    /** @var list<array<string, mixed>> $cashierIndex */
    $cashierIndex = getJson("/businesses/{$business->getKey()}/reports")->assertOk()->json('reports');
    expect($cashierIndex)->toHaveCount(63); // Phase 20: +12 non-profit by-user reports

    // Voided lines have no data source: show returns 404.
    actingAs($owner);
    getJson("/businesses/{$business->getKey()}/reports/fraud_voided_lines?from=2026-12-01&to=2026-12-03")->assertNotFound();
});

/**
 * The F10.6 loud fixture. Order matters: all sales post
 * before any backdating (the F8.6 overdue rule refuses a
 * checkout once the customer has an overdue invoice), the
 * purchase posts after the sales (its receipt changes P1's
 * average cost, and the sales' cost_snapshot is fixed at
 * checkout), and the cash sessions + day-close lock come
 * LAST (the locked day refuses backdated postings).
 *
 * Fraud rows the fixture produces (period Dec 1–3):
 * - 2 cancelled invoices (cashier's sale cancelled by the
 *   manager + owner's sale cancelled by the owner);
 * - 2 high discounts (25% + 50%, both cashier, both owner-
 *   approved — the approval also creates the 2 price-override
 *   rows) and 1 low discount (4%, cashier);
 * - 1 below-cost line (50%: net 5.00 < cost 6.00, loss 1.00);
 * - 1 return without invoice (cashier) + 1 linked return;
 * - 3 after-hours documents (07:30 invoice, 23:15 payment,
 *   23:30 purchase);
 * - 2 locked sessions (variance −75 cashier, −10 cashier);
 * - 1 backdated override (owner) + 1 refused attempt (cashier);
 * - 3 outside-session movements (19:30 cashier, 06:00 owner,
 *   + the noon cash sale — no session covered noon);
 * - 2 manual adjustments (cashier out, manager in);
 * - 3 price/cost edits (price 10→12, cost 6→7, supplier price);
 * - 1 archived product (owner);
 * - 3 failed-login audit rows (2 attributable to the cashier,
 *   1 unknown email).
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User}
 */
function frdSetup(): array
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
        'name' => 'عميل الاحتيال',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);
    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'payment_terms_days' => 5,
    ]);

    // Two cancelled invoices: the cashier's sale cancelled by
    // the manager (the cashier template has no
    // sales.cancel_invoice — only owner/manager do), then the
    // owner's own sale cancelled by the owner.
    $cancelCashier = frdCreditSale($business, $warehouse, $customer, $p1, $piece, $cashier, '10');
    actingAs($manager);
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$cancelCashier->getKey()}/cancel", [
        'cancel_reason' => 'ألغاها العميل',
    ])->assertOk();
    $cancelOwner = frdCreditSale($business, $warehouse, $customer, $p1, $piece, $owner, '10');
    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$cancelOwner->getKey()}/cancel", [
        'cancel_reason' => 'خطأ في الفاتورة',
    ])->assertOk();

    // The discount sales (cashier, owner-approved inline):
    // 25% → net 7.50 ≥ cost 6.00 (discount only);
    // 50% → net 5.00 < cost 6.00 (discount AND below cost).
    frdDiscountSale($business, $warehouse, $customer, $p1, $piece, $cashier, $owner, '25');
    frdDiscountSale($business, $warehouse, $customer, $p1, $piece, $cashier, $owner, '50');
    // 4% is inside the cashier's own 5% limit (no approval)
    // and below the 20% fraud threshold.
    frdDiscountSale($business, $warehouse, $customer, $p1, $piece, $cashier, null, '4');

    // A cash sale, created at noon, backdated to 07:30 Cairo.
    $cashSale = frdCashSale($business, $owner, $warehouse, $customer, $p1, $piece, $cashbox, '8');
    SalesInvoice::query()->whereKey($cashSale->getKey())->update(['created_at' => CarbonImmutable::parse('2026-12-03 07:30:00', 'Africa/Cairo')->setTimezone('UTC')]);

    // A plain noon credit sale (control: no fraud row).
    frdCreditSale($business, $warehouse, $customer, $p1, $piece, $owner, '1');

    // An after-hours receipt (23:15) and purchase (23:30).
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
        'external_reference' => 'FRD-AH-1',
    ]], [], 'frd-advance-1', $owner);
    $payment = Payment::query()->latest('id')->firstOrFail();
    Payment::query()->whereKey($payment->getKey())->update(['created_at' => CarbonImmutable::parse('2026-12-03 23:15:00', 'Africa/Cairo')->setTimezone('UTC')]);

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
    $purchase = app(PostPurchaseInvoiceAction::class)($business, $purchase->fresh(), 'frd-purchase-1', $owner);
    PurchaseInvoice::query()->whereKey($purchase->getKey())->update(['created_at' => CarbonImmutable::parse('2026-12-03 23:30:00', 'Africa/Cairo')->setTimezone('UTC')]);

    // One linked return (control) + one return with no invoice.
    $normalInvoice = SalesInvoice::query()
        ->where('business_id', $business->getKey())
        ->where('status', SalesInvoice::STATUS_POSTED)
        ->latest('id')
        ->firstOrFail();
    SalesReturn::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'sales_invoice_id' => (int) $normalInvoice->getKey(),
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'document_number' => 'SRT-FRD-1',
        'status' => SalesReturn::STATUS_POSTED,
        'return_type' => SalesReturn::TYPE_LINKED,
        'total_amount' => '10.0000',
        'reason' => 'عيب مصنع',
        'created_by' => (int) $owner->getKey(),
    ]);
    SalesReturn::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'sales_invoice_id' => null,
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'document_number' => 'SRT-FRD-2',
        'status' => SalesReturn::STATUS_POSTED,
        'return_type' => SalesReturn::TYPE_NO_INVOICE,
        'total_amount' => '5.0000',
        'reason' => 'إرجاع بدون فاتورة',
        'created_by' => (int) $cashier->getKey(),
    ]);

    // Cash session 1: ledger at open is 1000 + 80 (cash sale)
    // = 1080.00; +114 in, −50 out → expected 1144.00;
    // counted 1069.00 → variance −75.00. The clock is advanced
    // past the noon sales so the cash sale (noon) falls
    // OUTSIDE both session windows — the window is inclusive
    // of opened_at, so a noon session would count it twice
    // (once in the float, once in the window).
    CarbonImmutable::setTestNow('2026-12-03 13:00:00');
    $session1 = frdOpenSession($business, $cashier, $cashbox, '1080.0000');
    CarbonImmutable::setTestNow('2026-12-03 13:30:00');
    frdMove($business, $owner, $cashbox, 'in', '114.0000');
    frdMove($business, $owner, $cashbox, 'out', '50.0000', 'expense_payout');
    CarbonImmutable::setTestNow('2026-12-03 14:00:00');
    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$session1}/close", [
        'counted_closing' => '1069.0000',
    ])->assertRedirect();
    actingAs($accountant);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$session1}/review", [
        'decision' => 'approve',
        'reason' => 'فرق عدّ — خسارة نشاط',
    ])->assertRedirect();
    expect(CashSession::query()->findOrFail($session1)->status)->toBe(CashSession::STATUS_LOCKED);

    // Session 2: float 1069.00 (the ledger after session 1's
    // approved adjustment), counted 1059.00 → variance −10.00.
    // Its window (15:00–16:00) holds no movements at all.
    CarbonImmutable::setTestNow('2026-12-03 15:00:00');
    $session2 = frdOpenSession($business, $cashier, $cashbox, '1069.0000');
    CarbonImmutable::setTestNow('2026-12-03 16:00:00');
    actingAs($cashier);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$session2}/close", [
        'counted_closing' => '1059.0000',
    ])->assertRedirect();
    actingAs($accountant);
    post("/businesses/{$business->getKey()}/cash-accounts/{$cashbox->getKey()}/sessions/{$session2}/review", [
        'decision' => 'approve',
        'reason' => 'فرق عدّ صغير',
    ])->assertRedirect();
    expect(CashSession::query()->findOrFail($session2)->status)->toBe(CashSession::STATUS_LOCKED);

    // Outside-session movements: 19:30 (cashier) and 06:00
    // (owner) — both outside the two noon sessions.
    app(RecordCashMovementAction::class)($business, $cashbox, 'in', '25.0000', 'EGP', 'other_income', 'test', '1', 'FRD-OUT-1', ['transaction_at' => CarbonImmutable::parse('2026-12-03 19:30:00', 'Africa/Cairo')->setTimezone('UTC')], $cashier);
    app(RecordCashMovementAction::class)($business, $cashbox, 'out', '15.0000', 'EGP', 'other_income', 'test', '2', 'FRD-OUT-2', ['transaction_at' => CarbonImmutable::parse('2026-12-03 06:00:00', 'Africa/Cairo')->setTimezone('UTC')], $owner);

    // Manual stock adjustments (cashier out, manager in).
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p1->getKey(),
        'movement_type' => StockMovement::TYPE_ADJUSTMENT_OUT,
        'source_type' => 'adjustment',
        'source_number' => 'ADJ-FRD-1',
        'unit_quantity' => '-2.000',
        'unit_cost' => '6.0000',
    ], $cashier);
    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p1->getKey(),
        'movement_type' => StockMovement::TYPE_ADJUSTMENT_IN,
        'source_type' => 'adjustment',
        'source_number' => 'ADJ-FRD-2',
        'unit_quantity' => '5.000',
        'unit_cost' => '6.0000',
    ], $manager);

    // Price history: 10.00 → 12.00 (owner).
    app(SetProductPriceAction::class)($p1, [
        'unit_id' => (int) $piece->getKey(),
        'price_list_id' => (int) $retail->getKey(),
        'price' => '12.0000',
        'reason' => 'زيادة سعر',
    ], $owner);

    // Cost adjustment: average cost 6.00 → 7.00 (owner).
    app(SetStockCostAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p1->getKey(),
        'new_average_cost' => '7.0000',
        'notes' => 'تصحيح متوسط',
    ], $owner);

    // Supplier price: created at 8.00, updated to 9.00 (owner).
    actingAs($owner);
    post("/businesses/{$business->getKey()}/products/{$p1->getKey()}/supplier-prices", [
        'supplier_id' => (int) $supplier->getKey(),
        'price' => '8.0000',
        'currency' => 'EGP',
    ])->assertRedirect();
    $quoteId = (int) SupplierPrice::query()->latest('id')->value('id');
    put("/businesses/{$business->getKey()}/products/{$p1->getKey()}/supplier-prices/{$quoteId}", [
        'supplier_id' => (int) $supplier->getKey(),
        'price' => '9.0000',
        'currency' => 'EGP',
    ])->assertRedirect();

    // Archive a second product (owner).
    $p2 = createProduct(['business_id' => $business->getKey()]);
    actingAs($owner);
    post("/businesses/{$business->getKey()}/products/{$p2->getKey()}/archive", [])->assertRedirect();

    // Day-close Dec 3: lock, then a backdated posting.
    actingAs($owner);
    $closeResponse = postJson("/businesses/{$business->getKey()}/day-closes", ['date' => '2026-12-03']);
    $closeResponse->assertCreated();
    $closeId = (int) $closeResponse->json('close.id');
    postJson("/businesses/{$business->getKey()}/day-closes/{$closeId}/lock", [])->assertOk();
    expect(DayClose::query()->findOrFail($closeId)->status)->toBe(DayClose::STATUS_LOCKED);

    // The cashier's backdated movement is refused…
    $lockedDay = CarbonImmutable::parse('2026-12-03 10:00:00', 'Africa/Cairo');
    expect(fn () => app(RecordCashMovementAction::class)($business, $cashbox, 'in', '10.0000', 'EGP', 'other_income', 'test', '3', 'FRD-BD-1', ['transaction_at' => $lockedDay], $cashier))
        ->toThrow(ValidationException::class);

    // …while the owner's backdated journal is allowed and audited.
    $cashboxGl = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1110')->firstOrFail();
    $receivablesGl = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '1210')->firstOrFail();
    app(PostingService::class)->post(
        $business, 'test', 9001, 'TEST-9001', 'EGP', '1', $lockedDay,
        [
            ['gl_account_id' => (int) $cashboxGl->getKey(), 'debit' => '10.0000', 'credit' => '0.0000'],
            ['gl_account_id' => (int) $receivablesGl->getKey(), 'debit' => '0.0000', 'credit' => '10.0000'],
        ],
        null, $owner,
    );

    // Failed logins: two attributable to the cashier, one to
    // an unknown email (excluded from the report). The
    // LoginAction path itself is covered by the auth tests;
    // here only the rows matter.
    AuditLog::create([
        'business_id' => null,
        'user_id' => null,
        'auditable_type' => User::class,
        'auditable_id' => (int) $cashier->getKey(),
        'action' => 'auth.login_failed',
        'changes' => ['email' => ['old' => null, 'new' => $cashier->email]],
        'ip_address' => '127.0.0.1',
    ]);
    AuditLog::create([
        'business_id' => null,
        'user_id' => null,
        'auditable_type' => User::class,
        'auditable_id' => (int) $cashier->getKey(),
        'action' => 'auth.login_locked',
        'changes' => ['email' => ['old' => null, 'new' => $cashier->email]],
        'ip_address' => '127.0.0.1',
    ]);
    AuditLog::create([
        'business_id' => null,
        'user_id' => null,
        'auditable_type' => null,
        'auditable_id' => null,
        'action' => 'auth.login_failed',
        'changes' => ['email' => ['old' => null, 'new' => 'nobody@example.com']],
        'ip_address' => '127.0.0.1',
    ]);

    return [$business, $owner, $cashier, $accountant, $manager];
}

/** A credit sale of $quantity pieces by $actor (no receipt). */
function frdCreditSale(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, User $actor, string $quantity): SalesInvoice
{
    actingAs($actor);

    $invoiceId = frdDraft($business, $warehouse, $customer, $product, $piece, $quantity);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A discounted credit sale of one piece by $actor; $approver (owner) approves over-limit discounts inline. */
function frdDiscountSale(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, User $actor, ?User $approver, string $discountPercent): SalesInvoice
{
    actingAs($actor);

    $payload = [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'branch_id' => (int) $warehouse->branch_id,
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
            'discount_percent' => $discountPercent,
        ]],
    ];

    if ($approver !== null) {
        $payload['approval'] = [
            'approver_email' => $approver->email,
            'approver_password' => 'password',
            'reason' => 'عميل مهم — اعتماد خصم',
        ];
    }

    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", $payload);
    $response->assertCreated();
    $invoiceId = (int) $response->json('invoice.id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A cash sale of $quantity pieces, paid into the cashbox. */
function frdCashSale(Business $business, User $owner, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, CashAccount $cashbox, string $quantity): SalesInvoice
{
    $invoiceId = frdDraft($business, $warehouse, $customer, $product, $piece, $quantity);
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

function frdDraft(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity): int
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

/** Opens a cash session as $user; returns its id. */
function frdOpenSession(Business $business, User $user, CashAccount $account, string $float): int
{
    actingAs($user);

    $response = post("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/sessions", [
        'float_amount' => $float,
    ]);
    $response->assertRedirect();

    return (int) CashSession::query()->latest('id')->firstOrFail()->getKey();
}

/** Records a manual movement on $account as $owner. */
function frdMove(Business $business, User $owner, CashAccount $account, string $direction, string $amount, string $type = 'customer_collection'): void
{
    app(RecordCashMovementAction::class)(
        $business, $account, $direction, $amount, 'EGP', $type, 'manual', '1', 'M-1', [], $owner
    );
}
