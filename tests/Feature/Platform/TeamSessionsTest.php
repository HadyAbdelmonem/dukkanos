<?php

declare(strict_types=1);

use App\Modules\Business\Actions\RevokeMemberSessionsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\LoginHistoryRecorder;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withCookie;
use function Pest\Laravel\withServerVariables;
use function Pest\Laravel\withUnencryptedCookie;

uses(RefreshDatabase::class);

/**
 * Phase 21 acceptance pack (Appendix B E21.1–E21.4 + F21.3/F21.5
 * adversarial privacy cases, P21-ADR-01/02). The rendered
 * two-browser gate is NOT claimed here.
 *
 * @return array{0: Business, 1: User}
 */
function ts21Shop(string $slug = 'team-shop'): array
{
    $owner = createUser(['name' => 'صاحب المحل', 'email' => "owner@{$slug}.test"]);
    $business = createBusinessFor($owner, ['name' => 'محل الفريق', 'subdomain' => $slug]);

    return [$business, $owner];
}

/** Act as the shop owner with 2FA satisfied (business routes). */
function ts21ActingOwner(User $owner): void
{
    $service = app(TwoFactorService::class);

    if (! $owner->fresh()->hasTwoFactorEnabled()) {
        $service->beginEnrollment($owner);
        $service->confirmEnrollment($owner->fresh(), $service->currentCode($owner->fresh()));
    }

    actingAs($owner->fresh());
}

const TS21_CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

const TS21_SAFARI_IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

/** Insert a live session row as if from another device. */
function ts21SeedSession(User $user, string $id, string $ip = '203.0.113.5', string $ua = TS21_CHROME_WINDOWS, int $minutesAgo = 5): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => $ip,
        'user_agent' => $ua,
        'payload' => base64_encode(serialize([
            'login_web_'.sha1(SessionGuard::class) => $user->id,
        ])),
        'last_activity' => now()->subMinutes($minutesAgo)->timestamp,
    ]);
}

/** @param array<string, mixed> $extra */
function ts21SeedHistory(User $user, ?Business $business, string $sessionId, array $extra = []): LoginHistory
{
    return LoginHistory::create(array_merge([
        'user_id' => $user->id,
        'business_id' => $business?->getKey(),
        'session_id_hash' => LoginHistory::hashSessionId($sessionId),
        'ip_address' => '203.0.113.5',
        'user_agent' => TS21_CHROME_WINDOWS,
        'device_type' => 'desktop',
        'browser' => 'chrome',
        'os' => 'windows',
        'is_new_device' => false,
        'two_factor_required' => false,
        'two_factor_satisfied_at' => now()->subHour(),
        'logged_in_at' => now()->subHour(),
    ], $extra));
}

function ts21Reference(string $sessionId): string
{
    return substr(LoginHistory::hashSessionId($sessionId), 0, 16);
}

function ts21SessionsUrl(Business $business, BusinessMember $member): string
{
    return "/businesses/{$business->getKey()}/members/{$member->getKey()}/sessions";
}

// E21.1 — team screen scope.
it('shows the team with session counts and last activity to the owner; cashier and foreign owner see nothing', function (): void {
    [$business, $owner] = ts21Shop();
    $cashier = createUser(['name' => 'الكاشير', 'email' => 'cashier@team.test']);
    $cashierMember = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $sessionId = Str::random(40);
    ts21SeedSession($cashier, $sessionId);
    ts21SeedHistory($cashier, $business, $sessionId);

    ts21ActingOwner($owner);

    get("/businesses/{$business->getKey()}/members")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Members/Index')
            ->where('members.1.user.email', 'cashier@team.test')
            ->where('members.1.active_sessions', 1)
            ->where('members.1.can_view_sessions', true)
            ->where('members.1.last_activity_at', fn ($value) => $value !== null));

    // Cashier: no team screen, no sessions screen, no revoke.
    actingAs($cashier);
    get("/businesses/{$business->getKey()}/members")->assertForbidden();
    get(ts21SessionsUrl($business, $cashierMember))->assertForbidden();
    delete(ts21SessionsUrl($business, $cashierMember).'/'.ts21Reference($sessionId))
        ->assertForbidden();
    assertDatabaseHas('sessions', ['id' => $sessionId]);

    // Owner of another shop: the business itself 404s.
    [$otherBusiness, $otherOwner] = ts21Shop('other-shop');
    ts21ActingOwner($otherOwner);
    get(ts21SessionsUrl($business, $cashierMember))->assertNotFound();

    // A member id from another shop under this shop 404s too.
    $foreignMember = BusinessMember::query()
        ->where('business_id', $otherBusiness->getKey())->firstOrFail();
    ts21ActingOwner($owner);
    get(ts21SessionsUrl($business, $foreignMember))->assertNotFound();
});

// E21.2 — session listing with device + history, no raw id/UA.
it('lists a member sessions with parsed device, start, last activity and history — never the raw session id or user agent', function (): void {
    [$business, $owner] = ts21Shop();
    $cashier = createUser(['email' => 'cashier@team.test']);
    $member = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $desktop = Str::random(40);
    $phone = Str::random(40);
    ts21SeedSession($cashier, $desktop, '203.0.113.5', TS21_CHROME_WINDOWS, 5);
    ts21SeedHistory($cashier, $business, $desktop);
    ts21SeedSession($cashier, $phone, '198.51.100.9', TS21_SAFARI_IPHONE, 2);
    ts21SeedHistory($cashier, $business, $phone, [
        'ip_address' => '198.51.100.9',
        'user_agent' => TS21_SAFARI_IPHONE,
        'device_type' => 'mobile',
        'browser' => 'safari',
        'os' => 'ios',
        'is_new_device' => true,
        'logged_in_at' => now()->subMinutes(30),
    ]);
    // An ended session stays in history only.
    $ended = Str::random(40);
    ts21SeedHistory($cashier, $business, $ended, [
        'logged_in_at' => now()->subDays(2),
        'logged_out_at' => now()->subDays(2)->addHours(3),
        'ended_reason' => LoginHistory::ENDED_LOGOUT,
    ]);

    ts21ActingOwner($owner);

    $response = get(ts21SessionsUrl($business, $member))->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Business/Members/Sessions')
        ->has('sessions', 2)
        ->where('sessions.0.device_type', 'mobile')
        ->where('sessions.0.browser', 'safari')
        ->where('sessions.0.os', 'ios')
        ->where('sessions.0.is_new_device', true)
        ->where('sessions.1.device_type', 'desktop')
        ->has('history', 3)
        ->where('retentionDays', 90));

    // Privacy: neither raw session id nor raw UA in the payload.
    $content = $response->getContent();
    expect($content)->not->toContain($desktop)
        ->and($content)->not->toContain($phone)
        ->and($content)->not->toContain('AppleWebKit');
});

// E21.3 — revocation leaves the other session working; the
// revoked device is refused on its next request; audit exists.
it('revokes one session, leaves the other working, refuses the revoked cookie and audits with reason', function (): void {
    config(['session.driver' => 'database']);
    [$business, $owner] = ts21Shop();
    $cashier = createUser(['email' => 'cashier@team.test']);
    $member = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $keep = Str::random(40);
    $kill = Str::random(40);
    ts21SeedSession($cashier, $keep);
    ts21SeedHistory($cashier, $business, $keep);
    ts21SeedSession($cashier, $kill, '198.51.100.9', TS21_SAFARI_IPHONE);
    ts21SeedHistory($cashier, $business, $kill, [
        'ip_address' => '198.51.100.9',
        'device_type' => 'mobile',
        'browser' => 'safari',
        'os' => 'ios',
    ]);

    ts21ActingOwner($owner);

    delete(ts21SessionsUrl($business, $member).'/'.ts21Reference($kill), [
        'reason' => 'هاتف مفقود',
    ])->assertSessionHas('success');

    assertDatabaseMissing('sessions', ['id' => $kill]);
    assertDatabaseHas('sessions', ['id' => $keep]);

    $history = LoginHistory::query()
        ->where('session_id_hash', LoginHistory::hashSessionId($kill))->firstOrFail();
    expect($history->ended_reason)->toBe(LoginHistory::ENDED_REVOKED_BY_TEAM)
        ->and($history->revoked_by)->toBe($owner->id)
        ->and($history->logged_out_at)->not->toBeNull();

    $audit = DB::table('audit_logs')->where('action', 'members.sessions_revoked')->first();
    expect($audit)->not->toBeNull()
        ->and((int) $audit->user_id)->toBe($owner->id)
        ->and((int) $audit->business_id)->toBe($business->getKey())
        ->and(json_decode($audit->changes, true)['reason']['new'])->toBe('هاتف مفقود')
        ->and($audit->changes)->toContain(ts21Reference($kill))
        ->and($audit->changes)->not->toContain($kill);

    // The kept session still resolves to the user; the revoked
    // cookie resolves to a guest (refused on its next request).
    $handler = new DatabaseSessionHandler(DB::connection(), 'sessions', 120, app());
    $loginKey = 'login_web_'.sha1(SessionGuard::class);

    $keptStore = new Store(config('session.cookie'), $handler);
    $keptStore->setId($keep);
    $keptStore->start();
    expect($keptStore->get($loginKey))->toBe($cashier->id);

    Auth::forgetGuards();
    app()->forgetInstance('session');
    app()->forgetInstance('session.store');
    withCookie(config('session.cookie'), $kill);
    get('/profile')->assertRedirect('/login');
});

// Revoke-all is shop-scoped; remember-me cannot resurrect.
it('revoke-all kills only this shop sessions and rotates the remember token', function (): void {
    [$business, $owner] = ts21Shop();
    [$otherBusiness] = ts21Shop('second-shop');
    $cashier = createUser(['email' => 'cashier@team.test', 'remember_token' => Str::random(60)]);
    $member = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    addMemberWithRole($cashier, $otherBusiness, RoleTemplates::TEMPLATE_CASHIER);
    $oldToken = $cashier->remember_token;

    $here = Str::random(40);
    $there = Str::random(40);
    ts21SeedSession($cashier, $here);
    ts21SeedHistory($cashier, $business, $here);
    ts21SeedSession($cashier, $there);
    ts21SeedHistory($cashier, $otherBusiness, $there);

    ts21ActingOwner($owner);
    post(ts21SessionsUrl($business, $member).'/revoke-all')
        ->assertSessionHas('success');

    assertDatabaseMissing('sessions', ['id' => $here]);
    assertDatabaseHas('sessions', ['id' => $there]);
    expect($cashier->fresh()->remember_token)->not->toBe($oldToken);
});

// Cross-shop privacy: another shop's activity is invisible and
// unrevocable here; unattributed multi-shop sessions too.
it('never shows or revokes sessions attributed to another shop', function (): void {
    [$business, $owner] = ts21Shop();
    [$otherBusiness, $otherOwner] = ts21Shop('second-shop');
    $cashier = createUser(['email' => 'cashier@team.test']);
    $member = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    addMemberWithRole($cashier, $otherBusiness, RoleTemplates::TEMPLATE_CASHIER);

    $foreign = Str::random(40);
    $unattributed = Str::random(40);
    $legacy = Str::random(40);
    ts21SeedSession($cashier, $foreign, '192.0.2.77');
    ts21SeedHistory($cashier, $otherBusiness, $foreign, ['ip_address' => '192.0.2.77']);
    ts21SeedSession($cashier, $unattributed, '192.0.2.78');
    ts21SeedHistory($cashier, null, $unattributed, ['ip_address' => '192.0.2.78']);
    ts21SeedSession($cashier, $legacy, '192.0.2.79');

    ts21ActingOwner($owner);
    $response = get(ts21SessionsUrl($business, $member))->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('sessions', 0)
        ->has('history', 0));
    expect($response->getContent())->not->toContain('192.0.2.77')
        ->and($response->getContent())->not->toContain('192.0.2.78');

    // Forged/foreign reference: not found, nothing deleted.
    delete(ts21SessionsUrl($business, $member).'/'.ts21Reference($foreign))
        ->assertSessionHasErrors('session');
    assertDatabaseHas('sessions', ['id' => $foreign]);

    // The other shop's owner does see his shop's session.
    $otherMember = BusinessMember::query()
        ->where('business_id', $otherBusiness->getKey())
        ->where('user_id', $cashier->id)->firstOrFail();
    ts21ActingOwner($otherOwner);
    get(ts21SessionsUrl($otherBusiness, $otherMember))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('sessions', 1)->has('history', 1));
});

// Sole-shop member: unattributed + legacy sessions are visible.
it('shows unattributed and legacy sessions when this is the member only shop', function (): void {
    [$business, $owner] = ts21Shop();
    $cashier = createUser(['email' => 'cashier@team.test']);
    $member = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $unattributed = Str::random(40);
    $legacy = Str::random(40);
    ts21SeedSession($cashier, $unattributed);
    ts21SeedHistory($cashier, null, $unattributed);
    ts21SeedSession($cashier, $legacy, '198.51.100.9', TS21_SAFARI_IPHONE);

    ts21ActingOwner($owner);
    get(ts21SessionsUrl($business, $member))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('sessions', 2));
});

// E21.4 — guardrails.
it('refuses revoking own current session and the platform owner sessions, with messages', function (): void {
    [$business, $owner] = ts21Shop();
    $ownerMember = BusinessMember::query()
        ->where('business_id', $business->getKey())
        ->where('user_id', $owner->id)->firstOrFail();

    $currentId = Str::random(40);
    ts21SeedSession($owner, $currentId);
    ts21SeedHistory($owner, $business, $currentId);
    $otherId = Str::random(40);
    ts21SeedSession($owner, $otherId);
    ts21SeedHistory($owner, $business, $otherId);

    // Named directly, the current session is refused with a
    // message (the actingAs test store cannot present a real
    // current database session, so the guardrail is exercised
    // through the action the endpoint calls).
    $action = app(RevokeMemberSessionsAction::class);
    try {
        $action($business, $owner, $ownerMember, ts21Reference($currentId), null, $currentId);
        throw new RuntimeException('Current session revocation was not refused.');
    } catch (ValidationException $e) {
        expect($e->errors()['session'][0])
            ->toBe(trans('members.session_current_cannot_revoke'));
    }
    assertDatabaseHas('sessions', ['id' => $currentId]);

    // Revoke-all excludes the current session, kills the other.
    $revoked = $action($business, $owner, $ownerMember, null, null, $currentId);
    expect($revoked)->toBe(1);
    assertDatabaseHas('sessions', ['id' => $currentId]);
    assertDatabaseMissing('sessions', ['id' => $otherId]);

    ts21ActingOwner($owner);

    // Platform owner as a member: screen hidden, revoke refused.
    $platformOwner = User::factory()->platformOwner()->create(['email' => 'platform@team.test']);
    $platformMember = addMemberWithRole($platformOwner, $business, RoleTemplates::TEMPLATE_MANAGER);
    $platformSession = Str::random(40);
    ts21SeedSession($platformOwner, $platformSession);
    ts21SeedHistory($platformOwner, null, $platformSession);

    get(ts21SessionsUrl($business, $platformMember))->assertForbidden();
    delete(ts21SessionsUrl($business, $platformMember).'/'.ts21Reference($platformSession))
        ->assertSessionHasErrors('session');
    assertDatabaseHas('sessions', ['id' => $platformSession]);
});

// Manager authority: view + revoke staff, never the owner.
it('lets a manager view and revoke staff sessions but not the owner sessions', function (): void {
    [$business, $owner] = ts21Shop();
    $manager = createUser(['email' => 'manager@team.test']);
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);
    $cashier = createUser(['email' => 'cashier@team.test']);
    $cashierMember = addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    $ownerMember = BusinessMember::query()
        ->where('business_id', $business->getKey())
        ->where('user_id', $owner->id)->firstOrFail();

    $cashierSession = Str::random(40);
    ts21SeedSession($cashier, $cashierSession);
    ts21SeedHistory($cashier, $business, $cashierSession);
    $ownerSession = Str::random(40);
    ts21SeedSession($owner, $ownerSession);
    ts21SeedHistory($owner, $business, $ownerSession);

    actingAs($manager);
    get(ts21SessionsUrl($business, $cashierMember))->assertOk();
    delete(ts21SessionsUrl($business, $cashierMember).'/'.ts21Reference($cashierSession))
        ->assertSessionHas('success');
    assertDatabaseMissing('sessions', ['id' => $cashierSession]);

    delete(ts21SessionsUrl($business, $ownerMember).'/'.ts21Reference($ownerSession))
        ->assertForbidden();
    assertDatabaseHas('sessions', ['id' => $ownerSession]);
});

// F21.3 — real sign-in writes attributed history; logout closes.
it('records login history on shop sign-in with device parsing and closes it on logout', function (): void {
    config(['session.driver' => 'database']);
    [$business] = ts21Shop();
    $cashier = createUser([
        'email' => 'cashier@team.test',
        'password' => Hash::make('secret123'),
    ]);
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    withServerVariables([
        'REMOTE_ADDR' => '203.0.113.5',
        'HTTP_USER_AGENT' => TS21_SAFARI_IPHONE,
    ]);
    post("/s/{$business->subdomain}/login", [
        'email' => 'cashier@team.test',
        'password' => 'secret123',
    ])->assertRedirect();

    $row = LoginHistory::query()->where('user_id', $cashier->id)->sole();
    expect($row->business_id)->toBe($business->getKey())
        ->and($row->ip_address)->toBe('203.0.113.5')
        ->and($row->device_type)->toBe('mobile')
        ->and($row->browser)->toBe('safari')
        ->and($row->os)->toBe('ios')
        ->and($row->is_new_device)->toBeTrue()
        ->and($row->two_factor_required)->toBeFalse()
        ->and($row->logged_out_at)->toBeNull()
        ->and(strlen($row->session_id_hash))->toBe(64);

    // The stored hash matches the live session; raw id nowhere.
    $sessionId = DB::table('sessions')->where('user_id', $cashier->id)->value('id');
    expect($row->session_id_hash)->toBe(LoginHistory::hashSessionId($sessionId));

    withCookie(config('session.cookie'), $sessionId);
    post('/logout')->assertRedirect('/');

    $row->refresh();
    expect($row->ended_reason)->toBe(LoginHistory::ENDED_LOGOUT)
        ->and($row->logged_out_at)->not->toBeNull();
});

// F21.5 — new-device flag scope and 30-day window.
it('flags new IP or device within 30 days and not a seen device', function (): void {
    [$business] = ts21Shop();
    $cashier = createUser(['email' => 'cashier@team.test']);
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    $recorder = app(LoginHistoryRecorder::class);

    $first = $recorder->record($cashier, Str::random(40), '203.0.113.5', TS21_CHROME_WINDOWS, $business);
    $seen = $recorder->record($cashier, Str::random(40), '203.0.113.5', TS21_CHROME_WINDOWS, $business);
    $newIp = $recorder->record($cashier, Str::random(40), '198.51.100.9', TS21_CHROME_WINDOWS, $business);
    $newDevice = $recorder->record($cashier, Str::random(40), '203.0.113.5', TS21_SAFARI_IPHONE, $business);

    expect($first->is_new_device)->toBeTrue()
        ->and($seen->is_new_device)->toBeFalse()
        ->and($newIp->is_new_device)->toBeTrue()
        ->and($newDevice->is_new_device)->toBeTrue();

    // Seen only 31 days ago counts as new again.
    LoginHistory::query()->where('user_id', $cashier->id)
        ->update(['logged_in_at' => now()->subDays(31)]);
    $again = $recorder->record($cashier, Str::random(40), '203.0.113.5', TS21_CHROME_WINDOWS, $business);
    expect($again->is_new_device)->toBeTrue();
});

// 2FA interplay: pending session recorded, challenge rotates the
// session id and stamps satisfaction.
it('records a 2FA-pending session and rotates + stamps it when the challenge passes', function (): void {
    config(['session.driver' => 'database']);
    [$business, $owner] = ts21Shop();
    $owner->forceFill(['password' => Hash::make('secret123')])->save();

    $service = app(TwoFactorService::class);
    $service->beginEnrollment($owner);
    $service->confirmEnrollment($owner->fresh(), $service->currentCode($owner->fresh()));

    // Fresh browser: enrollment left the challenge flag in the
    // test session store, and the store resolved the array
    // driver before this test set the database driver.
    Auth::forgetGuards();
    app()->forgetInstance('session');
    app()->forgetInstance('session.store');

    post('/login', ['email' => $owner->email, 'password' => 'secret123'])
        ->assertRedirect(route('two_factor.challenge'));

    $pendingId = DB::table('sessions')->where('user_id', $owner->id)->value('id');
    $row = LoginHistory::query()->where('user_id', $owner->id)->sole();
    expect($row->two_factor_required)->toBeTrue()
        ->and($row->two_factor_satisfied_at)->toBeNull()
        ->and($row->business_id)->toBe($business->getKey());

    withCookie(config('session.cookie'), $pendingId);
    post('/two-factor/challenge', [
        'code' => $service->currentCode($owner->fresh(), now()->addSeconds(30)->timestamp),
    ])->assertRedirect()->assertSessionHasNoErrors();

    // The session id rotated on the privilege change. (The old
    // row's destruction is the database handler's job in
    // production; the test store's handler cannot prove it.)
    $rotatedId = session()->getId();
    expect($rotatedId)->not->toBe($pendingId);
    assertDatabaseHas('sessions', ['id' => $rotatedId, 'user_id' => $owner->id]);

    $row->refresh();
    expect($row->two_factor_satisfied_at)->not->toBeNull()
        ->and($row->session_id_hash)->toBe(LoginHistory::hashSessionId($rotatedId));
});

// A 2FA-pending session is badged and revocable by the owner.
it('badges and revokes a session still waiting on two-factor', function (): void {
    [$business, $owner] = ts21Shop();
    $manager = createUser(['email' => 'manager@team.test']);
    $member = addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    $pending = Str::random(40);
    ts21SeedSession($manager, $pending);
    ts21SeedHistory($manager, $business, $pending, [
        'two_factor_required' => true,
        'two_factor_satisfied_at' => null,
    ]);

    ts21ActingOwner($owner);
    get(ts21SessionsUrl($business, $member))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('sessions.0.two_factor_pending', true)
            ->where('history.0.two_factor_pending', true));

    delete(ts21SessionsUrl($business, $member).'/'.ts21Reference($pending))
        ->assertSessionHas('success');
    assertDatabaseMissing('sessions', ['id' => $pending]);
});

// Retention: prune keeps 90 days, drops older.
it('prunes login history older than 90 days only', function (): void {
    [$business] = ts21Shop();
    $cashier = createUser(['email' => 'cashier@team.test']);
    ts21SeedHistory($cashier, $business, Str::random(40), [
        'logged_in_at' => now()->subDays(91),
    ]);
    ts21SeedHistory($cashier, $business, Str::random(40), [
        'logged_in_at' => now()->subDays(89),
    ]);

    artisan('login-history:prune')->assertSuccessful();

    expect(LoginHistory::query()->count())->toBe(1)
        ->and(LoginHistory::query()->sole()->logged_in_at->isAfter(now()->subDays(90)))->toBeTrue();
});

// Platform console stays metadata-only (P17-ADR-02).
it('keeps IP, device and session data out of the platform console payloads', function (): void {
    [$business] = ts21Shop();
    $cashier = createUser(['email' => 'cashier@team.test']);
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    $sessionId = Str::random(40);
    ts21SeedSession($cashier, $sessionId, '203.0.113.99');
    ts21SeedHistory($cashier, $business, $sessionId, ['ip_address' => '203.0.113.99']);

    actingAsPlatformOwner();

    foreach (['/platform', '/platform/users', "/platform/shops/{$business->getKey()}"] as $url) {
        $content = get($url)->assertOk()->getContent();
        expect($content)->not->toContain('203.0.113.99')
            ->and($content)->not->toContain($sessionId)
            ->and($content)->not->toContain(ts21Reference($sessionId))
            ->and($content)->not->toContain('AppleWebKit');
    }
});

// Self-service sessions screen unchanged in scope (own only),
// and its audit row no longer stores the raw session id.
it('keeps self revoke working and audits only the reference', function (): void {
    config(['session.driver' => 'database']);
    $user = createUser([
        'email' => 'solo@team.test',
        'password' => Hash::make('secret123'),
    ]);

    post('/login', ['email' => 'solo@team.test', 'password' => 'secret123'])
        ->assertRedirect();
    $currentId = DB::table('sessions')->where('user_id', $user->id)->value('id');
    $otherId = Str::random(40);
    ts21SeedSession($user, $otherId);
    ts21SeedHistory($user, null, $otherId);

    withCookie(config('session.cookie'), $currentId);
    delete("/sessions/{$otherId}")->assertSessionHas('success');

    assertDatabaseMissing('sessions', ['id' => $otherId]);
    $history = LoginHistory::query()
        ->where('session_id_hash', LoginHistory::hashSessionId($otherId))->firstOrFail();
    expect($history->ended_reason)->toBe(LoginHistory::ENDED_REVOKED_BY_SELF);

    $audit = DB::table('audit_logs')->where('action', 'auth.session_revoked')->first();
    expect($audit->changes)->toContain(ts21Reference($otherId))
        ->and($audit->changes)->not->toContain($otherId);
});

// Remember-me restore gets a history row (middleware recorder).
it('records history for a remember-me restored session', function (): void {
    config(['session.driver' => 'database']);
    [$business] = ts21Shop();
    $cashier = createUser([
        'email' => 'cashier@team.test',
        'password' => Hash::make('secret123'),
    ]);
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    $login = post('/login', [
        'email' => 'cashier@team.test',
        'password' => 'secret123',
        'remember' => true,
    ])->assertRedirect();

    $recallerName = 'remember_web_'.sha1(SessionGuard::class);
    $recallerValue = collect($login->baseResponse->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === $recallerName)
        ?->getValue();
    expect($recallerValue)->not->toBeNull();

    // Simulate the browser returning with only the recaller:
    // session row gone, fresh guard + session store.
    DB::table('sessions')->where('user_id', $cashier->id)->delete();
    LoginHistory::query()->where('user_id', $cashier->id)->delete();
    Auth::forgetGuards();
    app()->forgetInstance('session');
    app()->forgetInstance('session.store');
    withUnencryptedCookie($recallerName, $recallerValue);

    get('/profile')->assertOk();

    $row = LoginHistory::query()->where('user_id', $cashier->id)->sole();
    expect($row->business_id)->toBe($business->getKey())
        ->and($row->logged_out_at)->toBeNull();
});
