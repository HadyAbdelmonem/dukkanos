<?php

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\get;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

function settingsRoleFor(Business $business, string $template): Role
{
    return $business->roles()->where('template', $template)->firstOrFail();
}

it('edits an existing member role and scopes and audits it', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey(), 'name_ar' => 'فرع الفيوم']);
    $drawer = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name_ar' => 'درج الكاشير',
    ]);
    $cashier = createUser(['name' => 'كاشير الاختبار']);
    $member = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    $managerRole = settingsRoleFor($business, RoleTemplates::TEMPLATE_MANAGER);

    patchJson("/businesses/{$business->getKey()}/members/{$member->getKey()}", [
        'role_id' => $managerRole->getKey(),
        'branch_id' => $branch->getKey(),
        'cash_account_id' => $drawer->getKey(),
    ])->assertRedirect();

    $assignment = MemberRole::query()
        ->where('business_member_id', $member->getKey())
        ->sole();

    expect($assignment->role_id)->toBe($managerRole->getKey())
        ->and($assignment->branch_id)->toBe($branch->getKey())
        ->and($assignment->cash_account_id)->toBe($drawer->getKey());

    assertDatabaseHas('audit_logs', [
        'action' => 'members.updated',
        'auditable_type' => BusinessMember::class,
        'auditable_id' => $member->getKey(),
        'user_id' => $owner->getKey(),
        'business_id' => $business->getKey(),
    ]);

    // Displayed values, not just a page load: the edited member row
    // shows the new role/scope names and the pending invite section
    // carries its own rows.
    $invited = createUser(['name' => 'مدعو معلّق']);
    post("/businesses/{$business->getKey()}/members", [
        'email' => $invited->email,
        'role_id' => settingsRoleFor($business, RoleTemplates::TEMPLATE_CASHIER)->getKey(),
    ])->assertRedirect();

    get("/businesses/{$business->getKey()}/members")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Members/Index')
            ->where('members', function ($rows) use ($managerRole, $branch): bool {
                foreach (is_iterable($rows) ? $rows : [] as $row) {
                    if ($row['user']['name'] === 'كاشير الاختبار'
                        && $row['roles'][0]['role_id'] === $managerRole->getKey()
                        && $row['roles'][0]['branch_name'] === 'فرع الفيوم / '.$branch->name_en
                        && str_contains((string) $row['roles'][0]['cash_account_name'], 'درج الكاشير')
                        && $row['is_self'] === false) {
                        return true;
                    }
                }

                return false;
            })
            // Phase 19: the pending invite is a token invitation
            // row (no membership yet), with its mail state.
            ->has('invitations', 1)
            ->where('invitations.0.name', 'مدعو معلّق')
            ->where('invitations.0.email', $invited->email)
            ->where('invitations.0.state', 'pending')
            ->where('invitations.0.mail_status', 'sent'));

    // The invitee sees who invited them and when.
    actingAs($invited);
    get('/invites')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Invites/Index')
            ->has('invites', 1)
            ->where('invites.0.business.name', $business->name)
            ->where('invites.0.invited_by', $owner->name)
            ->where('invites.0.invited_at', fn ($value) => $value !== null));
});

it('shows the member count per role on the roles index', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    $cashierRole = settingsRoleFor($business, RoleTemplates::TEMPLATE_CASHIER);
    $ownerRole = settingsRoleFor($business, RoleTemplates::TEMPLATE_OWNER);

    get("/businesses/{$business->getKey()}/roles")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Roles/Index')
            ->where('roles', function ($rows) use ($cashierRole, $ownerRole): bool {
                $counts = [];
                foreach (is_iterable($rows) ? $rows : [] as $row) {
                    $counts[$row['id']] = $row['member_count'];
                }

                return ($counts[$cashierRole->getKey()] ?? null) === 1
                    && ($counts[$ownerRole->getKey()] ?? null) === 1;
            }));
});

it('refuses a member edit from a member without members.manage', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $cashier = createUser();
    $member = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    $other = createUser();
    $otherMember = addMemberWithRole($other, $business, RoleTemplates::TEMPLATE_CASHIER);

    actingAs($cashier);

    patchJson("/businesses/{$business->getKey()}/members/{$otherMember->getKey()}", [
        'role_id' => settingsRoleFor($business, RoleTemplates::TEMPLATE_MANAGER)->getKey(),
    ])->assertForbidden();

    expect($member->memberRoles()->sole()->role_id)
        ->toBe(settingsRoleFor($business, RoleTemplates::TEMPLATE_CASHIER)->getKey());
});

it('refuses to demote the last active owner', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    $ownerMember = BusinessMember::query()
        ->where('business_id', $business->getKey())
        ->where('user_id', $owner->getKey())
        ->firstOrFail();

    // The manager holds members.manage, so the last-owner guard is
    // what refuses — not the permission check.
    actingAs($manager);

    patchJson("/businesses/{$business->getKey()}/members/{$ownerMember->getKey()}", [
        'role_id' => settingsRoleFor($business, RoleTemplates::TEMPLATE_CASHIER)->getKey(),
    ])->assertUnprocessable()->assertJsonValidationErrors('role_id');

    expect($ownerMember->memberRoles()->sole()->role_id)
        ->toBe(settingsRoleFor($business, RoleTemplates::TEMPLATE_OWNER)->getKey());
});

it('refuses editing your own role or scope', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $secondOwner = createUser();
    addMemberWithRole($secondOwner, $business, RoleTemplates::TEMPLATE_OWNER);

    $ownerMember = BusinessMember::query()
        ->where('business_id', $business->getKey())
        ->where('user_id', $owner->getKey())
        ->firstOrFail();

    // Even with another owner present (last-owner guard satisfied),
    // self-edit is refused outright.
    patchJson("/businesses/{$business->getKey()}/members/{$ownerMember->getKey()}", [
        'role_id' => settingsRoleFor($business, RoleTemplates::TEMPLATE_CASHIER)->getKey(),
    ])->assertUnprocessable()->assertJsonValidationErrors('member');

    expect($ownerMember->memberRoles()->sole()->role_id)
        ->toBe(settingsRoleFor($business, RoleTemplates::TEMPLATE_OWNER)->getKey());
});

it('refuses foreign branch, cash account and role scopes on edit', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $cashier = createUser();
    $member = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $foreignBusiness = createBusinessFor(createUser());
    $foreignBranch = createBranch(['business_id' => $foreignBusiness->getKey()]);
    $foreignDrawer = CashAccount::factory()->create([
        'business_id' => $foreignBusiness->getKey(),
        'branch_id' => $foreignBranch->getKey(),
    ]);
    $managerRole = settingsRoleFor($business, RoleTemplates::TEMPLATE_MANAGER);

    patchJson("/businesses/{$business->getKey()}/members/{$member->getKey()}", [
        'role_id' => $managerRole->getKey(),
        'branch_id' => $foreignBranch->getKey(),
    ])->assertUnprocessable()->assertJsonValidationErrors('branch_id');

    patchJson("/businesses/{$business->getKey()}/members/{$member->getKey()}", [
        'role_id' => $managerRole->getKey(),
        'cash_account_id' => $foreignDrawer->getKey(),
    ])->assertUnprocessable()->assertJsonValidationErrors('cash_account_id');

    patchJson("/businesses/{$business->getKey()}/members/{$member->getKey()}", [
        'role_id' => settingsRoleFor($foreignBusiness, RoleTemplates::TEMPLATE_MANAGER)->getKey(),
    ])->assertUnprocessable()->assertJsonValidationErrors('role_id');

    // Nothing changed.
    $assignment = $member->memberRoles()->sole();
    expect($assignment->role_id)
        ->toBe(settingsRoleFor($business, RoleTemplates::TEMPLATE_CASHIER)->getKey())
        ->and($assignment->branch_id)->toBeNull()
        ->and($assignment->cash_account_id)->toBeNull();
});
