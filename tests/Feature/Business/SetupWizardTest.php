<?php

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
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
    actingAs2faUser();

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
    actingAs2faUser();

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
    actingAs2faUser();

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
    actingAs2faUser();
    runWizard();

    get('/setup')->assertRedirect('/businesses');
    get('/setup/business')->assertRedirect('/businesses');

    expect(Business::query()->count())->toBe(1)
        ->and(Branch::query()->count())->toBe(1)
        ->and(BusinessSettings::query()->count())->toBe(1);
});

it('resumes after the 2FA enrollment the wizard triggers', function () {
    // A plain user (no 2FA): step 1 makes them an owner, so the
    // middleware redirects step 2 to enrollment. After enrolling,
    // /setup resumes at the stored step — the wizard is not lost.
    $user = actingAsUser();

    post('/setup/business', ['name' => 'Al-Nour Electric', 'activity_preset' => 'electrical'])
        ->assertRedirect('/setup/settings');

    get('/setup/settings')->assertRedirect('/two-factor/enroll');

    $service = app(TwoFactorService::class);
    $service->beginEnrollment($user);
    $service->confirmEnrollment($user->fresh(), $service->currentCode($user->fresh()));
    $user = $user->fresh();
    actingAs($user);

    get('/setup')->assertRedirect('/setup/settings');
    get('/setup/settings')->assertOk();

    post('/setup/settings', ['currency' => 'EGP', 'timezone' => 'Africa/Cairo', 'fiscal_year_start' => '01-01'])
        ->assertRedirect('/setup/branch');
});

it('ignores a foreign business id in the session', function () {
    actingAs2faUser();
    $foreign = createBusinessFor(createUser());

    withSession(['setup.business_id' => $foreign->getKey(), 'setup.step' => 3]);

    get('/setup')->assertRedirect('/setup/business');
    get('/setup/branch')->assertRedirect('/setup/business');
});

it('still allows a second business through the normal create page', function () {
    actingAs2faUser();
    runWizard();

    post('/businesses', ['name' => 'Second Shop', 'activity_preset' => 'grocery'])
        ->assertRedirect();

    expect(Business::query()->count())->toBe(2);
});

it('requires login for the wizard', function () {
    get('/setup')->assertRedirect('/login');
    get('/setup/business')->assertRedirect('/login');
});
