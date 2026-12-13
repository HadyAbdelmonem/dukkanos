<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Alert;
use App\Modules\Business\Models\AlertRule;
use App\Modules\Business\Models\ApprovalRequest;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\DashboardService;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Actions\CreateInternalTransferAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\InternalTransfer;
use App\Modules\Sales\Services\PriceApprovalService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * @return array{0: Business, 1: User, 2: CashAccount, 3: CashAccount}
 */
function pwaBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    // Funded: approving a transfer now dispatches it in the same
    // step, and the paired movements refuse an overdrawn source.
    $cashbox = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX, 'opening_balance' => '1000.0000']);
    $bank = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_BANK]);

    return [$business, $owner, $cashbox, $bank];
}

function pwaOpenAlert(Business $business): Alert
{
    $rule = AlertRule::query()->where('business_id', $business->getKey())->firstOrFail();

    return Alert::create([
        'business_id' => $business->getKey(),
        'alert_rule_id' => (int) $rule->getKey(),
        'rule_key' => (string) $rule->key,
        'severity' => Alert::SEVERITY_WARNING,
        'title_key' => 'alerts.center_title',
        'title_params' => [],
        'dedup_key' => 'pwa-test-'.Str::uuid(),
        'url' => "/businesses/{$business->getKey()}/alerts",
        'status' => Alert::STATUS_OPEN,
    ]);
}

function pwaPendingTransfer(Business $business, CashAccount $cashbox, CashAccount $bank, User $owner): InternalTransfer
{
    // A null threshold means approval is always required (F2.9 rule) —
    // without it the transfer is created already approved.
    ApprovalRule::create([
        'business_id' => $business->getKey(),
        'action' => ApprovalRule::ACTION_CASH_TRANSFER,
        'threshold_amount' => null,
        'maker_checker' => false,
        'enabled' => true,
    ]);

    return app(CreateInternalTransferAction::class)($business, [
        'from_account_id' => (int) $cashbox->getKey(),
        'to_account_id' => (int) $bank->getKey(),
        'amount' => '50.0000',
        'fee_amount' => '0.0000',
        'in_transit' => false,
    ], $owner);
}

function pwaOverride(Business $business, User $owner): ApprovalRequest
{
    // The approvable is the business itself here: the trail query only
    // filters by business/action/status and never resolves the morph, and
    // this keeps the row pointing at a real record instead of a dangling id.
    return ApprovalRequest::create([
        'business_id' => $business->getKey(),
        'approvable_type' => Business::class,
        'approvable_id' => (int) $business->getKey(),
        'action' => PriceApprovalService::ACTION_PRICE_OVERRIDE,
        'amount' => '10.0000',
        'maker_user_id' => (int) $owner->getKey(),
        'checker_user_id' => (int) $owner->getKey(),
        'status' => ApprovalRequest::STATUS_APPROVED,
        'decided_at' => CarbonImmutable::now()->toDateTimeString(),
    ]);
}

test('the manifest is served with installable fields', function (): void {
    $response = get('/manifest.webmanifest');
    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/manifest+json');

    /** @var array<string, mixed> $manifest */
    $manifest = $response->json();

    expect($manifest['name'])->toBe('Dukkan')
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['start_url'])->toBe('/');

    /** @var array<int, array<string, mixed>> $icons */
    $icons = $manifest['icons'];
    $sizes = array_column($icons, 'sizes');

    expect($sizes)->toContain('192x192', '512x512')
        ->and($icons[0]['src'])->toBe('/pwa/icon-192.png')
        ->and($icons[1]['src'])->toBe('/pwa/icon-512.png');
});

test('the icons render as real PNGs at 192 and 512, and nothing else', function (): void {
    foreach ([192, 512] as $size) {
        $response = get("/pwa/icon-{$size}.png");
        $response->assertOk();
        expect($response->headers->get('Content-Type'))->toBe('image/png');

        $info = getimagesizefromstring($response->getContent());
        expect($info)->not->toBeFalse();
        expect($info[0])->toBe($size)->and($info[1])->toBe($size);
    }

    expect(Storage::disk('public')->exists('pwa-icons/icon-192.png'))->toBeTrue()
        ->and(Storage::disk('public')->exists('pwa-icons/icon-512.png'))->toBeTrue();

    get('/pwa/icon-128.png')->assertNotFound();
});

test('the service worker has a fetch handler that only caches assets and icons', function (): void {
    $response = get('/sw.js');
    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/javascript');

    $body = $response->getContent();
    expect($body)->toContain('skipWaiting')
        ->and($body)->toContain('clients.claim')
        ->and($body)->toContain('addEventListener("fetch"')
        ->and($body)->toContain('isCacheable')
        ->and($body)->toContain('/build/assets/');
});

test('the mobile home carries today’s KPIs, alerts, pending transfers and overrides', function (): void {
    [$business, $owner, $cashbox, $bank] = pwaBusiness();
    pwaOpenAlert($business);
    $transfer = pwaPendingTransfer($business, $cashbox, $bank, $owner);
    pwaOverride($business, $owner);

    $expected = app(DashboardService::class)->forPeriod($business, '2026-12-02', '2026-12-02', null, $owner);

    get("/businesses/{$business->getKey()}/mobile")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today', '2026-12-02')
            ->where('dashboard.sales.net_sales', $expected['sales']['net_sales'])
            ->has('alerts', 1)
            ->where('alerts.0.title', trans('alerts.center_title'))
            ->has('pendingTransfers', 1)
            ->where('pendingTransfers.0.transfer_number', $transfer->transfer_number)
            ->where('pendingTransfers.0.approve_url', "/businesses/{$business->getKey()}/internal-transfers/{$transfer->getKey()}/approve")
            ->has('recentOverrides', 1)
            ->where('recentOverrides.0.amount', '10.0000'));
});

test('approving a pending transfer works from the mobile home’s URL', function (): void {
    [$business, $owner, $cashbox, $bank] = pwaBusiness();
    $transfer = pwaPendingTransfer($business, $cashbox, $bank, $owner);

    post("/businesses/{$business->getKey()}/internal-transfers/{$transfer->getKey()}/approve")
        ->assertRedirect();

    // Approval moves the money at once: the transfer ends completed,
    // not parked at approved awaiting a separate dispatch.
    expect($transfer->fresh()->status)->toBe(InternalTransfer::STATUS_COMPLETED);
});

test('the mobile home is closed to roles without dashboard.view, and the cashier cannot approve', function (): void {
    [$business, $owner, $cashbox, $bank] = pwaBusiness();
    $transfer = pwaPendingTransfer($business, $cashbox, $bank, $owner);

    // The warehouse template holds no dashboard.view: 403.
    $warehouse = User::factory()->create();
    addMemberWithRole($warehouse, $business, 'warehouse');
    actingAs($warehouse);

    get("/businesses/{$business->getKey()}/mobile")->assertForbidden();

    // The cashier DOES hold dashboard.view (so the page opens), but the
    // transfer approve gate refuses them.
    $cashier = User::factory()->create();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/mobile")->assertOk();

    post("/businesses/{$business->getKey()}/internal-transfers/{$transfer->getKey()}/approve")
        ->assertForbidden();

    // An outsider: 404.
    actingAs(User::factory()->create());

    get("/businesses/{$business->getKey()}/mobile")->assertNotFound();
});

test('the mobile home exposes no write except the transfer approve', function (): void {
    [$business, $owner, $cashbox, $bank] = pwaBusiness();
    pwaPendingTransfer($business, $cashbox, $bank, $owner);

    get("/businesses/{$business->getKey()}/mobile")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('pendingTransfers', 1)
            ->where('pendingTransfers.0.approve_url', fn (string $url) => str_contains($url, '/approve')));

    // The page source itself: exactly one POST call (the approve), and no
    // POS, payment-recording or settings write anywhere on it.
    $vue = (string) file_get_contents(base_path('resources/js/Pages/Business/MobileHome.vue'));

    expect(substr_count($vue, '.post('))->toBe(1)
        ->and($vue)->not->toContain('/pos')
        ->and($vue)->not->toContain('/payments')
        ->and($vue)->not->toContain('/settings');
});

test('the app shell links the manifest and registers the worker', function (): void {
    [$business] = pwaBusiness();

    get('/businesses')
        ->assertOk()
        ->assertSee('manifest.webmanifest')
        ->assertSee('serviceWorker.register');
});
