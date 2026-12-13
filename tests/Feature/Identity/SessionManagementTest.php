<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withCookie;
use function Pest\Laravel\withUnencryptedCookie;

uses(RefreshDatabase::class);

// Session management (F2.1 / E2.1): list, revoke, revoked session cannot
// continue. The suite's default session driver is `array` (no rows are
// written), so these tests switch to the `database` driver first.
//
// Two test-client facts shape these tests (verified against the framework
// source, not assumed):
// - The test client does NOT persist cookies between requests. The session
//   cookie must be carried explicitly with `withCookie()`, which takes
//   the RAW session id — the client encrypts it for the request.
// - The session store is a singleton in the test application, so after
//   the first request starts it, later requests in the same test keep
//   the first request's session data in memory — the cookie is never
//   re-read (verified by experiment: the request's session had the
//   cookie's id while `session()` returned a different, unstarted
//   store). A second device's cookie therefore cannot be exercised
//   through the test HTTP client in the same test. The revoked-session
//   test below verifies the exact mechanism the server uses instead:
//   a fresh Store reading the database handler with the revoked
//   cookie finds no login key, so the guard cannot authenticate it.

beforeEach(function (): void {
    config(['session.driver' => 'database']);
});

/** Log in through the real endpoint; returns the session id. */
function loginViaHttp(User $user, string $password = 'secret123'): string
{
    post('/login', ['email' => $user->email, 'password' => $password])
        ->assertRedirect('/businesses');

    $id = DB::table('sessions')->where('user_id', $user->id)->value('id');

    expect($id)->not->toBeNull();

    return $id;
}

/** Carry a session id as the session cookie for all later requests. */
function carrySession(string $sessionId): void
{
    withCookie(config('session.cookie'), $sessionId);
}

/** Insert a second session row for the user, as if from another device. */
function seedOtherSession(User $user, string $id): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => '203.0.113.5',
        'user_agent' => 'TestBrowser/1.0',
        // A real session payload, exactly as the database handler stores
        // it: base64_encode(serialize($attributes)). The guard reads the
        // login key for the user id.
        'payload' => base64_encode(serialize([
            'login_web_'.sha1(SessionGuard::class) => $user->id,
        ])),
        // An hour old, so list ordering (last_activity desc) is stable:
        // the current session is always first.
        'last_activity' => now()->subHour()->timestamp,
    ]);
}

it('lists the user sessions with ip, agent and last activity', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    $sessionId = loginViaHttp($user);
    carrySession($sessionId);

    $otherId = Str::random(40);
    seedOtherSession($user, $otherId);

    get('/sessions')->assertOk()->assertInertia(
        fn ($page) => $page
            ->component('Sessions/Index')
            ->has('sessions', 2)
            ->where('sessions.0.id', $sessionId)
            ->where('sessions.0.is_current', true)
            ->where('sessions.1.id', $otherId)
            ->where('sessions.1.ip_address', '203.0.113.5')
            ->where('sessions.1.is_current', false),
    );
});

it('revokes another session and audits the revocation', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    $sessionId = loginViaHttp($user);
    carrySession($sessionId);

    $otherId = Str::random(40);
    seedOtherSession($user, $otherId);

    delete("/sessions/{$otherId}")
        ->assertSessionHas('success');

    assertDatabaseMissing('sessions', ['id' => $otherId]);
    assertDatabaseHas('audit_logs', [
        'action' => 'auth.session_revoked',
        'user_id' => $user->id,
    ]);
});

it('refuses to revoke the current session', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    $sessionId = loginViaHttp($user);
    carrySession($sessionId);

    delete("/sessions/{$sessionId}")
        ->assertSessionHasErrors('session');

    assertDatabaseHas('sessions', ['id' => $sessionId]);
});

it('refuses to revoke a session that belongs to another user', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    $other = createUser();
    $sessionId = loginViaHttp($user);
    carrySession($sessionId);

    $otherId = Str::random(40);
    seedOtherSession($other, $otherId);

    delete("/sessions/{$otherId}")
        ->assertSessionHasErrors('session');

    assertDatabaseHas('sessions', ['id' => $otherId]);
});

/**
 * What the server does with a session cookie: a fresh Store, started
 * from the database handler, reads the row for the cookie's id.
 */
function sessionFromCookie(string $sessionId): Store
{
    $handler = new DatabaseSessionHandler(DB::connection(), 'sessions', 120, app());
    $store = new Store(config('session.cookie'), $handler);
    $store->setId($sessionId);
    $store->start();

    return $store;
}

function loginKey(): string
{
    return 'login_web_'.sha1(SessionGuard::class);
}

it('a revoked session cannot continue using protected endpoints', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    $sessionId = loginViaHttp($user);
    carrySession($sessionId);

    // A second device's session, built with a real payload.
    $otherId = Str::random(40);
    seedOtherSession($user, $otherId);

    // Before revocation, the other session's cookie resolves to the user.
    expect(sessionFromCookie($otherId)->get(loginKey()))->toBe($user->id);

    // Revoke it from the current session.
    delete("/sessions/{$otherId}")->assertSessionHas('success');
    assertDatabaseMissing('sessions', ['id' => $otherId]);

    // After revocation, the same cookie yields an empty session: the
    // guard finds no login key, so the user is a guest and protected
    // endpoints redirect to /login (the guest redirect itself is proven
    // by the guest-protection test in AuthenticationTest).
    expect(sessionFromCookie($otherId)->get(loginKey()))->toBeNull();
});

it('revoking a session also kills its remember-me recaller', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);

    // Log in WITH "remember me" and capture the recaller cookie the
    // response sets (already encrypted — send it back unencrypted).
    $login = post('/login', [
        'email' => $user->email,
        'password' => 'secret123',
        'remember' => true,
    ])->assertRedirect('/businesses');

    $recallerName = 'remember_web_'.sha1(SessionGuard::class);
    // Cookie objects keep the name in a protected property, so match
    // with a closure — firstWhere('name', ...) cannot see it.
    $recallerValue = collect($login->baseResponse->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === $recallerName)
        ?->getValue();

    expect($recallerValue)->not->toBeNull();

    $sessionId = DB::table('sessions')->where('user_id', $user->id)->value('id');
    carrySession($sessionId);

    // A second device's session.
    $otherId = Str::random(40);
    seedOtherSession($user, $otherId);

    // Revoke it from the current session.
    delete("/sessions/{$otherId}")->assertSessionHas('success');

    // The revoked device presents its (now row-less) session cookie AND
    // its recaller cookie. Without the remember-token rotation the
    // guard would fall back to the recaller and silently log it back
    // in; with the rotation the recaller is dead and the request is a
    // guest. Fresh guard + fresh session store so the request resolves
    // its user from the cookies, not from the test's cached state.
    Auth::forgetGuards();
    app()->forgetInstance('session');
    app()->forgetInstance('session.store');
    carrySession($otherId);
    withUnencryptedCookie($recallerName, $recallerValue);

    get('/profile')->assertRedirect('/login');
});
