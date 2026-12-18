<?php

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Platform\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/**
 * The plan's employee limit (18 Dec 2026): the ceiling is read only
 * when a NEW invitation is created, the owner never takes a seat,
 * and a pending invitation already holds one.
 */
function cashierRoleForPlan(Business $business): Role
{
    return $business->roles()->where('template', RoleTemplates::TEMPLATE_CASHIER)->firstOrFail();
}

function planAllowing(int $employees, string $name = 'باقة اختبار'): Plan
{
    return Plan::query()->create([
        'name' => $name,
        'max_branches' => 1,
        'max_employees' => $employees,
        'monthly_price' => 100,
        'is_active' => true,
        'sort_order' => 9,
    ]);
}

it('counts pending invitations and refuses the one that would exceed the plan', function () {
    $owner = actingAsOwner();
    $plan = planAllowing(2);
    $business = createBusinessFor($owner, ['plan_id' => $plan->getKey()]);

    // The owner holds no seat: two employees fit.
    post("/businesses/{$business->getKey()}/members", [
        'email' => 'first@example.com',
        'role_id' => cashierRoleForPlan($business)->getKey(),
    ])->assertSessionHasNoErrors();

    post("/businesses/{$business->getKey()}/members", [
        'email' => 'second@example.com',
        'role_id' => cashierRoleForPlan($business)->getKey(),
    ])->assertSessionHasNoErrors();

    // Both seats are now held by pending invitations, so the third is refused.
    post("/businesses/{$business->getKey()}/members", [
        'email' => 'third@example.com',
        'role_id' => cashierRoleForPlan($business)->getKey(),
    ])->assertSessionHasErrors([
        'email' => trans('plans.employee_limit_reached', ['plan' => 'باقة اختبار', 'limit' => 2]),
    ]);

    assertDatabaseHas('business_invitations', ['business_id' => $business->getKey(), 'email' => 'first@example.com']);
    assertDatabaseMissing('business_invitations', ['business_id' => $business->getKey(), 'email' => 'third@example.com']);
});

it('leaves existing members alone when the plan is lowered, and only blocks new invites', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $cashier = createUser(['email' => 'kept@example.com']);
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    // A plan smaller than the shop's current staff, assigned afterwards.
    $plan = planAllowing(1);
    $business->forceFill(['plan_id' => $plan->getKey()])->save();

    post("/businesses/{$business->getKey()}/members", [
        'email' => 'newcomer@example.com',
        'role_id' => cashierRoleForPlan($business)->getKey(),
    ])->assertSessionHasErrors('email');

    // The member who was already there is untouched and still active.
    $kept = $business->members()->where('user_id', $cashier->getKey())->firstOrFail();
    expect($kept->status)->toBe('active');
});

it('does not limit a shop without a plan', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    foreach (range(1, 6) as $i) {
        post("/businesses/{$business->getKey()}/members", [
            'email' => "staff{$i}@example.com",
            'role_id' => cashierRoleForPlan($business)->getKey(),
        ])->assertSessionHasNoErrors();
    }

    expect($business->fresh()->plan_id)->toBeNull();
});
