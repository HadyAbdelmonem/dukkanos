<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Mail\OwnerDigestMail;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\DigestBuilder;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse as InventoryWarehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function (): void {
    // Fixture day: Tue 2026-12-02. Drafts created under this
    // test-now carry created_at on Dec 2 (Cairo), so they fall
    // inside the Dec 2 period the badge checks.
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

test('report page carries the estimate badge data when a draft exists in the period, and none when clean', function (): void {
    [$business, $owner] = estBusiness();
    actingAs($owner);

    // Clean period: no drafts at all.
    $clean = getJson("/businesses/{$business->getKey()}/reports/trial_balance?from=2026-12-02&to=2026-12-02")
        ->assertOk()
        ->json('estimates');
    expect($clean['total'])->toBe(0);

    estDraftInvoice($business);

    $flagged = getJson("/businesses/{$business->getKey()}/reports/trial_balance?from=2026-12-02&to=2026-12-02")
        ->assertOk()
        ->json('estimates');
    expect($flagged['total'])->toBe(1)
        ->and($flagged['by_type']['sales_invoice'])->toBe(1);

    // The Inertia page receives the same prop the badge reads.
    get("/businesses/{$business->getKey()}/reports/trial_balance?from=2026-12-02&to=2026-12-02")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('estimates.total', 1));
});

test('drafts are counted across all four types, and a draft outside the period does not count', function (): void {
    [$business, $owner, $branch, $warehouse, $customer, $supplier] = estBusiness();
    actingAs($owner);

    estDraftInvoice($business);
    PurchaseInvoice::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'document_number' => 'PIN-0001',
        'status' => PurchaseInvoice::STATUS_DRAFT,
    ]);
    SalesReturn::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'document_number' => 'SRT-0001',
        'status' => SalesReturn::STATUS_DRAFT,
    ]);
    PurchaseReturn::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'document_number' => 'PRT-0001',
        'status' => PurchaseReturn::STATUS_DRAFT,
    ]);
    // A draft created on Dec 1 belongs to Dec 1, not Dec 2.
    SalesInvoice::factory()->create([
        'business_id' => $business->getKey(),
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'document_number' => 'INV-OLD',
        'status' => SalesInvoice::STATUS_DRAFT,
        'created_at' => '2026-12-01 10:00:00',
    ]);

    $estimates = getJson("/businesses/{$business->getKey()}/reports/trial_balance?from=2026-12-02&to=2026-12-02")
        ->assertOk()
        ->json('estimates');

    expect($estimates['total'])->toBe(4)
        ->and($estimates['by_type'])->toBe([
            'sales_invoice' => 1,
            'purchase_invoice' => 1,
            'sales_return' => 1,
            'purchase_return' => 1,
        ]);
});

test('branch filter scopes the badge: a draft in another branch does not trigger it', function (): void {
    [$business, $owner, $branch] = estBusiness();
    $otherBranch = createBranch(['business_id' => $business->getKey()]);
    actingAs($owner);

    estDraftInvoice($business, (int) $branch->getKey());

    $same = getJson("/businesses/{$business->getKey()}/reports/trial_balance?from=2026-12-02&to=2026-12-02&branch_id={$branch->getKey()}")
        ->assertOk()
        ->json('estimates');
    expect($same['total'])->toBe(1);

    $other = getJson("/businesses/{$business->getKey()}/reports/trial_balance?from=2026-12-02&to=2026-12-02&branch_id={$otherBranch->getKey()}")
        ->assertOk()
        ->json('estimates');
    expect($other['total'])->toBe(0);
});

test('dashboard carries the estimate data when a draft exists in its period', function (): void {
    [$business, $owner] = estBusiness();
    actingAs($owner);

    $clean = getJson("/businesses/{$business->getKey()}/dashboard?from=2026-12-02&to=2026-12-02")
        ->assertOk()
        ->json('estimates');
    expect($clean['total'])->toBe(0);

    estDraftInvoice($business);

    $flagged = getJson("/businesses/{$business->getKey()}/dashboard?from=2026-12-02&to=2026-12-02")
        ->assertOk()
        ->json('estimates');
    expect($flagged['total'])->toBe(1);
});

test('point-in-time reports carry no badge even with drafts in the period', function (): void {
    [$business, $owner] = estBusiness();
    actingAs($owner);

    estDraftInvoice($business);

    // supplier_aging is a snapshot: a draft creates no
    // receivable until it posts, so the figure is exact.
    $estimates = getJson("/businesses/{$business->getKey()}/reports/supplier_aging?from=2026-12-02&to=2026-12-02")
        ->assertOk()
        ->json('estimates');
    expect($estimates['total'])->toBe(0);
});

test('reconciliation center still flags current-only rows, and the suggested list page loads', function (): void {
    [$business, $owner] = estBusiness();
    actingAs($owner);

    /** @var list<array{key: string, current_only: bool}> $rows */
    $rows = getJson("/businesses/{$business->getKey()}/accounting/reconciliation?as_of=2026-12-02")
        ->assertOk()
        ->json('rows');

    $byKey = collect($rows)->keyBy('key');
    expect($byKey['inventory']['current_only'])->toBeTrue()
        ->and($byKey['cheques_received']['current_only'])->toBeTrue()
        ->and($byKey['receivables']['current_only'])->toBeFalse();

    // The suggested-purchase badge is static (live-computed
    // quantities) — the page itself must simply render.
    get("/businesses/{$business->getKey()}/purchasing/suggested")->assertOk();
});

test('digest payload freezes the estimate flag, and the mailed copy shows it only when set', function (): void {
    [$business, $owner] = estBusiness();

    $clean = app(DigestBuilder::class)->build($business, $owner, '2026-12-02', '2026-12-02', 'daily');
    expect($clean['payload']['has_estimates'])->toBeFalse();

    $mailClean = (new OwnerDigestMail('subject', $clean['payload'], 'text'))->render();
    expect($mailClean)->not->toContain('تقدير');

    estDraftInvoice($business);

    $flagged = app(DigestBuilder::class)->build($business, $owner, '2026-12-02', '2026-12-02', 'daily');
    expect($flagged['payload']['has_estimates'])->toBeTrue();

    $mailFlagged = (new OwnerDigestMail('subject', $flagged['payload'], 'text'))->render();
    expect($mailFlagged)->toContain('تقدير');
});

test('cashier gets no estimate data: the report endpoint stays forbidden without reports.view', function (): void {
    [$business, $owner] = estBusiness();
    $cashier = addMemberWithRole(
        User::factory()->create(),
        $business,
        'cashier',
    )->user;
    actingAs($cashier);

    getJson("/businesses/{$business->getKey()}/reports/trial_balance?from=2026-12-02&to=2026-12-02")
        ->assertForbidden();
});

/**
 * Business + owner + chart + mappings + 2026 periods + one
 * branch, warehouse, customer and supplier. Returns the
 * business, owner, branch, warehouse, customer, supplier.
 *
 * @return array{0: Business, 1: User, 2: Branch, 3: InventoryWarehouse, 4: Customer, 5: Supplier}
 */
function estBusiness(): array
{
    [$product, $piece] = conversionProduct();
    /** @var Business $business */
    $business = $product->business;
    /** @var User $owner */
    $owner = auth()->user();

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = InventoryWarehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    return [$business, $owner, $branch, $warehouse, $customer, $supplier];
}

function estDraftInvoice(Business $business, ?int $branchId = null): SalesInvoice
{
    return SalesInvoice::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branchId,
        'customer_id' => Customer::query()->where('business_id', $business->getKey())->firstOrFail()->getKey(),
        'document_number' => 'INV-DRAFT-'.random_int(1000, 9999),
        'status' => SalesInvoice::STATUS_DRAFT,
    ]);
}
