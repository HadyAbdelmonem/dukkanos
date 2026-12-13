<?php

declare(strict_types=1);

use App\Modules\Business\Actions\InviteMemberAction;
use App\Modules\Business\Actions\ResendInvitationAction;
use App\Modules\Business\Mail\InvitationMail;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Mail\MailLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\get;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

/**
 * Phase 19 acceptance pack (Appendix B E19.1–E19.6; E19.7 real
 * inbox is a rendered/live gate and is NOT claimed here).
 *
 * @return array{0: Business, 1: User}
 */
function inv19Shop(string $slug = 'inv-shop'): array
{
    $owner = createUser(['name' => 'صاحب المحل', 'email' => "owner@{$slug}.test"]);
    $business = createBusinessFor($owner, ['name' => 'محل الدعوات', 'subdomain' => $slug]);

    return [$business, $owner];
}

function inv19Role(Business $business, string $template): Role
{
    return $business->roles()->where('template', $template)->firstOrFail();
}

/**
 * Invite through the action (returns the raw token for the
 * acceptance tests; HTTP invite tests assert the mail instead).
 *
 * @param  array<string, mixed>  $extra
 * @return array{invitation: BusinessInvitation, raw_token: string}
 */
function inv19Invite(
    Business $business,
    User $inviter,
    string $email,
    string $template = RoleTemplates::TEMPLATE_CASHIER,
    array $extra = [],
): array {
    return app(InviteMemberAction::class)(
        $business,
        $inviter,
        $email,
        inv19Role($business, $template),
        $extra['branch_id'] ?? null,
        $extra['cash_account_id'] ?? null,
        $extra['warehouse_id'] ?? null,
        $extra['name'] ?? null,
        $extra['confirm_owner'] ?? false,
    );
}

function inv19ActingOwner(Business $business, User $owner): void
{
    $service = app(TwoFactorService::class);
    $service->beginEnrollment($owner);
    $service->confirmEnrollment($owner->fresh(), $service->currentCode($owner->fresh()));
    actingAs($owner->fresh());
}

// E19.1 — invite an unknown email.
it('invites an unknown email: invitation row only, hashed token, mail logged, no user or membership yet', function () {
    [$business, $owner] = inv19Shop();
    inv19ActingOwner($business, $owner);

    post("/businesses/{$business->getKey()}/members", [
        'email' => 'New.Cashier@Example.com',
        'name' => 'كاشير جديد',
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_CASHIER)->getKey(),
    ])->assertRedirect()->assertSessionHas('success');

    $invitation = BusinessInvitation::query()->sole();

    expect($invitation->email)->toBe('new.cashier@example.com')
        ->and($invitation->name)->toBe('كاشير جديد')
        ->and(strlen($invitation->token_hash))->toBe(64)
        ->and($invitation->state())->toBe(BusinessInvitation::STATE_PENDING)
        ->and($invitation->expires_at->isAfter(now()->addDays(6)))->toBeTrue()
        ->and($invitation->send_count)->toBe(1);

    // No account and no membership until acceptance.
    assertDatabaseMissing('users', ['email' => 'new.cashier@example.com']);
    expect(BusinessMember::query()->where('business_id', $business->getKey())->count())->toBe(1);

    assertDatabaseHas('mail_logs', [
        'business_invitation_id' => $invitation->getKey(),
        'recipient' => 'new.cashier@example.com',
        'template' => 'invitation',
        'status' => MailLog::STATUS_SENT,
    ]);
    assertDatabaseHas('audit_logs', [
        'action' => 'members.invited',
        'auditable_type' => BusinessInvitation::class,
        'auditable_id' => $invitation->getKey(),
        'user_id' => $owner->getKey(),
        'business_id' => $business->getKey(),
    ]);
});

it('sends the invitation mail with the shop in the subject and the shop-address link', function () {
    [$business, $owner] = inv19Shop();
    inv19ActingOwner($business, $owner);

    config(['mail.default' => 'smtp']);
    Mail::fake();

    post("/businesses/{$business->getKey()}/members", [
        'email' => 'mailme@example.com',
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_MANAGER)->getKey(),
    ])->assertSessionHas('success');

    Mail::assertSent(InvitationMail::class, function (InvitationMail $mail): bool {
        $envelope = $mail->envelope();

        return $mail->hasTo('mailme@example.com')
            && str_contains($envelope->subject, 'محل الدعوات')
            && str_contains($mail->acceptUrl, '/s/inv-shop/invitations/')
            && preg_match('#^\d{2}/\d{2}/\d{4}$#', $mail->expiresOn) === 1;
    });
});

// E19.2 — accept and set password.
it('accepts an invitation: account, membership and role created exactly once, lands on the dashboard', function () {
    [$business, $owner] = inv19Shop();
    $branch = Branch::factory()->create(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);
    $cash = CashAccount::factory()->create(['business_id' => $business->getKey()]);

    $result = inv19Invite($business, $owner, 'joiner@example.com', RoleTemplates::TEMPLATE_CASHIER, [
        'name' => 'المنضم الجديد',
        'branch_id' => $branch->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'cash_account_id' => $cash->getKey(),
    ]);
    $token = $result['raw_token'];

    get("/s/inv-shop/invitations/{$token}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Invitations/Accept')
            ->where('state', 'pending')
            ->where('email', 'joiner@example.com')
            ->where('shop.name', 'محل الدعوات')
            ->where('existingAccount', false));

    post("/s/inv-shop/invitations/{$token}", [
        'email' => 'joiner@example.com',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertRedirect("/s/inv-shop/businesses/{$business->getKey()}/dashboard")
        ->assertSessionHas('success');

    $user = User::query()->where('email', 'joiner@example.com')->sole();

    expect($user->name)->toBe('المنضم الجديد')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('secret123', $user->password))->toBeTrue();

    assertAuthenticatedAs($user);

    $member = BusinessMember::query()
        ->where('business_id', $business->getKey())
        ->where('user_id', $user->getKey())
        ->sole();

    expect($member->status)->toBe(BusinessMember::STATUS_ACTIVE)
        ->and($member->joined_at)->not->toBeNull();

    $assignment = $member->memberRoles()->sole();
    expect($assignment->role->template)->toBe(RoleTemplates::TEMPLATE_CASHIER)
        ->and($assignment->branch_id)->toBe($branch->getKey())
        ->and($assignment->warehouse_id)->toBe($warehouse->getKey())
        ->and($assignment->cash_account_id)->toBe($cash->getKey());

    expect($result['invitation']->fresh()->accepted_at)->not->toBeNull();
    assertDatabaseHas('audit_logs', ['action' => 'members.account_created', 'auditable_id' => $user->getKey()]);
    assertDatabaseHas('audit_logs', ['action' => 'members.invitation_accepted', 'auditable_id' => $result['invitation']->getKey()]);
    assertDatabaseHas('audit_logs', ['action' => 'members.accepted', 'auditable_id' => $member->getKey()]);
});

it('sends an invited owner through two-factor enrollment before the dashboard', function () {
    [$business, $owner] = inv19Shop();
    $result = inv19Invite($business, $owner, 'second-owner@example.com', RoleTemplates::TEMPLATE_OWNER, [
        'confirm_owner' => true,
    ]);

    post("/invitations/{$result['raw_token']}", [
        'email' => 'second-owner@example.com',
        'name' => 'مالك ثانٍ',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertRedirect(route('two_factor.enroll'));
});

// E19.3 — token abuse.
it('refuses expired, revoked, replaced, accepted, invalid and wrong-shop tokens with distinct states', function () {
    [$business, $owner] = inv19Shop();
    [$otherBusiness] = inv19Shop('other-shop');

    // Invalid: no shop or email leaks.
    get('/invitations/not-a-real-token')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('state', 'invalid')
            ->where('email', null)
            ->where('shop', null));

    // Expired.
    $expired = inv19Invite($business, $owner, 'expired@example.com');
    $expired['invitation']->update(['expires_at' => now()->subDay()]);
    get("/invitations/{$expired['raw_token']}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'expired'));
    post("/invitations/{$expired['raw_token']}", [
        'email' => 'expired@example.com',
        'name' => 'منتهي',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertSessionHasErrors('invitation');
    assertDatabaseMissing('users', ['email' => 'expired@example.com']);

    // Replaced by a second invite to the same email.
    $first = inv19Invite($business, $owner, 'twice@example.com');
    $second = inv19Invite($business, $owner, 'twice@example.com');
    expect($first['invitation']->fresh()->state())->toBe(BusinessInvitation::STATE_REPLACED)
        ->and(BusinessInvitation::query()->where('email', 'twice@example.com')
            ->whereNull('accepted_at')->whereNull('revoked_at')->whereNull('replaced_at')->count())->toBe(1);
    get("/invitations/{$first['raw_token']}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'replaced'));

    // A valid token under another shop's address is invalid there.
    get("/s/other-shop/invitations/{$second['raw_token']}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('state', 'invalid')
            ->where('email', null));
    post("/s/other-shop/invitations/{$second['raw_token']}", [
        'email' => 'twice@example.com',
        'name' => 'مرتين',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertSessionHasErrors('invitation');
    assertDatabaseMissing('users', ['email' => 'twice@example.com']);

    // Revoked.
    inv19ActingOwner($business, $owner);
    post("/businesses/{$business->getKey()}/invitations/{$second['invitation']->getKey()}/revoke")
        ->assertSessionHas('success');
    Auth::logout();
    get("/invitations/{$second['raw_token']}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'revoked'));
    post("/invitations/{$second['raw_token']}", [
        'email' => 'twice@example.com',
        'name' => 'مرتين',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertSessionHasErrors('invitation');
    assertDatabaseMissing('users', ['email' => 'twice@example.com']);
    expect($otherBusiness->getKey())->not->toBe($business->getKey());
});

it('refuses replay and wrong-email acceptance, creating one user only', function () {
    [$business, $owner] = inv19Shop();
    $result = inv19Invite($business, $owner, 'replay@example.com');
    $token = $result['raw_token'];

    // Wrong email in the payload.
    post("/invitations/{$token}", [
        'email' => 'someone-else@example.com',
        'name' => 'غيره',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertSessionHasErrors('email');
    assertDatabaseMissing('users', ['email' => 'someone-else@example.com']);
    assertDatabaseMissing('users', ['email' => 'replay@example.com']);

    // Wrong signed-in account.
    $stranger = createUser(['email' => 'stranger@example.com']);
    actingAs($stranger);
    post("/invitations/{$token}", [
        'email' => 'replay@example.com',
        'name' => 'غريب',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertSessionHasErrors('email');
    Auth::logout();

    // Accept, then replay the same link.
    post("/invitations/{$token}", [
        'email' => 'replay@example.com',
        'name' => 'صاحب الدعوة',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertRedirect();
    Auth::logout();

    get("/invitations/{$token}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'accepted'));
    post("/invitations/{$token}", [
        'email' => 'replay@example.com',
        'name' => 'مرة أخرى',
        'password' => 'secret456',
        'password_confirmation' => 'secret456',
    ])->assertSessionHasErrors('invitation');

    expect(User::query()->where('email', 'replay@example.com')->count())->toBe(1)
        ->and(BusinessMember::query()->where('business_id', $business->getKey())->count())->toBe(2);
});

it('refuses acceptance into a suspended shop and inviting from one', function () {
    [$business, $owner] = inv19Shop();
    $result = inv19Invite($business, $owner, 'frozen@example.com');

    $business->update(['status' => Business::STATUS_SUSPENDED, 'suspended_at' => now()]);

    get("/invitations/{$result['raw_token']}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'suspended'));
    post("/invitations/{$result['raw_token']}", [
        'email' => 'frozen@example.com',
        'name' => 'مجمّد',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertSessionHasErrors('invitation');
    assertDatabaseMissing('users', ['email' => 'frozen@example.com']);
});

// E19.4 — existing account path preserved.
it('invites an existing account without duplicating it; membership only after signed-in confirmation', function () {
    [$business, $owner] = inv19Shop();
    $invitee = createUser(['email' => 'already@example.com', 'name' => 'موجود']);
    [$homeBusiness] = [createBusinessFor(createUser(), ['subdomain' => 'home-shop'])];
    addMemberWithRole($invitee, $homeBusiness, RoleTemplates::TEMPLATE_CASHIER);

    $result = inv19Invite($business, $owner, 'already@example.com', RoleTemplates::TEMPLATE_MANAGER);
    $token = $result['raw_token'];

    // No membership yet, and a guest cannot accept for them.
    expect(BusinessMember::query()
        ->where('business_id', $business->getKey())
        ->where('user_id', $invitee->getKey())->exists())->toBeFalse();
    post("/invitations/{$token}", ['email' => 'already@example.com'])
        ->assertSessionHasErrors('email');

    // Signed in as the invitee: the page asks to confirm, and
    // the invitation also appears under "my invitations".
    actingAs($invitee);
    get("/invitations/{$token}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('state', 'pending')
            ->where('existingAccount', true));
    get('/invites')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('invites.0.kind', 'invitation')
            ->where('invites.0.business.name', 'محل الدعوات'));

    $usersBefore = User::query()->count();
    post("/invitations/{$token}", ['email' => 'already@example.com'])
        ->assertRedirect("/s/inv-shop/businesses/{$business->getKey()}/dashboard");

    expect(User::query()->count())->toBe($usersBefore);
    $member = BusinessMember::query()
        ->where('business_id', $business->getKey())
        ->where('user_id', $invitee->getKey())
        ->sole();
    expect($member->status)->toBe(BusinessMember::STATUS_ACTIVE)
        ->and($member->memberRoles()->sole()->role->template)->toBe(RoleTemplates::TEMPLATE_MANAGER);
});

it('confirms an existing-account invitation from my invitations, and refuses another account', function () {
    [$business, $owner] = inv19Shop();
    $invitee = createUser(['email' => 'confirm@example.com']);
    $result = inv19Invite($business, $owner, 'confirm@example.com');
    $invitationId = $result['invitation']->getKey();

    $stranger = createUser(['email' => 'notme@example.com']);
    actingAs($stranger);
    post("/invites/invitations/{$invitationId}/accept")->assertSessionHasErrors('email');
    expect(BusinessMember::query()
        ->where('business_id', $business->getKey())
        ->where('user_id', $stranger->getKey())->exists())->toBeFalse();

    actingAs($invitee);
    post("/invites/invitations/{$invitationId}/accept")
        ->assertRedirect("/s/inv-shop/businesses/{$business->getKey()}/dashboard");
    expect(BusinessMember::query()
        ->where('business_id', $business->getKey())
        ->where('user_id', $invitee->getKey())
        ->where('status', BusinessMember::STATUS_ACTIVE)->exists())->toBeTrue();

    // Decline path for a second invitation.
    [$secondBusiness, $secondOwner] = inv19Shop('second-shop');
    $second = inv19Invite($secondBusiness, $secondOwner, 'confirm@example.com');
    post("/invites/invitations/{$second['invitation']->getKey()}/decline")
        ->assertSessionHas('success');
    expect($second['invitation']->fresh()->state())->toBe(BusinessInvitation::STATE_REVOKED);
    assertDatabaseHas('audit_logs', ['action' => 'members.invitation_declined']);
});

// E19.5 — authorization, adversarial owner restrictions.
it('refuses invites from a cashier, a guest and a member of another business', function () {
    [$business, $owner] = inv19Shop();
    $cashierRole = inv19Role($business, RoleTemplates::TEMPLATE_CASHIER)->getKey();

    post("/businesses/{$business->getKey()}/members", [
        'email' => 'guest-try@example.com',
        'role_id' => $cashierRole,
    ])->assertRedirect('/login');

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/members", [
        'email' => 'cashier-try@example.com',
        'role_id' => $cashierRole,
    ])->assertForbidden();

    [$otherBusiness, $otherOwner] = inv19Shop('foreign-shop');
    inv19ActingOwner($otherBusiness, $otherOwner);
    post("/businesses/{$business->getKey()}/members", [
        'email' => 'foreign-try@example.com',
        'role_id' => $cashierRole,
    ])->assertNotFound();

    expect(BusinessInvitation::query()->count())->toBe(0);
});

it('lets a manager invite staff but never an owner; owner invites need confirmation and are audited', function () {
    [$business, $owner] = inv19Shop();
    $manager = createUser(['email' => 'manager@example.com']);
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);
    actingAs($manager);

    // Manager inviting staff works.
    post("/businesses/{$business->getKey()}/members", [
        'email' => 'staff@example.com',
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_CASHIER)->getKey(),
    ])->assertSessionHas('success');

    // Manager inviting an owner, even with the confirmation
    // ticked, is refused — members.invite is not enough.
    postJson("/businesses/{$business->getKey()}/members", [
        'email' => 'sneaky-owner@example.com',
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_OWNER)->getKey(),
        'confirm_owner' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('role_id');
    assertDatabaseMissing('business_invitations', ['email' => 'sneaky-owner@example.com']);

    // Owner inviting an owner without confirmation is refused.
    inv19ActingOwner($business, $owner);
    postJson("/businesses/{$business->getKey()}/members", [
        'email' => 'partner@example.com',
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_OWNER)->getKey(),
    ])->assertUnprocessable()->assertJsonValidationErrors('confirm_owner');

    // With confirmation it works and the audit row says so.
    post("/businesses/{$business->getKey()}/members", [
        'email' => 'partner@example.com',
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_OWNER)->getKey(),
        'confirm_owner' => true,
    ])->assertSessionHas('success');

    $invitation = BusinessInvitation::query()->where('email', 'partner@example.com')->sole();
    $audit = DB::table('audit_logs')
        ->where('action', 'members.invited')
        ->where('auditable_id', $invitation->getKey())
        ->first();
    expect(json_decode((string) $audit->changes, true)['owner_invite_confirmed']['new'])->toBeTrue();

    // A manager cannot resend, revoke or replace that owner
    // invitation either.
    actingAs($manager);
    postJson("/businesses/{$business->getKey()}/invitations/{$invitation->getKey()}/resend")
        ->assertUnprocessable();
    postJson("/businesses/{$business->getKey()}/invitations/{$invitation->getKey()}/revoke")
        ->assertUnprocessable();
    postJson("/businesses/{$business->getKey()}/members", [
        'email' => 'partner@example.com',
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_CASHIER)->getKey(),
    ])->assertUnprocessable();
    expect($invitation->fresh()->state())->toBe(BusinessInvitation::STATE_PENDING);
});

it('refuses promoting a member to owner except by an owner with confirmation', function () {
    [$business, $owner] = inv19Shop();
    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);
    $cashier = createUser();
    $cashierMember = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    $ownerRole = inv19Role($business, RoleTemplates::TEMPLATE_OWNER)->getKey();

    actingAs($manager);
    patchJson("/businesses/{$business->getKey()}/members/{$cashierMember->getKey()}", [
        'role_id' => $ownerRole,
        'confirm_owner' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('role_id');

    inv19ActingOwner($business, $owner);
    patchJson("/businesses/{$business->getKey()}/members/{$cashierMember->getKey()}", [
        'role_id' => $ownerRole,
    ])->assertUnprocessable()->assertJsonValidationErrors('confirm_owner');

    patchJson("/businesses/{$business->getKey()}/members/{$cashierMember->getKey()}", [
        'role_id' => $ownerRole,
        'confirm_owner' => true,
    ])->assertRedirect();
    expect($cashierMember->memberRoles()->sole()->role->template)
        ->toBe(RoleTemplates::TEMPLATE_OWNER);
});

it('refuses inviting an existing member and an owner of another shop as owner', function () {
    [$business, $owner] = inv19Shop();
    inv19ActingOwner($business, $owner);

    postJson("/businesses/{$business->getKey()}/members", [
        'email' => $owner->email,
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_CASHIER)->getKey(),
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    [, $otherOwner] = inv19Shop('rival-shop');
    postJson("/businesses/{$business->getKey()}/members", [
        'email' => $otherOwner->email,
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_OWNER)->getKey(),
        'confirm_owner' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    // The same person as staff is fine (existing-account path).
    post("/businesses/{$business->getKey()}/members", [
        'email' => $otherOwner->email,
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_ACCOUNTANT)->getKey(),
    ])->assertSessionHas('success');
});

// E19.6 — mail honesty.
it('reports not sent with the log mailer and records it, never claiming delivery', function () {
    [$business, $owner] = inv19Shop();
    inv19ActingOwner($business, $owner);
    config(['mail.default' => 'log']);

    post("/businesses/{$business->getKey()}/members", [
        'email' => 'unsent@example.com',
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_CASHIER)->getKey(),
    ])->assertRedirect()
        ->assertSessionHas('warning')
        ->assertSessionMissing('success');

    $invitation = BusinessInvitation::query()->sole();
    expect($invitation->state())->toBe(BusinessInvitation::STATE_PENDING)
        ->and($invitation->send_count)->toBe(0)
        ->and($invitation->last_sent_at)->toBeNull();

    assertDatabaseHas('mail_logs', [
        'business_invitation_id' => $invitation->getKey(),
        'status' => MailLog::STATUS_NOT_SENT,
        'transport' => 'log',
    ]);

    // The pending list shows the same honest state.
    get("/businesses/{$business->getKey()}/members")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('invitations.0.mail_status', MailLog::STATUS_NOT_SENT)
            ->where('invitations.0.email', 'unsent@example.com'));
});

it('sends through the HTTPS API transport and stores the provider message id', function () {
    [$business, $owner] = inv19Shop();
    inv19ActingOwner($business, $owner);

    config([
        'mail.default' => 'dukkan-api',
        'services.mail_api.provider' => 'resend',
        'services.mail_api.key' => 'test-api-key',
        'services.mail_api.endpoint' => null,
    ]);
    Http::fake([
        'api.resend.com/*' => Http::response(['id' => 'msg_123'], 200),
    ]);

    post("/businesses/{$business->getKey()}/members", [
        'email' => 'api@example.com',
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_CASHIER)->getKey(),
    ])->assertSessionHas('success');

    Http::assertSent(function (HttpRequest $request): bool {
        $data = $request->data();

        return $request->url() === 'https://api.resend.com/emails'
            && $request->hasHeader('Authorization', 'Bearer test-api-key')
            && $data['to'] === ['api@example.com']
            && str_contains($data['subject'], 'محل الدعوات')
            && str_contains($data['html'], '/s/inv-shop/invitations/')
            && str_contains($data['text'], '/s/inv-shop/invitations/');
    });

    assertDatabaseHas('mail_logs', [
        'recipient' => 'api@example.com',
        'status' => MailLog::STATUS_SENT,
        'transport' => 'dukkan-api-resend',
        'provider_message_id' => 'msg_123',
    ]);
});

it('reports failed when the API provider refuses, and not sent when the key is missing', function () {
    [$business, $owner] = inv19Shop();
    inv19ActingOwner($business, $owner);

    config([
        'mail.default' => 'dukkan-api',
        'services.mail_api.provider' => 'resend',
        'services.mail_api.key' => 'test-api-key',
        'services.mail_api.endpoint' => null,
    ]);
    Http::fake([
        'api.resend.com/*' => Http::response(['message' => 'domain not verified'], 403),
    ]);

    post("/businesses/{$business->getKey()}/members", [
        'email' => 'refused@example.com',
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_CASHIER)->getKey(),
    ])->assertSessionHas('warning')->assertSessionMissing('success');

    $failed = MailLog::query()->where('recipient', 'refused@example.com')->sole();
    expect($failed->status)->toBe(MailLog::STATUS_FAILED)
        ->and($failed->error)->toContain('403')
        ->and($failed->error)->not->toContain('test-api-key');

    config(['services.mail_api.key' => null]);
    post("/businesses/{$business->getKey()}/members", [
        'email' => 'nokey@example.com',
        'role_id' => inv19Role($business, RoleTemplates::TEMPLATE_CASHIER)->getKey(),
    ])->assertSessionHas('warning');
    assertDatabaseHas('mail_logs', [
        'recipient' => 'nokey@example.com',
        'status' => MailLog::STATUS_NOT_SENT,
    ]);
});

it('keeps password reset generic while logging not-sent and sent honestly', function () {
    $user = createUser(['email' => 'resetme@example.com']);

    config(['mail.default' => 'log']);
    post('/forgot-password', ['email' => 'resetme@example.com'])
        ->assertSessionHas('success');
    post('/forgot-password', ['email' => 'nobody@example.com'])
        ->assertSessionHas('success');

    assertDatabaseHas('mail_logs', [
        'recipient' => 'resetme@example.com',
        'template' => 'password_reset',
        'status' => MailLog::STATUS_NOT_SENT,
    ]);
    assertDatabaseMissing('mail_logs', ['recipient' => 'nobody@example.com']);
    assertDatabaseMissing('password_reset_tokens', ['email' => 'resetme@example.com']);
    assertDatabaseHas('audit_logs', [
        'action' => 'auth.password_reset_not_sent',
        'user_id' => $user->getKey(),
    ]);

    config([
        'mail.default' => 'dukkan-api',
        'services.mail_api.provider' => 'postmark',
        'services.mail_api.key' => 'pm-key',
        'services.mail_api.endpoint' => null,
    ]);
    Http::fake([
        'api.postmarkapp.com/*' => Http::response(['MessageID' => 'pm_1'], 200),
    ]);

    post('/forgot-password', ['email' => 'resetme@example.com'])
        ->assertSessionHas('success');

    Http::assertSent(function (HttpRequest $request): bool {
        $data = $request->data();

        return $request->url() === 'https://api.postmarkapp.com/email'
            && $request->hasHeader('X-Postmark-Server-Token', 'pm-key')
            && $data['To'] === 'resetme@example.com'
            && str_contains($data['Subject'], 'Dukkan')
            && str_contains($data['HtmlBody'], '/reset-password/');
    });
    assertDatabaseHas('mail_logs', [
        'recipient' => 'resetme@example.com',
        'template' => 'password_reset',
        'status' => MailLog::STATUS_SENT,
    ]);
    assertDatabaseHas('password_reset_tokens', ['email' => 'resetme@example.com']);
});

// F19.6 — resend and revoke.
it('resends with a new token that kills the old link, rate-limited per email', function () {
    [$business, $owner] = inv19Shop();
    $result = inv19Invite($business, $owner, 'resend@example.com');
    $invitation = $result['invitation'];

    $resent = app(ResendInvitationAction::class)($business, $owner, $invitation);

    expect($resent['raw_token'])->not->toBe($result['raw_token']);
    get("/invitations/{$result['raw_token']}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'invalid'));
    get("/invitations/{$resent['raw_token']}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'pending'));
    assertDatabaseHas('audit_logs', [
        'action' => 'members.invitation_resent',
        'auditable_id' => $invitation->getKey(),
    ]);

    config(['platform.invitation_resend_per_email_per_hour' => 1]);
    inv19ActingOwner($business, $owner);
    postJson("/businesses/{$business->getKey()}/invitations/{$invitation->getKey()}/resend")
        ->assertUnprocessable()->assertJsonValidationErrors('invitation');
});

// F19.8 — provisioning handoff checklist.
it('shows the real-state setup checklist and pending invitations in the console without any token', function () {
    [$business, $owner] = inv19Shop();
    inv19Invite($business, $owner, 'pending@example.com');

    $platformOwner = actingAsOwner();
    $platformOwner->forceFill(['is_platform_owner' => true])->save();
    actingAs($platformOwner->fresh());

    $response = get("/platform/shops/{$business->getKey()}");

    $response->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Platform/Shops/Show')
            ->has('setupSteps', 7)
            ->where('setupSteps.0.key', 'owner_account')
            ->where('setupSteps.0.done', true)
            ->where('setupSteps.1.key', 'shop_address')
            ->where('setupSteps.1.done', true)
            ->where('setupSteps.5.key', 'invitations_pending')
            ->where('setupSteps.5.done', false)
            ->where('setupSteps.5.detail', '1')
            ->where('pendingInvitations.0.email', 'pending@example.com'));

    expect($response->getContent())->not->toContain('token_hash');
});
