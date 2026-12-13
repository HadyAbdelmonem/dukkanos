<?php

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withSession;

uses(RefreshDatabase::class);

function runWizard(): Business
{
    post('/setup/business', ['name' => 'Al-Nour Electric', 'activity_preset' => 'electrical'])
        ->assertRedirect('/setup/settings');
    post('/setup/settings', ['currency' => 'EGP', 'timezone' => 'Africa/Cairo', 'fiscal_year_start' => '01-01'])
        ->assertRedirect('/setup/branch');
    post('/setup/branch', ['name_ar' => 'الفرع الرئيسي', 'name_en' => 'Main Branch'])
        ->assertRedirect('/setup/finish');
    post('/setup/finish', ['first_warehouse_name' => 'المخزن الرئيسي', 'first_cashbox_name' => 'الخزنة الرئيسية'])
        ->assertRedirect('/setup/done');

    return Business::query()->firstOrFail();
}

it('completes the full wizard end to end (E2.10)', function () {
    actingAsPlatformOwner();

    get('/setup')->assertRedirect('/setup/business');
    get('/setup/business')->assertOk()->assertInertia(fn ($page) => $page->component('Setup/Business'));

    $business = runWizard();

    get('/setup/done')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Setup/Done')
        ->where('business.name', 'Al-Nour Electric')
        ->where('settings.currency', 'EGP')
        ->where('settings.first_warehouse_name', 'المخزن الرئيسي')
        ->where('settings.first_cashbox_name', 'الخزنة الرئيسية')
        ->where('branch.name_ar', 'الفرع الرئيسي'));

    expect(Business::query()->count())->toBe(1)
        ->and(BusinessSettings::query()->count())->toBe(1)
        ->and(Branch::query()->count())->toBe(1)
        ->and($business->roles()->count())->toBe(5)
        ->and($business->members()->where('status', 'active')->count())->toBe(1)
        ->and($business->settings->first_warehouse_name)->toBe('المخزن الرئيسي')
        ->and($business->settings->first_cashbox_name)->toBe('الخزنة الرئيسية');

    // The done page is single-use: a second visit goes back to the router.
    get('/setup/done')->assertRedirect('/setup');
});

it('validates each step', function () {
    actingAsPlatformOwner();

    post('/setup/business', ['name' => 'X', 'activity_preset' => 'not-a-preset'])
        ->assertSessionHasErrors('activity_preset');
    post('/setup/business', ['name' => 'Al-Nour Electric', 'activity_preset' => 'electrical'])
        ->assertRedirect('/setup/settings');

    post('/setup/settings', ['currency' => 'XXX', 'timezone' => 'Africa/Cairo', 'fiscal_year_start' => '01-01'])
        ->assertSessionHasErrors('currency');
    post('/setup/settings', ['currency' => 'EGP', 'timezone' => 'Africa/Cairo', 'fiscal_year_start' => '13-40'])
        ->assertSessionHasErrors('fiscal_year_start');
    post('/setup/settings', ['currency' => 'EGP', 'timezone' => 'Africa/Cairo', 'fiscal_year_start' => '01-01'])
        ->assertRedirect('/setup/branch');

    post('/setup/branch', ['name_ar' => '', 'name_en' => 'Main'])
        ->assertSessionHasErrors('name_ar');
    post('/setup/branch', ['name_ar' => 'الفرع الرئيسي', 'name_en' => 'Main Branch'])
        ->assertRedirect('/setup/finish');

    post('/setup/finish', ['first_warehouse_name' => '', 'first_cashbox_name' => 'الخزنة'])
        ->assertSessionHasErrors('first_warehouse_name');
});

it('refuses to skip ahead', function () {
    actingAsPlatformOwner();

    get('/setup/settings')->assertRedirect('/setup/business');
    get('/setup/branch')->assertRedirect('/setup/business');
    get('/setup/finish')->assertRedirect('/setup/business');
    post('/setup/settings', ['currency' => 'EGP', 'timezone' => 'Africa/Cairo', 'fiscal_year_start' => '01-01'])
        ->assertRedirect('/setup/business');
    post('/setup/finish', ['first_warehouse_name' => 'W', 'first_cashbox_name' => 'C'])
        ->assertRedirect('/setup/business');

    post('/setup/business', ['name' => 'Al-Nour Electric', 'activity_preset' => 'electrical'])
        ->assertRedirect('/setup/settings');
    get('/setup/branch')->assertRedirect('/setup/settings');
    get('/setup/finish')->assertRedirect('/setup/settings');
});

it('reopening the wizard creates no duplicates (E2.10)', function () {
    actingAsPlatformOwner();
    runWizard();

    get('/setup')->assertRedirect('/businesses');
    get('/setup/business')->assertRedirect('/businesses');

    expect(Business::query()->count())->toBe(1)
        ->and(Branch::query()->count())->toBe(1)
        ->and(BusinessSettings::query()->count())->toBe(1);
});

it('resumes after the 2FA enrollment the wizard triggers', function () {
    // Phase 17: the wizard is platform-owner only, and the
    // platform owner must enroll in 2FA first — the middleware
    // redirects to enrollment before the wizard starts. After
    // enrolling, /setup opens normally — nothing is lost.
    $user = User::factory()->platformOwner()->create();
    actingAs($user);

    get('/setup')->assertRedirect('/two-factor/enroll');

    $service = app(TwoFactorService::class);
    $service->beginEnrollment($user);
    $service->confirmEnrollment($user->fresh(), $service->currentCode($user->fresh()));
    $user = $user->fresh();
    actingAs($user);

    get('/setup')->assertRedirect('/setup/business');

    post('/setup/business', ['name' => 'Al-Nour Electric', 'activity_preset' => 'electrical'])
        ->assertRedirect('/setup/settings');
    get('/setup/settings')->assertOk();

    post('/setup/settings', ['currency' => 'EGP', 'timezone' => 'Africa/Cairo', 'fiscal_year_start' => '01-01'])
        ->assertRedirect('/setup/branch');
});

it('ignores a foreign business id in the session', function () {
    actingAsPlatformOwner();
    $foreign = createBusinessFor(createUser());

    withSession(['setup.business_id' => $foreign->getKey(), 'setup.step' => 3]);

    get('/setup')->assertRedirect('/setup/business');
    get('/setup/branch')->assertRedirect('/setup/business');
});

it('still allows a second business through the normal create page', function () {
    actingAsPlatformOwner();
    runWizard();

    post('/businesses', ['name' => 'Second Shop', 'activity_preset' => 'grocery'])
        ->assertRedirect();

    expect(Business::query()->count())->toBe(2);
});

it('requires login for the wizard', function () {
    get('/setup')->assertRedirect('/login');
    get('/setup/business')->assertRedirect('/login');
});

it('rejects a malformed fiscal_year_start in the wizard settings step with a 422, never a 500 (fix prompt v3, item 2)', function () {
    actingAsPlatformOwner();

    post('/setup/business', ['name' => 'Al-Nour Electric', 'activity_preset' => 'electrical'])
        ->assertRedirect('/setup/settings');

    // No dash and an impossible date used to blow up the unguarded
    // explode() in the closure rule with a 500.
    foreach (['2026', '13-45'] as $bad) {
        $response = postJson('/setup/settings', [
            'currency' => 'EGP',
            'timezone' => 'Africa/Cairo',
            'fiscal_year_start' => $bad,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('fiscal_year_start');

        // The regex rule also fails for '2026', so the business message
        // is one of the field errors — assert it is present.
        expect($response->json('errors.fiscal_year_start'))
            ->toContain(__('business.invalid_fiscal_year_start'));
    }

    // An empty string: the required rule fails and the closure never
    // runs, so the answer is still a 422 with an Arabic message.
    $response = postJson('/setup/settings', [
        'currency' => 'EGP',
        'timezone' => 'Africa/Cairo',
        'fiscal_year_start' => '',
    ]);

    $response->assertStatus(422)->assertJsonValidationErrors('fiscal_year_start');

    $message = (string) $response->json('errors.fiscal_year_start.0');

    expect($message)->not->toBe('')
        ->and(preg_match('/\p{Arabic}/u', $message))->toBe(1);

    // A valid value still advances the wizard.
    post('/setup/settings', ['currency' => 'EGP', 'timezone' => 'Africa/Cairo', 'fiscal_year_start' => '01-01'])
        ->assertRedirect('/setup/branch');
});
