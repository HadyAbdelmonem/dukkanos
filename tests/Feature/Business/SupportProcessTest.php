<?php

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\PostOpeningBalancesAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\SupportReport;
use App\Modules\Business\Services\BackupRunner;
use App\Modules\Business\Services\PilotChecklistService;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

// F12.14 — Support process: in-app bug report, runbook, pilot
// checklist.

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User} */
function supBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    return [$business, $owner];
}

function supCashier(Business $business): User
{
    $user = createUser();
    addMemberWithRole($user, $business, 'cashier');

    return $user;
}

function supManager(Business $business): User
{
    $user = createUser();
    addMemberWithRole($user, $business, 'manager');

    return $user;
}

function supReport(Business $business, User $reporter): SupportReport
{
    return SupportReport::query()->create([
        'business_id' => $business->getKey(),
        'user_id' => $reporter->getKey(),
        'title' => 'The POS total is wrong',
        'description' => 'The total on the receipt does not match the lines.',
        'page' => '/pos',
        'severity' => SupportReport::SEVERITY_HIGH,
        'status' => SupportReport::STATUS_OPEN,
    ]);
}

it('files a bug report with the diagnostics captured', function () {
    [$business, $owner] = supBusiness();
    $cashier = supCashier($business);
    actingAs($cashier);

    post("/businesses/{$business->getKey()}/support/reports", [
        'title' => 'The POS total is wrong',
        'description' => 'The total on the receipt does not match the lines.',
        'page' => '/pos',
        'severity' => 'high',
    ])->assertRedirect();

    $report = SupportReport::query()->where('business_id', $business->getKey())->firstOrFail();

    expect($report->title)->toBe('The POS total is wrong')
        ->and($report->user_id)->toBe($cashier->getKey())
        ->and($report->severity)->toBe('high')
        ->and($report->status)->toBe(SupportReport::STATUS_OPEN)
        ->and($report->request_id)->toBeString()
        ->and(strlen((string) $report->request_id))->toBe(36)
        ->and($report->app_version)->toBe(app()->version())
        ->and($report->user_agent)->toBeString()
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'support.report_created')->exists())->toBeTrue();

    // The owner sees it in the queue.
    actingAs($owner);

    get("/businesses/{$business->getKey()}/support")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Support/Index')
            ->where('canManage', true)
            ->has('reports.data', 1));
});

it('keeps the queue tenant-isolated and hidden from the cashier', function () {
    [$business] = supBusiness();
    $cashier = supCashier($business);
    supReport($business, $cashier);

    [$otherBusiness, $otherOwner] = supBusiness();

    actingAs($otherOwner);

    get("/businesses/{$otherBusiness->getKey()}/support")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Support/Index')
            ->where('canManage', true)
            ->has('reports.data', 0));

    // The cashier sees the form but no queue.
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/support")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Support/Index')
            ->where('canManage', false)
            ->has('reports.data', 0));
});

it('moves a report through the status workflow', function () {
    [$business, $owner] = supBusiness();
    $cashier = supCashier($business);
    $report = supReport($business, $cashier);

    actingAs($owner);

    post("/businesses/{$business->getKey()}/support/reports/{$report->getKey()}", ['status' => 'in_progress'])
        ->assertRedirect();

    expect($report->fresh()->status)->toBe(SupportReport::STATUS_IN_PROGRESS)
        ->and($report->fresh()->resolved_at)->toBeNull()
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'support.report_status_changed')->count())->toBe(1);

    post("/businesses/{$business->getKey()}/support/reports/{$report->getKey()}", ['status' => 'resolved'])
        ->assertRedirect();

    $resolved = $report->fresh();

    expect($resolved->status)->toBe(SupportReport::STATUS_RESOLVED)
        ->and($resolved->resolved_by)->toBe($owner->getKey())
        ->and($resolved->resolved_at)->not->toBeNull();

    // The manager can too; the cashier cannot.
    $manager = supManager($business);
    actingAs($manager);

    post("/businesses/{$business->getKey()}/support/reports/{$report->getKey()}", ['status' => 'closed'])
        ->assertRedirect();

    expect($report->fresh()->status)->toBe(SupportReport::STATUS_CLOSED);

    actingAs($cashier);

    post("/businesses/{$business->getKey()}/support/reports/{$report->getKey()}", ['status' => 'open'])
        ->assertForbidden();
});

it('computes the live checklist items from real state', function () {
    [$business, $owner] = supBusiness();

    $checklist = app(PilotChecklistService::class)->forBusiness($business);
    $byId = collect($checklist['items'])->keyBy('id');

    // Fresh: only the owner's 2FA is done (actingAsOwner confirms it).
    expect($checklist['total'])->toBe(10)
        ->and($checklist['done'])->toBe(1)
        ->and($checklist['signed'])->toBeFalse()
        ->and($byId['owner_2fa']['done'])->toBeTrue()
        ->and($byId['opening_balances']['done'])->toBeFalse()
        ->and($byId['staff_roles']['done'])->toBeFalse()
        ->and($byId['support_contact']['done'])->toBeFalse()
        ->and($byId['accountant_reviewer']['done'])->toBeFalse()
        ->and($byId['hourly_backups']['done'])->toBeFalse()
        ->and($byId['printing_configured']['done'])->toBeFalse();

    // Flip the live items one by one.
    $business->settings()->update([
        'support_contact_name' => 'Hady',
        'support_contact_phone' => '01000000000',
        'accountant_reviewer' => 'The accountant',
        'print_footer_text' => 'Thank you for shopping with us.',
    ]);
    supCashier($business);

    app(PostOpeningBalancesAction::class)($business, CarbonImmutable::now(), ['cash' => '1000', 'payables' => '1000'], [], $owner);

    app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());

    $checklist = app(PilotChecklistService::class)->forBusiness($business);
    $byId = collect($checklist['items'])->keyBy('id');

    expect($checklist['done'])->toBe(7)
        ->and($byId['opening_balances']['done'])->toBeTrue()
        ->and($byId['opening_balances']['evidence'])->toBeString()
        ->and($byId['staff_roles']['done'])->toBeTrue()
        ->and($byId['support_contact']['done'])->toBeTrue()
        ->and($byId['support_contact']['evidence'])->toBe('Hady')
        ->and($byId['accountant_reviewer']['done'])->toBeTrue()
        ->and($byId['hourly_backups']['done'])->toBeTrue()
        ->and($byId['printing_configured']['done'])->toBeTrue();
});

it('attests checklist items and only the owner can', function () {
    [$business, $owner] = supBusiness();

    actingAs($owner);

    post("/businesses/{$business->getKey()}/support/checklist/attest", ['item' => 'guide_read'])
        ->assertRedirect();

    $attestations = $business->settings()->firstOrFail()->pilot_attestations;

    expect($attestations)->toBeArray()
        ->and($attestations['guide_read']['user_id'])->toBe($owner->getKey())
        ->and($attestations['guide_read']['attested_at'])->toBeString()
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'support.pilot_item_attested')->exists())->toBeTrue();

    $checklist = app(PilotChecklistService::class)->forBusiness($business);
    $byId = collect($checklist['items'])->keyBy('id');

    expect($byId['guide_read']['done'])->toBeTrue()
        ->and($byId['guide_read']['attested_by'])->toBe($owner->name);

    // Un-attest.
    post("/businesses/{$business->getKey()}/support/checklist/attest", ['item' => 'guide_read'])
        ->assertRedirect();

    expect($business->settings()->firstOrFail()->pilot_attestations)->toBeNull()
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'support.pilot_item_unattested')->exists())->toBeTrue();

    // A live item cannot be attested.
    post("/businesses/{$business->getKey()}/support/checklist/attest", ['item' => 'hourly_backups'])
        ->assertSessionHasErrors('item');

    // The manager cannot attest.
    $manager = supManager($business);
    actingAs($manager);

    post("/businesses/{$business->getKey()}/support/checklist/attest", ['item' => 'guide_read'])
        ->assertForbidden();
});

it('saves the support contacts and only the owner can', function () {
    [$business, $owner] = supBusiness();

    actingAs($owner);

    post("/businesses/{$business->getKey()}/support/contacts", [
        'support_contact_name' => 'Hady',
        'support_contact_phone' => '01000000000',
        'accountant_reviewer' => 'The accountant',
    ])->assertRedirect();

    $settings = $business->settings()->firstOrFail();

    expect($settings->support_contact_name)->toBe('Hady')
        ->and($settings->accountant_reviewer)->toBe('The accountant')
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'support.contacts_updated')->exists())->toBeTrue();

    $manager = supManager($business);
    actingAs($manager);

    post("/businesses/{$business->getKey()}/support/contacts", [
        'support_contact_name' => 'Someone else',
    ])->assertForbidden();
});

it('renders the support page with the runbook sections', function () {
    [$business] = supBusiness();

    get("/businesses/{$business->getKey()}/support")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Support/Index'));

    // The runbook text is rendered client-side by Vue ($t), so it
    // is not in the Inertia response body — assert the keys
    // resolve in both locales instead (parity is also covered by
    // the F12.1 localization audit).
    foreach (['runbook_incident_title', 'runbook_backup_title', 'runbook_rollback_title', 'runbook_discrepancy_title', 'runbook_escalation_title'] as $key) {
        expect(trans("support.{$key}"))->toBeString();
        expect(trans("support.{$key}"))->not->toBe("support.{$key}");
        expect(trans("support.{$key}", [], 'en'))->not->toBe("support.{$key}");
    }
});
