<?php

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

function ownerRoleFor(Business $business): Role
{
    return $business->roles()->where('template', RoleTemplates::TEMPLATE_OWNER)->firstOrFail();
}

function cashierRoleFor(Business $business): Role
{
    return $business->roles()->where('template', RoleTemplates::TEMPLATE_CASHIER)->firstOrFail();
}

it('invites an existing user into a role and audits it', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $invited = createUser(['email' => 'cashier@example.com']);

    $response = post("/businesses/{$business->getKey()}/members", [
        'email' => 'cashier@example.com',
        'role_id' => cashierRoleFor($business)->getKey(),
    ]);

    $response->assertRedirect()->assertSessionHas('success');

    // Phase 19: the invitation row exists; the membership is
    // created only when the invitee confirms while signed in.
    $invitation = BusinessInvitation::query()->sole();

    expect($invitation->business_id)->toBe($business->getKey())
        ->and($invitation->email)->toBe('cashier@example.com')
        ->and($invitation->state())->toBe(BusinessInvitation::STATE_PENDING)
        ->and($invitation->role_id)->toBe(cashierRoleFor($business)->getKey());

    assertDatabaseMissing('business_members', [
        'business_id' => $business->getKey(),
        'user_id' => $invited->getKey(),
    ]);
    assertDatabaseHas('mail_logs', [
        'business_invitation_id' => $invitation->getKey(),
        'status' => 'sent',
    ]);

    assertDatabaseHas('audit_logs', [
        'action' => 'members.invited',
        'auditable_type' => BusinessInvitation::class,
        'auditable_id' => $invitation->getKey(),
        'user_id' => $owner->getKey(),
        'business_id' => $business->getKey(),
    ]);
});

it('invites an unknown email and rejects inviting an existing member', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    // Phase 19: an unknown email is invited; the account is
    // created at acceptance, not now.
    post("/businesses/{$business->getKey()}/members", [
        'email' => 'ghost@example.com',
        'role_id' => cashierRoleFor($business)->getKey(),
    ])->assertSessionHas('success');
    assertDatabaseMissing('users', ['email' => 'ghost@example.com']);
    assertDatabaseHas('business_invitations', ['email' => 'ghost@example.com']);

    $existing = createUser(['email' => 'already@example.com']);
    addMemberWithRole($existing, $business, RoleTemplates::TEMPLATE_CASHIER);

    post("/businesses/{$business->getKey()}/members", [
        'email' => 'already@example.com',
        'role_id' => cashierRoleFor($business)->getKey(),
    ])->assertSessionHasErrors('email');

    assertDatabaseMissing('business_members', ['user_id' => $existing->getKey(), 'status' => 'invited']);
    assertDatabaseMissing('business_invitations', ['email' => 'already@example.com']);
});

it('refuses an invite from a member without the invite permission', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    actingAs($cashier);

    post("/businesses/{$business->getKey()}/members", [
        'email' => 'someone@example.com',
        'role_id' => cashierRoleFor($business)->getKey(),
    ])->assertForbidden();
});

it('lets the invitee accept and decline, and nobody else', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $invited = createUser();

    $member = BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $invited->getKey(),
        'status' => BusinessMember::STATUS_INVITED,
        'invited_at' => now(),
    ]);

    // Another user cannot accept it.
    $other = createUser();
    actingAs($other);
    post("/invites/{$member->getKey()}/accept")->assertNotFound();

    // The invitee accepts.
    actingAs($invited);
    post("/invites/{$member->getKey()}/accept")->assertRedirect();

    $member->refresh();

    expect($member->status)->toBe(BusinessMember::STATUS_ACTIVE)
        ->and($member->joined_at)->not->toBeNull();

    assertDatabaseHas('audit_logs', [
        'action' => 'members.accepted',
        'auditable_id' => $member->getKey(),
        'user_id' => $invited->getKey(),
    ]);

    // A second invite (a different user), declined by the invitee.
    $invited2 = createUser();
    $member3 = BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $invited2->getKey(),
        'status' => BusinessMember::STATUS_INVITED,
        'invited_at' => now(),
    ]);

    actingAs($invited2);
    post("/invites/{$member3->getKey()}/decline")->assertRedirect();

    $member3->refresh();

    expect($member3->status)->toBe(BusinessMember::STATUS_DECLINED);
});

it('suspends and reactivates a member, and the suspension blocks access', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $cashier = createUser();
    $member = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    post("/businesses/{$business->getKey()}/members/{$member->getKey()}/suspend")->assertRedirect();

    $member->refresh();

    expect($member->status)->toBe(BusinessMember::STATUS_SUSPENDED)
        ->and(app(PermissionService::class)->userCan($cashier, $business, 'business.view'))->toBeFalse();

    assertDatabaseHas('audit_logs', [
        'action' => 'members.suspended',
        'auditable_id' => $member->getKey(),
    ]);

    post("/businesses/{$business->getKey()}/members/{$member->getKey()}/reactivate")->assertRedirect();

    $member->refresh();

    expect($member->status)->toBe(BusinessMember::STATUS_ACTIVE)
        ->and(app(PermissionService::class)->userCan($cashier, $business, 'business.view'))->toBeTrue();
});

it('removes a member and audits the removal', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $cashier = createUser();
    $member = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $response = \Pest\Laravel\delete("/businesses/{$business->getKey()}/members/{$member->getKey()}");

    $response->assertRedirect();

    assertDatabaseMissing('business_members', ['id' => $member->getKey()]);
    assertDatabaseMissing('member_roles', ['business_member_id' => $member->getKey()]);

    assertDatabaseHas('audit_logs', [
        'action' => 'members.removed',
        'user_id' => $owner->getKey(),
        'business_id' => $business->getKey(),
    ]);
});

it('refuses to suspend or remove the last active owner', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    $ownerMember = BusinessMember::query()
        ->where('business_id', $business->getKey())
        ->where('user_id', $owner->getKey())
        ->firstOrFail();

    post("/businesses/{$business->getKey()}/members/{$ownerMember->getKey()}/suspend")
        ->assertSessionHasErrors('member');

    $ownerMember->refresh();

    expect($ownerMember->status)->toBe(BusinessMember::STATUS_ACTIVE);

    \Pest\Laravel\delete("/businesses/{$business->getKey()}/members/{$ownerMember->getKey()}")
        ->assertSessionHasErrors('member');

    assertDatabaseHas('business_members', ['id' => $ownerMember->getKey()]);
});

it('lists members and pending invites', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $invited = createUser();

    BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $invited->getKey(),
        'status' => BusinessMember::STATUS_INVITED,
        'invited_at' => now(),
    ]);

    get("/businesses/{$business->getKey()}/members")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Members/Index')
            ->has('members', 2)
            ->where('members.1.status', 'invited'));

    actingAs($invited);

    get('/invites')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Invites/Index')
            ->has('invites', 1)
            ->where('invites.0.business.name', $business->name));
});

it('shows a member of business A a 404 for business B members', function () {
    $owner = actingAsOwner();
    $businessA = createBusinessFor($owner);
    $businessB = createBusinessFor(createUser());

    get("/businesses/{$businessB->getKey()}/members")->assertNotFound();
    post("/businesses/{$businessB->getKey()}/members", [
        'email' => 'x@example.com',
        'role_id' => cashierRoleFor($businessB)->getKey(),
    ])->assertNotFound();
});
