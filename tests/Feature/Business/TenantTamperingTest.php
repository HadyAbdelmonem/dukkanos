<?php

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{User, Business, Business} */
function tamperBusinesses(): array
{
    $owner = actingAsOwner();
    $a = createBusinessFor($owner);
    $b = createBusiness();

    return [$owner, $a, $b];
}

it('ignores a tampered business_id when creating a branch', function () {
    [, $a, $b] = tamperBusinesses();

    post("/businesses/{$a->getKey()}/branches", [
        'name_ar' => 'فرع جديد',
        'name_en' => 'New branch',
        'business_id' => $b->getKey(),
    ])->assertRedirect();

    expect(Branch::query()->where('business_id', $a->getKey())->count())->toBe(1)
        ->and(Branch::query()->where('business_id', $b->getKey())->count())->toBe(0);
});

it('ignores a tampered business_id when updating a business', function () {
    [, $a, $b] = tamperBusinesses();

    patch("/businesses/{$a->getKey()}", [
        'name' => 'الاسم الجديد',
        'business_id' => $b->getKey(),
    ])->assertRedirect();

    expect($a->fresh()->name)->toBe('الاسم الجديد')
        ->and($b->fresh()->name)->not->toBe('الاسم الجديد');
});

it('ignores a tampered business_id when updating settings', function () {
    [, $a, $b] = tamperBusinesses();

    patch("/businesses/{$a->getKey()}/settings", [
        'currency' => 'USD',
        'timezone' => 'Africa/Cairo',
        'fiscal_year_start' => '01-01',
        'negative_stock_allowed' => false,
        'return_policy' => 'linked_only',
        'shortage_policy' => 'business_loss',
        'rounding_mode' => 'half_up',
        'business_id' => $b->getKey(),
    ])->assertRedirect();

    expect(BusinessSettings::query()->where('business_id', $a->getKey())->first()->currency)->toBe('USD')
        ->and(BusinessSettings::query()->where('business_id', $b->getKey())->first()->currency)->toBe('EGP');
});

it('rejects an invite naming a role from another business', function () {
    [, $a, $b] = tamperBusinesses();
    $invited = createUser(['email' => 'cashier@example.com']);
    $foreignRole = $b->roles()->where('template', RoleTemplates::TEMPLATE_CASHIER)->firstOrFail();

    post("/businesses/{$a->getKey()}/members", [
        'email' => 'cashier@example.com',
        'role_id' => $foreignRole->getKey(),
    ])->assertSessionHasErrors('role_id');

    expect(BusinessMember::query()->where('user_id', $invited->getKey())->count())->toBe(0);
});

it('rejects an invite naming a branch from another business', function () {
    [, $a, $b] = tamperBusinesses();
    $invited = createUser(['email' => 'cashier@example.com']);
    $foreignBranch = createBranch(['business_id' => $b->getKey()]);
    $cashierRole = $a->roles()->where('template', RoleTemplates::TEMPLATE_CASHIER)->firstOrFail();

    post("/businesses/{$a->getKey()}/members", [
        'email' => 'cashier@example.com',
        'role_id' => $cashierRole->getKey(),
        'branch_id' => $foreignBranch->getKey(),
    ])->assertSessionHasErrors('branch_id');

    expect(BusinessMember::query()->where('user_id', $invited->getKey())->count())->toBe(0);
});

it('ignores a tampered business_id when creating a role', function () {
    [, $a, $b] = tamperBusinesses();

    post("/businesses/{$a->getKey()}/roles", [
        'name' => 'مشرف فرع',
        'permissions' => ['business.view'],
        'business_id' => $b->getKey(),
    ])->assertRedirect();

    expect(Role::query()->where('business_id', $a->getKey())->where('name', 'مشرف فرع')->exists())->toBeTrue()
        ->and(Role::query()->where('business_id', $b->getKey())->where('name', 'مشرف فرع')->exists())->toBeFalse();
});

it('ignores a tampered business_id when updating a branch', function () {
    [, $a, $b] = tamperBusinesses();
    $branch = createBranch(['business_id' => $a->getKey()]);

    patch("/businesses/{$a->getKey()}/branches/{$branch->getKey()}", [
        'name_ar' => 'فرع محدث',
        'name_en' => 'Updated branch',
        'business_id' => $b->getKey(),
    ])->assertRedirect();

    expect($branch->fresh()->business_id)->toBe($a->getKey())
        ->and($branch->fresh()->name_ar)->toBe('فرع محدث');
});

it('returns 404 for a foreign settings page (E2.3 re-check through the middleware)', function () {
    $owner = createUser();
    $a = createBusinessFor($owner);
    $b = createBusiness();

    // A cashier member of A (not an owner anywhere) passes the
    // two-factor middleware without 2FA, so the 404 here is the
    // tenant layer's, not the 2FA redirect.
    $user = createUser();
    addMemberWithRole($user, $a, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($user);

    get("/businesses/{$b->getKey()}/settings/edit")->assertNotFound();
});
