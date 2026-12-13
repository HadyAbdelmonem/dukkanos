<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveRequest;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryValuationService;
use App\Modules\Inventory\Services\ItemCardService;
use App\Modules\Inventory\Services\StockReportService;
use App\Modules\Tax\Models\EinvoiceConnection;
use App\Modules\Tax\Models\EinvoiceSubmission;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

/**
 * A business with stock of one product in a visible warehouse
 * (10 @ 25) and a hidden one (7 @ 40), plus an applied count
 * variance in each. Returns [business, owner, visible, hidden, productId].
 *
 * @return array{0: Business, 1: User, 2: Warehouse, 3: Warehouse, 4: int}
 */
function wsgStockBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $visible = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name' => 'Visible Warehouse',
    ]);
    $hidden = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name' => 'Hidden Warehouse',
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $product = createProduct(['business_id' => $business->getKey(), 'minimum_stock' => '20.000']);
    $productId = (int) $product->getKey();

    app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $visible->getKey(), 'product_id' => $productId, 'quantity' => '10.000', 'unit_cost' => '25.0000'],
        ['warehouse_id' => (int) $hidden->getKey(), 'product_id' => $productId, 'quantity' => '7.000', 'unit_cost' => '40.0000'],
    ], $owner);

    foreach ([$visible, $hidden] as $warehouse) {
        $count = StockCount::query()->create([
            'business_id' => $business->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'count_number' => 'CNT-'.$warehouse->getKey(),
            'status' => StockCount::STATUS_APPLIED,
        ]);
        StockCountLine::query()->create([
            'stock_count_id' => $count->getKey(),
            'product_id' => $productId,
            'snapshot_quantity' => '10.000',
            'counted_quantity' => '12.000',
            'variance' => '2.000',
            'applied' => true,
        ]);
    }

    return [$business, $owner, $visible, $hidden, $productId];
}

it('scopes item card, stock reports and CSV exports to viewable warehouses when warehouse_id is omitted', function (): void {
    [$business, $owner, $visible, $hidden, $productId] = wsgStockBusiness();

    $scoped = createUser();
    addMemberWithRole($scoped, $business, RoleTemplates::TEMPLATE_WAREHOUSE, null, (int) $visible->getKey());
    actingAs($scoped);

    // Item card page: only the visible warehouse's row and totals.
    get("/businesses/{$business->getKey()}/inventory/item-card/{$productId}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Inventory/ItemCard')
            ->has('card.rows', 1)
            ->where('card.rows.0.warehouse_id', (int) $visible->getKey())
            ->where('card.final_balance', '10.000')
            ->where('card.final_valuation', '250.0000'));

    // Item card CSV: no hidden warehouse anywhere.
    $cardCsv = get("/businesses/{$business->getKey()}/inventory/item-card/{$productId}/export");
    $cardCsv->assertOk();
    expect($cardCsv->streamedContent())->toContain('Visible Warehouse')
        ->and(str_contains((string) $cardCsv->streamedContent(), 'Hidden Warehouse'))->toBeFalse();

    // Stock reports page: on-hand, low stock, valuation (rows and
    // total) and count variances are all visible-only.
    get("/businesses/{$business->getKey()}/inventory/reports")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Inventory/Reports')
            ->has('onHand', 1)
            ->where('onHand.0.warehouse_id', (int) $visible->getKey())
            ->has('lowStock', 1)
            ->where('lowStock.0.warehouse_id', (int) $visible->getKey())
            ->has('valuation.rows', 1)
            ->where('valuation.total', '250.0000')
            ->has('countVariances', 1)
            ->where('countVariances.0.warehouse', 'Visible Warehouse'));

    // On-hand CSV export: no hidden warehouse anywhere.
    $onHandCsv = get("/businesses/{$business->getKey()}/inventory/reports/on-hand/export");
    $onHandCsv->assertOk();
    expect($onHandCsv->streamedContent())->toContain('Visible Warehouse')
        ->and(str_contains((string) $onHandCsv->streamedContent(), 'Hidden Warehouse'))->toBeFalse();

    actingAs($owner);
});

it('scopes service rows and totals to an explicit warehouse id list, empty matching nothing', function (): void {
    [$business, , $visible, , $productId] = wsgStockBusiness();
    $visibleId = (int) $visible->getKey();

    $card = app(ItemCardService::class)->card($business, $productId, null, null, null, null, [$visibleId]);
    expect($card['rows'])->toHaveCount(1)
        ->and($card['final_balance'])->toBe('10.000')
        ->and($card['final_valuation'])->toBe('250.0000');

    // A lone selected warehouse also scopes the final totals.
    $selected = app(ItemCardService::class)->card($business, $productId, $visibleId);
    expect($selected['final_balance'])->toBe('10.000')
        ->and($selected['final_valuation'])->toBe('250.0000');

    $reports = app(StockReportService::class);
    expect($reports->onHand($business, null, [$visibleId]))->toHaveCount(1)
        ->and($reports->lowStock($business, null, [$visibleId]))->toHaveCount(1)
        ->and($reports->countVariances($business, null, [$visibleId]))->toHaveCount(1)
        ->and($reports->onHand($business, null, []))->toBe([])
        ->and($reports->countVariances($business, null, []))->toBe([]);

    $valuation = app(InventoryValuationService::class)->valuation($business, null, [$visibleId]);
    expect($valuation['rows'])->toHaveCount(1)
        ->and($valuation['total'])->toBe('250.0000')
        ->and(app(InventoryValuationService::class)->valuation($business, null, []))
        ->toBe(['rows' => [], 'total' => '0.0000']);
});

/** @return array{0: Business, 1: EinvoiceSubmission} */
function wsgSubmission(string $status, string $uuid): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    EinvoiceConnection::query()->create([
        'business_id' => $business->getKey(),
        'environment' => 'sandbox',
        'client_id' => 'test-client',
        'client_secret' => 'test-secret',
        'seller_tin' => '987654321',
        'branch_id' => '0',
        'webhook_secret' => 'webhook-secret-for-tests',
        'status' => EinvoiceConnection::STATUS_CONNECTED,
    ]);

    $submission = EinvoiceSubmission::query()->create([
        'business_id' => $business->getKey(),
        'document_type' => EinvoiceSubmission::DOCUMENT_SALES_INVOICE,
        'document_id' => 1,
        'channel' => EinvoiceSubmission::CHANNEL_B2B,
        'idempotency_key' => 'key-'.$uuid,
        'status' => $status,
        'submission_uuid' => $uuid,
        'qr_code' => 'original-qr',
        'cleared_at' => $status === EinvoiceSubmission::STATUS_CLEARED ? now()->subDay() : null,
    ]);

    return [$business, $submission];
}

function wsgWebhook(Business $business, string $uuid, string $status): void
{
    $body = ['submissionUUID' => $uuid, 'status' => $status, 'qrCode' => 'replacement-qr'];
    $signature = hash_hmac('sha256', (string) json_encode($body), 'webhook-secret-for-tests');

    postJson("/einvoice/webhooks/{$business->getKey()}", $body, [
        'X-ETA-Signature' => $signature,
    ])->assertOk();
}

it('never flips a cleared or rejected submission via webhook, and same-status is a no-op', function (): void {
    [$business, $cleared] = wsgSubmission(EinvoiceSubmission::STATUS_CLEARED, 'uuid-cleared');
    $clearedAt = $cleared->cleared_at;

    // Terminal: rejected must not flip a cleared submission.
    wsgWebhook($business, 'uuid-cleared', 'rejected');
    $cleared->refresh();
    expect($cleared->status)->toBe(EinvoiceSubmission::STATUS_CLEARED)
        ->and($cleared->qr_code)->toBe('original-qr')
        ->and($cleared->last_error)->toBeNull();

    // Same status: no-op, cleared_at untouched.
    wsgWebhook($business, 'uuid-cleared', 'cleared');
    $cleared->refresh();
    expect($cleared->status)->toBe(EinvoiceSubmission::STATUS_CLEARED)
        ->and($cleared->qr_code)->toBe('original-qr')
        ->and($cleared->cleared_at?->equalTo($clearedAt))->toBeTrue();

    [$business2, $rejected] = wsgSubmission(EinvoiceSubmission::STATUS_REJECTED, 'uuid-rejected');

    // Terminal: cleared must not flip a rejected submission.
    wsgWebhook($business2, 'uuid-rejected', 'cleared');
    $rejected->refresh();
    expect($rejected->status)->toBe(EinvoiceSubmission::STATUS_REJECTED)
        ->and($rejected->qr_code)->toBe('original-qr')
        ->and($rejected->cleared_at)->toBeNull();
});

it('exempts the e-invoice webhook from CSRF and throttles its route', function (): void {
    $neverVerify = (new ReflectionProperty(PreventRequestForgery::class, 'neverVerify'))->getValue();
    expect($neverVerify)->toContain('einvoice/webhooks/*');

    $route = Route::getRoutes()->getByName('einvoice.webhooks.handle');
    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain('throttle:60,1');
});

it('refuses to re-decide a leave request that is no longer pending', function (): void {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    actingAs($owner);

    $employee = Employee::query()->create([
        'business_id' => $business->getKey(),
        'code' => 'E1',
        'name' => 'Employee E1',
        'hire_date' => '2026-01-01',
        'salary' => '3000',
        'insurance_amount' => '0',
        'leave_days_per_month' => '0',
        'status' => Employee::STATUS_ACTIVE,
    ]);

    $makeLeave = fn (string $start, string $end): LeaveRequest => LeaveRequest::query()->create([
        'business_id' => $business->getKey(),
        'employee_id' => $employee->getKey(),
        'type' => LeaveRequest::TYPE_ANNUAL,
        'start_date' => $start,
        'end_date' => $end,
        'days' => '2',
        'status' => LeaveRequest::STATUS_PENDING,
    ]);

    $approved = $makeLeave('2026-12-14', '2026-12-15');
    post("/businesses/{$business->getKey()}/hr/leaves/{$approved->getKey()}/approve")->assertStatus(302);
    expect($approved->fresh()->status)->toBe(LeaveRequest::STATUS_APPROVED);

    // Approved -> reject is refused with the Arabic error.
    postJson("/businesses/{$business->getKey()}/hr/leaves/{$approved->getKey()}/reject")
        ->assertStatus(422)
        ->assertJsonValidationErrors('leave');
    expect($approved->fresh()->status)->toBe(LeaveRequest::STATUS_APPROVED);

    $rejected = $makeLeave('2026-12-21', '2026-12-22');
    post("/businesses/{$business->getKey()}/hr/leaves/{$rejected->getKey()}/reject")->assertStatus(302);
    expect($rejected->fresh()->status)->toBe(LeaveRequest::STATUS_REJECTED);

    // Rejected -> approve is refused too.
    postJson("/businesses/{$business->getKey()}/hr/leaves/{$rejected->getKey()}/approve")
        ->assertStatus(422)
        ->assertJsonValidationErrors('leave');
    expect($rejected->fresh()->status)->toBe(LeaveRequest::STATUS_REJECTED);
});
