<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Mail\OwnerDigestMail;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\DigestDelivery;
use App\Modules\Business\Models\DigestRecipient;
use App\Modules\Business\Services\ReportService;
use App\Modules\Business\Services\SetupChecklistService;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User} */
function obdSandbox(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner, ['is_sandbox' => true]);

    return [$business, $owner];
}

/** @return array{0: Business, 1: User} */
function obdLive(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    return [$business, $owner];
}

it('refuses demo data on a live business', function () {
    [$business, $owner] = obdLive();

    postJson("/businesses/{$business->getKey()}/demo-data")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['business']);

    expect(Product::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('seeds a sandbox business with real demo data, once only', function () {
    [$business, $owner] = obdSandbox();

    post("/businesses/{$business->getKey()}/demo-data")->assertStatus(302);

    $businessId = (int) $business->getKey();

    expect(Product::query()->where('business_id', $businessId)->count())->toBe(5)
        ->and(Customer::query()->where('business_id', $businessId)->where('is_walk_in', false)->count())->toBe(2)
        ->and(Supplier::query()->where('business_id', $businessId)->count())->toBe(1)
        ->and(CashAccount::query()->where('business_id', $businessId)->where('type', CashAccount::TYPE_CASHBOX)->firstOrFail()->opening_balance)->toBe('5000.0000')
        ->and(SalesInvoice::query()->where('business_id', $businessId)->where('status', SalesInvoice::STATUS_POSTED)->count())->toBe(1)
        ->and(SalesInvoice::query()->where('business_id', $businessId)->where('status', SalesInvoice::STATUS_DRAFT)->count())->toBe(1)
        ->and(SalesInvoice::query()->where('business_id', $businessId)->where('status', SalesInvoice::STATUS_POSTED)->firstOrFail()->total_amount)->toBe('168.1500')
        ->and(JournalEntry::query()->where('business_id', $businessId)->count())->toBeGreaterThan(0)
        ->and(Payment::query()->where('business_id', $businessId)->count())->toBe(1);

    // A second run is refused — seeding twice would duplicate the demo.
    postJson("/businesses/{$business->getKey()}/demo-data")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['business']);
});

it('refuses demo data to a non-owner', function () {
    [$business, $owner] = obdSandbox();

    $manager = addMemberWithRole(
        User::factory()->create(),
        $business,
        'manager',
    );

    actingAs($manager->user);

    postJson("/businesses/{$business->getKey()}/demo-data")->assertStatus(403);

    expect(Product::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('keeps sandbox sales out of the live business reports', function () {
    [$sandbox, $owner] = obdSandbox();
    [$live, $liveOwner] = obdLive();

    actingAs($owner);
    post("/businesses/{$sandbox->getKey()}/demo-data")->assertStatus(302);

    $service = app(ReportService::class);

    $sandboxReport = $service->run($sandbox, 'sales_by_customer', '2026-12-01', '2026-12-02', null, $owner);
    $liveReport = $service->run($live, 'sales_by_customer', '2026-12-01', '2026-12-02', null, $liveOwner);

    $sandboxNames = array_column($sandboxReport['rows'], 'name');
    $liveNames = array_column($liveReport['rows'], 'name');

    expect($sandboxNames)->toContain('عميل تجريبي ١')
        ->and($liveNames)->not->toContain('عميل تجريبي ١')
        ->and($liveReport['totals']['net_sales'])->toBe('0.0000');
});

it('skips sandbox businesses in the owner digest', function () {
    [$business, $owner] = obdSandbox();

    post("/businesses/{$business->getKey()}/demo-data")->assertStatus(302);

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

    Mail::assertNotSent(OwnerDigestMail::class);
    expect(DigestDelivery::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses a manual digest send for a sandbox business', function () {
    [$business, $owner] = obdSandbox();

    postJson("/businesses/{$business->getKey()}/digests/send-now")
        ->assertStatus(422)
        ->assertJsonPath('message', trans('digest.sandbox_refused'));
});

it('computes the setup checklist from live state', function () {
    [$live, $owner] = obdLive();
    [$sandbox, $sandboxOwner] = obdSandbox();

    $checklist = app(SetupChecklistService::class);

    expect($checklist->doneCount($live))->toBe(0)
        ->and($checklist->totalCount($live))->toBe(8)
        ->and($checklist->isComplete($live))->toBeFalse();

    post("/businesses/{$sandbox->getKey()}/demo-data")->assertStatus(302);

    expect($checklist->doneCount($sandbox->fresh()))->toBe(8)
        ->and($checklist->isComplete($sandbox->fresh()))->toBeTrue();

    get("/businesses/{$sandbox->getKey()}/setup")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/SetupChecklist')
            ->where('doneCount', 8)
            ->where('totalCount', 8)
            ->has('steps', 8));
});

it('serves the user manual and marks sandbox pages', function () {
    [$sandbox, $owner] = obdSandbox();
    [$live, $liveOwner] = obdLive();

    get('/help/manual')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Help/Manual'));

    actingAs($owner);
    get("/businesses/{$sandbox->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('sandboxBusiness', true));

    actingAs($liveOwner);
    get("/businesses/{$live->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('sandboxBusiness', false));

    // The shell carries the training banner and the Help link, and the
    // business list marks sandbox rows.
    expect((string) file_get_contents(base_path('resources/js/Layouts/AppLayout.vue')))->toContain('onboarding.sandbox_banner')
        ->and((string) file_get_contents(base_path('resources/js/Layouts/AppLayout.vue')))->toContain('/help/manual')
        ->and((string) file_get_contents(base_path('resources/js/Pages/Business/Index.vue')))->toContain('onboarding.sandbox_badge');
});
