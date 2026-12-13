<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Services\ReportService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Shared\Attribution\AttributionPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

/**
 * Phase 20 (F20.1–F20.9, E20.1–E20.7): document attribution.
 * Creator A drafts, poster B posts, collector C receives the
 * money — three different people, one block, screen/audit/report
 * agreeing, print showing none of them.
 *
 * @return array{0: Business, 1: User, 2: User, 3: User, 4: User, 5: Warehouse, 6: Customer, 7: Product, 8: Unit}
 */
function attr20Business(): array
{
    [$product, $piece] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();
    $owner->forceFill(['name' => 'المالك صاحب المحل'])->save();

    $product->update(['tax_class' => 'exempt']);
    $retail = PriceList::query()->where('business_id', $business->getKey())->where('name', 'Retail')->firstOrFail();
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, (int) now()->format('Y'), $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey()]);

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

    app(SeedDefaultPaymentMethodsAction::class)($business);
    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل الإسناد',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 30,
    ]);

    $creator = createUser(['name' => 'أحمد المنشئ']);
    addMemberWithRole($creator, $business, RoleTemplates::TEMPLATE_CASHIER);
    $poster = createUser(['name' => 'باسم المرحل']);
    addMemberWithRole($poster, $business, RoleTemplates::TEMPLATE_MANAGER);
    $collector = createUser(['name' => 'جمال المحصل']);
    addMemberWithRole($collector, $business, RoleTemplates::TEMPLATE_CASHIER);

    return [$business, $owner, $creator, $poster, $collector, $warehouse, $customer, $product, $piece];
}

/** @param array<string, mixed> $extra */
function attr20Draft(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, array $extra = []): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", array_merge([
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'payment_type' => 'credit',
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ], $extra));
    $response->assertCreated();

    return (int) $response->json('invoice.id');
}

it('records creator, poster and collector as three people and shows them in one block (E20.1, E20.4)', function () {
    [$business, $owner, $creator, $poster, $collector, $warehouse, $customer, $product, $piece] = attr20Business();

    actingAs($creator);
    $invoiceId = attr20Draft($business, $warehouse, $customer, $product, $piece, ['salesperson_id' => (int) $owner->getKey()]);

    $draft = SalesInvoice::query()->findOrFail($invoiceId);
    expect((int) $draft->created_by)->toBe((int) $creator->getKey())
        ->and($draft->posted_by)->toBeNull();

    actingAs($poster);
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/post", [
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(302);

    $invoice = SalesInvoice::query()->findOrFail($invoiceId);
    expect((int) $invoice->created_by)->toBe((int) $creator->getKey())
        ->and((int) $invoice->posted_by)->toBe((int) $poster->getKey())
        ->and($invoice->posted_at)->not->toBeNull()
        ->and($invoice->posted_by_backfilled_at)->toBeNull();

    // Collector C receives the money: payment creator = poster =
    // confirmer (approved_by), stamped at recording.
    actingAs($collector);
    $payment = app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => '100.0000',
    ], [[
        'payment_method_id' => (int) PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->value('id'),
        'cash_account_id' => (int) CashAccount::query()->where('business_id', $business->getKey())->where('type', CashAccount::TYPE_CASHBOX)->value('id'),
        'amount' => '100.0000',
    ]], [[
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => '100.0000',
    ]], 'att-collect-'.$invoice->getKey(), $collector);

    expect((int) $payment->created_by)->toBe((int) $collector->getKey())
        ->and((int) $payment->posted_by)->toBe((int) $collector->getKey())
        ->and((int) $payment->approved_by)->toBe((int) $collector->getKey())
        ->and($payment->approved_at)->not->toBeNull();

    $movement = CashAccountMovement::query()->where('source_type', 'payment')->where('source_id', (string) $payment->getKey())->firstOrFail();
    expect((int) $movement->created_by)->toBe((int) $collector->getKey())
        ->and((int) $movement->posted_by)->toBe((int) $collector->getKey())
        ->and((int) $movement->approved_by)->toBe((int) $collector->getKey());

    // Screen: one block, three names, roles and timestamps.
    actingAs($owner);
    get("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Business/Sales/SalesInvoiceShow')
            ->where('attribution.0.key', 'created_by')
            ->where('attribution.0.user.name', 'أحمد المنشئ')
            ->where('attribution.1.key', 'posted_by')
            ->where('attribution.1.user.name', 'باسم المرحل')
            ->where('attribution.1.backfilled', false)
            ->where('attribution.2.key', 'collected_by')
            ->where('attribution.2.user.name', 'جمال المحصل')
            ->where('attribution.2.document_number', $payment->document_number));

    // Audit log agrees: posting entry actor + payload poster = B.
    $audit = AuditLog::query()
        ->where('business_id', $business->getKey())
        ->where('action', 'sales.invoice_posted')
        ->where('auditable_id', $invoiceId)
        ->firstOrFail();
    expect((int) $audit->user_id)->toBe((int) $poster->getKey())
        ->and((int) $audit->changes['posted_by'])->toBe((int) $poster->getKey())
        ->and($audit->changes['status'])->toEqualCanonicalizing(['old' => 'draft', 'new' => 'posted']);

    // Audit document view: same block + timeline.
    get("/businesses/{$business->getKey()}/audit/{$audit->getKey()}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Business/Audit/Show')
            ->where('documentAttribution.0.user.name', 'أحمد المنشئ')
            ->where('documentAttribution.1.user.name', 'باسم المرحل')
            ->has('documentTimeline'));

    // Reports name their column and agree with the document list.
    $from = now()->subDay()->toDateString();
    $to = now()->addDay()->toDateString();
    $byCreator = app(ReportService::class)->run($business, 'sales_by_cashier', $from, $to, null, $owner);
    $byPoster = app(ReportService::class)->run($business, 'sales_by_poster', $from, $to, null, $owner);
    $receipts = app(ReportService::class)->run($business, 'receipts_by_cashier', $from, $to, null, $owner);

    expect($byCreator['rows'][0]['name'])->toBe('أحمد المنشئ')
        ->and($byCreator['columns'][0]['label'])->toContain('created_by')
        ->and($byCreator['note'])->toContain('created_by')
        ->and($byPoster['rows'][0]['name'])->toBe('باسم المرحل')
        ->and($byPoster['columns'][0]['label'])->toContain('posted_by')
        ->and($byPoster['note'])->toContain('posted_by')
        ->and($byCreator['totals']['net_sales'])->toBe($byPoster['totals']['net_sales'])
        ->and($byPoster['totals']['net_sales'])->toBe('100.0000')
        ->and($receipts['rows'][0]['name'])->toBe('جمال المحصل')
        ->and($receipts['note'])->toContain('cash_account_movements.created_by')
        ->and($receipts['totals']['collections'])->toBe('100.0000');
});

it('rejects forged attribution in any payload shape and stores only the signed-in user (E20.2)', function () {
    [$business, $owner, $creator, $poster, , $warehouse, $customer, $product, $piece] = attr20Business();

    actingAs($creator);
    foreach (['created_by', 'posted_by', 'confirmed_by', 'approved_by', 'postedBy', 'posted_by_id', 'cancelled_by'] as $field) {
        postJson("/businesses/{$business->getKey()}/sales/invoices", [
            'customer_id' => (int) $customer->getKey(),
            'warehouse_id' => (int) $warehouse->getKey(),
            'payment_type' => 'credit',
            $field => (int) $owner->getKey(),
            'lines' => [[
                'product_id' => (int) $product->getKey(),
                'unit_id' => (int) $piece->getKey(),
                'unit_quantity' => '1',
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors($field);
    }
    // Nested inside a line.
    postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
            'posted_by' => (int) $owner->getKey(),
        ]],
    ])->assertStatus(422);
    expect(SalesInvoice::query()->where('business_id', $business->getKey())->count())->toBe(0);

    $invoiceId = attr20Draft($business, $warehouse, $customer, $product, $piece);

    // Forged poster on the post endpoint: refused, still a draft.
    actingAs($poster);
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/post", [
        'idempotency_key' => (string) Str::uuid(),
        'posted_by' => (int) $owner->getKey(),
    ])->assertStatus(422);
    $invoice = SalesInvoice::query()->findOrFail($invoiceId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_DRAFT)
        ->and($invoice->posted_by)->toBeNull();

    // A user without post permission cannot post through the
    // endpoint either, and sets no poster.
    $warehouseUser = createUser(['name' => 'أمين المخزن']);
    addMemberWithRole($warehouseUser, $business, RoleTemplates::TEMPLATE_WAREHOUSE);
    actingAs($warehouseUser);
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/post", [
        'idempotency_key' => (string) Str::uuid(),
    ])->assertForbidden();
    expect(SalesInvoice::query()->findOrFail($invoiceId)->posted_by)->toBeNull();
});

it('rolls back status and posted_by together when posting fails (E20.3)', function () {
    [$business, , $creator, $poster, , $warehouse, $customer, $product, $piece] = attr20Business();

    actingAs($creator);
    $invoiceId = attr20Draft($business, $warehouse, $customer, $product, $piece);

    actingAs($poster);
    try {
        DB::transaction(function () use ($invoiceId): void {
            SalesInvoice::query()->findOrFail($invoiceId)
                ->update(['status' => SalesInvoice::STATUS_POSTED, 'posted_at' => now()]);
            throw new RuntimeException('injected failure after status change');
        });
    } catch (RuntimeException) {
    }

    $invoice = SalesInvoice::query()->findOrFail($invoiceId);
    expect($invoice->status)->toBe(SalesInvoice::STATUS_DRAFT)
        ->and($invoice->posted_by)->toBeNull()
        ->and($invoice->posted_at)->toBeNull();
});

it('backfills only effective documents, marks them inferred and audits once per business (E20.6)', function () {
    [$business, $owner, $creator] = attr20Business();

    $make = function (string $status, string $number) use ($business, $creator): SalesInvoice {
        $invoice = SalesInvoice::factory()->create([
            'business_id' => $business->getKey(),
            'customer_id' => Customer::factory()->create(['business_id' => $business->getKey()])->getKey(),
            'document_number' => $number,
            'status' => $status,
            'created_by' => $creator->getKey(),
        ]);
        $invoice->forceFill(['posted_by' => null, 'posted_by_backfilled_at' => null])->saveQuietly();

        return $invoice;
    };

    $posted = $make(SalesInvoice::STATUS_POSTED, 'INV-BF-1');
    $draft = $make(SalesInvoice::STATUS_DRAFT, 'INV-BF-2');
    $cancelled = $make(SalesInvoice::STATUS_CANCELLED, 'INV-BF-3');

    AuditLog::query()->where('action', 'attribution.backfilled')->delete();

    $migration = require database_path('migrations/2026_12_13_000005_document_attribution.php');
    $backfill = new ReflectionMethod($migration, 'backfill');
    $backfill->invoke($migration);

    expect((int) $posted->fresh()->posted_by)->toBe((int) $creator->getKey())
        ->and($posted->fresh()->posted_by_backfilled_at)->not->toBeNull()
        ->and($draft->fresh()->posted_by)->toBeNull()
        ->and($cancelled->fresh()->posted_by)->toBeNull();

    $audit = AuditLog::query()->where('action', 'attribution.backfilled')
        ->where('business_id', $business->getKey())->firstOrFail();
    expect($audit->changes['posted_by_backfilled']['sales_invoices'])->toBe(1);

    // Screen presenter flags the inference, never as observed.
    $entries = AttributionPresenter::for($posted->fresh(), $business);
    $posterEntry = collect($entries)->firstWhere('key', 'posted_by');
    expect($posterEntry['backfilled'])->toBeTrue()
        ->and($posterEntry['user']['name'])->toBe('أحمد المنشئ');
});

it('never prints attribution: print and receipt show the salesperson only (E20.7)', function () {
    [$business, $owner, $creator, $poster, $collector, $warehouse, $customer, $product, $piece] = attr20Business();

    actingAs($creator);
    $invoiceId = attr20Draft($business, $warehouse, $customer, $product, $piece, ['salesperson_id' => (int) $owner->getKey()]);
    actingAs($poster);
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/post", [
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(302);

    actingAs($owner);
    foreach (['print', 'receipt'] as $view) {
        $response = get("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/{$view}");
        $response->assertOk()
            ->assertDontSee('أحمد المنشئ')
            ->assertDontSee('باسم المرحل')
            ->assertDontSee('جمال المحصل')
            ->assertDontSee('attribution');
    }
});

it('stamps poster on quotation send, order confirm and adjustment approval transitions (E20.1)', function () {
    [$business, , $creator, $poster] = attr20Business();

    $quotation = Quotation::factory()->create([
        'business_id' => $business->getKey(),
        'customer_id' => Customer::factory()->create(['business_id' => $business->getKey()])->getKey(),
        'status' => Quotation::STATUS_DRAFT,
        'created_by' => $creator->getKey(),
    ]);
    $order = SalesOrder::factory()->create([
        'business_id' => $business->getKey(),
        'customer_id' => Customer::factory()->create(['business_id' => $business->getKey()])->getKey(),
        'status' => SalesOrder::STATUS_DRAFT,
        'created_by' => $creator->getKey(),
    ]);
    $adjustment = StockAdjustment::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => Warehouse::factory()->create(['business_id' => $business->getKey()])->getKey(),
        'product_id' => Product::factory()->create(['business_id' => $business->getKey()])->getKey(),
        'status' => StockAdjustment::STATUS_PENDING_APPROVAL,
        'created_by' => $creator->getKey(),
    ]);
    $adjustment->forceFill(['posted_by' => null])->saveQuietly();

    actingAs($poster);
    $quotation->update(['status' => Quotation::STATUS_SENT]);
    $order->update(['status' => SalesOrder::STATUS_CONFIRMED, 'confirmed_at' => now()]);
    $adjustment->update(['approved_by' => $poster->getKey(), 'status' => StockAdjustment::STATUS_POSTED]);

    expect((int) $quotation->fresh()->posted_by)->toBe((int) $poster->getKey())
        ->and((int) $order->fresh()->posted_by)->toBe((int) $poster->getKey())
        ->and((int) $adjustment->fresh()->posted_by)->toBe((int) $poster->getKey())
        ->and((int) $adjustment->fresh()->approved_by)->toBe((int) $poster->getKey())
        ->and($adjustment->fresh()->approved_at)->not->toBeNull();

    // A later transition does not overwrite the observed poster.
    actingAs($creator);
    $quotation->update(['status' => Quotation::STATUS_ACCEPTED, 'accepted_at' => now()]);
    expect((int) $quotation->fresh()->posted_by)->toBe((int) $poster->getKey());
});

it('runs the attribution consistency check read-only (F20.9)', function () {
    [$business, , $creator, $poster, , $warehouse, $customer, $product, $piece] = attr20Business();

    actingAs($creator);
    $invoiceId = attr20Draft($business, $warehouse, $customer, $product, $piece);
    actingAs($poster);
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/post", [
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(302);

    $exit = Artisan::call('attribution:check', ['--business' => $business->getKey()]);
    $output = Artisan::output();
    expect($exit)->toBe(0)
        ->and($output)->toContain('sales report agreement')
        ->and($output)->toContain('OK');
});
