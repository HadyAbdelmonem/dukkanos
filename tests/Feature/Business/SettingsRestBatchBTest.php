<?php

declare(strict_types=1);

use App\Modules\Business\Models\BranchSettings;
use App\Modules\Business\Models\SupportReport;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

// Settings/rest Batch B: typed branch settings, support queue
// filter/pagination, settings validation surfacing.

it('refuses an invalid typed branch setting value and persists a valid one with its Arabic label', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $url = "/businesses/{$business->getKey()}/branches/{$branch->getKey()}/settings";

    postJson($url, ['setting_key' => 'timezone', 'setting_value' => 'Not/AZone'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('setting_value');

    expect(BranchSettings::query()->count())->toBe(0);

    postJson($url, ['setting_key' => 'timezone', 'setting_value' => 'Europe/London'])
        ->assertRedirect();

    expect($branch->fresh()->effectiveTimezone())->toBe('Europe/London');

    get("/businesses/{$business->getKey()}/branches/{$branch->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Branch/Show')
            ->where('settings.0.setting_value', 'Europe/London')
            ->where('settings.0.label', trans('business.branch_setting_timezone'))
            ->where('settingDefinitions.0.key', 'timezone')
            ->where('settingDefinitions.0.type', 'select')
            ->where('settingDefinitions.0.label', trans('business.branch_setting_timezone')));
});

it('filters and paginates the support queue', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    foreach (range(1, 16) as $i) {
        SupportReport::query()->create([
            'business_id' => $business->getKey(),
            'user_id' => $user->getKey(),
            'title' => "Queue report {$i}",
            'description' => 'Something broke.',
            'severity' => SupportReport::SEVERITY_NORMAL,
            'status' => SupportReport::STATUS_OPEN,
        ]);
    }

    SupportReport::query()->create([
        'business_id' => $business->getKey(),
        'user_id' => $user->getKey(),
        'title' => 'Printer jam fixed',
        'description' => 'Resolved already.',
        'severity' => SupportReport::SEVERITY_LOW,
        'status' => SupportReport::STATUS_RESOLVED,
    ]);

    get("/businesses/{$business->getKey()}/support?status=resolved&search=Printer")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Support/Index')
            ->has('reports.data', 1)
            ->where('reports.data.0.title', 'Printer jam fixed')
            ->where('reports.data.0.status', 'resolved')
            ->where('filters.status', 'resolved')
            ->where('filters.search', 'Printer')
            ->has('reports.links'));

    get("/businesses/{$business->getKey()}/support?status=open&page=2")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('reports.data', 1)
            ->where('reports.total', 16)
            ->where('reports.current_page', 2));
});

it('refuses an invalid business settings policy with validation errors', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    patchJson("/businesses/{$business->getKey()}/settings", [
        'below_cost_policy' => 'sometimes',
        'credit_policy' => 'maybe',
        'deposit_policy' => 'keep_half',
        'discount_limits' => ['cashier' => 150],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'below_cost_policy',
            'credit_policy',
            'deposit_policy',
            'discount_limits.cashier',
        ]);

    expect($business->settings()->firstOrFail()->below_cost_policy)->not->toBe('sometimes');
});

it('exposes policy lists and the backend currency list on the settings page', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    get("/businesses/{$business->getKey()}/settings/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Settings/Edit')
            ->where('settings.currency', 'EGP')
            ->has('creditPolicies')
            ->has('depositPolicies')
            ->where('currencies.0.code', 'EGP')
            ->where('currencies.4.code', 'AED'));
});

it('shows the recorded support contact on the privacy notice', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $business->settings()->firstOrFail()->update([
        'support_contact_name' => 'Support Desk',
        'support_contact_phone' => '01000000000',
    ]);

    get("/businesses/{$business->getKey()}/privacy")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/PrivacyNotice')
            ->where('supportContact.name', 'Support Desk')
            ->where('supportContact.phone', '01000000000'));
});
