<?php

use App\Modules\Business\Models\Business;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\patchJson;

uses(RefreshDatabase::class);

it('updates settings and syncs currency and timezone to the business row', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    patch("/businesses/{$business->getKey()}/settings", [
        'currency' => 'USD',
        'timezone' => 'Europe/London',
        'fiscal_year_start' => '07-01',
        'negative_stock_allowed' => true,
        'return_policy' => 'allow_unlinked',
        'shortage_policy' => 'employee_receivable',
        'rounding_mode' => 'half_up',
        'approval_threshold_amount' => '1000.5000',
    ])->assertRedirect();

    $business->refresh();
    $settings = $business->settings()->firstOrFail();

    expect($settings->currency)->toBe('USD')
        ->and($settings->timezone)->toBe('Europe/London')
        ->and($settings->fiscal_year_start)->toBe('07-01')
        ->and($settings->negative_stock_allowed)->toBeTrue()
        ->and($settings->return_policy)->toBe('allow_unlinked')
        ->and($settings->shortage_policy)->toBe('employee_receivable')
        ->and($settings->approval_threshold_amount)->toBe('1000.5000')
        // Denormalised copies on the business row follow the settings.
        ->and($business->base_currency)->toBe('USD')
        ->and($business->timezone)->toBe('Europe/London');

    assertDatabaseHas('audit_logs', [
        'action' => 'business.settings_updated',
        'auditable_type' => 'App\\Modules\\Business\\Models\\BusinessSettings',
        'user_id' => $user->getKey(),
        'business_id' => $business->getKey(),
    ]);
});

it('stores the default credit terms for new customers (F9.6 patch)', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    // The migration default is 7 days.
    expect($business->settings()->firstOrFail()->default_payment_terms_days)->toBe(7);

    patch("/businesses/{$business->getKey()}/settings", [
        'default_payment_terms_days' => 14,
    ])->assertRedirect();

    expect($business->settings()->firstOrFail()->default_payment_terms_days)->toBe(14);
});

it('keeps the approval threshold null when untouched', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    patch("/businesses/{$business->getKey()}/settings", [
        'currency' => 'EGP',
    ])->assertRedirect();

    expect($business->settings()->firstOrFail()->approval_threshold_amount)->toBeNull();
});

it('rejects invalid settings values', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    $url = "/businesses/{$business->getKey()}/settings";

    patch($url, ['currency' => 'XXX'])->assertSessionHasErrors('currency');
    patch($url, ['currency' => 'egp'])->assertSessionHasErrors('currency');
    patch($url, ['timezone' => 'Not/AZone'])->assertSessionHasErrors('timezone');
    patch($url, ['fiscal_year_start' => '02-30'])->assertSessionHasErrors('fiscal_year_start');
    patch($url, ['fiscal_year_start' => '13-01'])->assertSessionHasErrors('fiscal_year_start');
    patch($url, ['return_policy' => 'anything'])->assertSessionHasErrors('return_policy');
    patch($url, ['shortage_policy' => 'anything'])->assertSessionHasErrors('shortage_policy');
    patch($url, ['rounding_mode' => 'bankers'])->assertSessionHasErrors('rounding_mode');
    patch($url, ['approval_threshold_amount' => '-5'])->assertSessionHasErrors('approval_threshold_amount');

    // Nothing was written.
    expect($business->settings()->firstOrFail()->currency)->toBe('EGP');
});

it('renders the settings edit page', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    get("/businesses/{$business->getKey()}/settings/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Settings/Edit')
            ->where('business.id', $business->getKey())
            ->where('settings.currency', 'EGP'));
});

it('rejects a malformed fiscal_year_start with a 422, never a 500 (fix prompt v3, item 2)', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    $url = "/businesses/{$business->getKey()}/settings";

    // No dash, an impossible date, and an empty string used to blow up
    // the unguarded explode() in the closure rule with a 500.
    foreach (['2026', '13-45', ''] as $bad) {
        $response = patchJson($url, ['fiscal_year_start' => $bad]);

        $response->assertStatus(422)->assertJsonValidationErrors('fiscal_year_start');

        // The regex rule also fails for these values, so the business
        // message is one of the field errors — assert it is present.
        expect($response->json('errors.fiscal_year_start'))
            ->toContain(__('business.invalid_fiscal_year_start'));
    }

    // A valid value still saves.
    patch($url, ['fiscal_year_start' => '01-01'])->assertRedirect();

    expect($business->settings()->firstOrFail()->fiscal_year_start)->toBe('01-01');
});
