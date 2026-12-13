<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withSession;
use function Pest\Laravel\withUnencryptedCookie;

uses(RefreshDatabase::class);

// Two-factor challenge, recovery codes, disable, re-enroll,
// remember-me (F2.2 / E2.2). Same database-session-driver note as
// TwoFactorEnrollmentTest: the suite's default session driver is
// `array`, so the driver switch must be declared in THIS file too —
// a beforeEach in the enrollment file does not apply here. The
// login/session helpers live there and are reused (Pest loads every
// test file into one process).
beforeEach(function (): void {
    config(['session.driver' => 'database']);
});

it('challenges a 2fa user after login and lets the code through to the intended url', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    enableTwoFactorFor($user);

    // Start at a protected page so the intended URL is remembered.
    get('/profile')->assertRedirect('/login');

    login2fa($user)->assertRedirect(route('two_factor.challenge'));

    carry2faSession(sessionId2faFor($user));

    get('/profile')->assertRedirect(route('two_factor.challenge'));

    post('/two-factor/challenge', ['code' => nextTwoFactorCode($user)])
        ->assertRedirect('/profile');
    // Phase 21: satisfying 2FA rotates the session id; the
    // browser receives the new cookie — carry it like one.
    carry2faSession(sessionId2faFor($user));

    get('/profile')->assertOk();
});

it('rejects a wrong challenge code and keeps the challenge', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    enableTwoFactorFor($user);

    login2fa($user)->assertRedirect(route('two_factor.challenge'));

    carry2faSession(sessionId2faFor($user));

    $code = twoFactorService()->currentCode($user->fresh());
    $wrong = $code === '000000' ? '000001' : '000000';

    post('/two-factor/challenge', ['code' => $wrong])
        ->assertSessionHasErrors('code');

    get('/profile')->assertRedirect(route('two_factor.challenge'));

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.two_factor_challenge_failed',
        'user_id' => $user->id,
    ]);
});

it('throttles the challenge after 5 wrong codes', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    enableTwoFactorFor($user);

    login2fa($user)->assertRedirect(route('two_factor.challenge'));
    carry2faSession(sessionId2faFor($user));

    $code = twoFactorService()->currentCode($user->fresh());
    $wrong = $code === '000000' ? '000001' : '000000';

    // Five wrong attempts are plain failures.
    for ($i = 0; $i < 5; $i++) {
        post('/two-factor/challenge', ['code' => $wrong])
            ->assertSessionHasErrors('code');
    }

    // The sixth attempt is locked out, even with a correct code.
    post('/two-factor/challenge', ['code' => $code])
        ->assertSessionHasErrors('code');

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.two_factor_challenge_locked',
        'user_id' => $user->id,
    ]);
});

it('rejects a replayed challenge code', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    enableTwoFactorFor($user);

    login2fa($user)->assertRedirect(route('two_factor.challenge'));
    carry2faSession(sessionId2faFor($user));

    $code = nextTwoFactorCode($user);

    post('/two-factor/challenge', ['code' => $code])->assertRedirect('/businesses');

    // A fresh challenge: log out and in again, then present the same
    // code — its counter is no longer newer than the last accepted one.
    post('/logout')->assertRedirect('/');
    login2fa($user)->assertRedirect(route('two_factor.challenge'));
    carry2faSession(sessionId2faFor($user));

    post('/two-factor/challenge', ['code' => $code])
        ->assertSessionHasErrors('code');
});

it('accepts a recovery code once and then refuses it', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    $codes = enableTwoFactorFor($user);
    $recoveryCode = $codes[0];

    login2fa($user)->assertRedirect(route('two_factor.challenge'));
    carry2faSession(sessionId2faFor($user));

    post('/two-factor/challenge', ['code' => $recoveryCode])
        ->assertRedirect('/businesses');

    expect($user->fresh()->two_factor_recovery_codes)->toHaveCount(7);

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.two_factor_recovery_code_used',
        'user_id' => $user->id,
    ]);

    // The same recovery code is spent: a fresh challenge refuses it.
    post('/logout')->assertRedirect('/');
    login2fa($user)->assertRedirect(route('two_factor.challenge'));
    carry2faSession(sessionId2faFor($user));

    post('/two-factor/challenge', ['code' => $recoveryCode])
        ->assertSessionHasErrors('code');
});

it('disables 2fa with the current password and logs in without a challenge after', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    enableTwoFactorFor($user);

    login2fa($user)->assertRedirect(route('two_factor.challenge'));
    carry2faSession(sessionId2faFor($user));

    post('/two-factor/challenge', ['code' => nextTwoFactorCode($user)])
        ->assertRedirect('/businesses');
    // Phase 21: satisfying 2FA rotates the session id; the
    // browser receives the new cookie — carry it like one.
    carry2faSession(sessionId2faFor($user));

    get('/two-factor')->assertOk()->assertInertia(
        fn ($page) => $page
            ->component('TwoFactor/Manage')
            ->where('enabled', true)
            ->where('recoveryCodesRemaining', 8),
    );

    post('/two-factor/disable', ['current_password' => 'secret123'])
        ->assertRedirect(route('two_factor.manage'));

    $fresh = $user->fresh();

    expect($fresh->two_factor_secret)->toBeNull()
        ->and($fresh->two_factor_confirmed_at)->toBeNull()
        ->and($fresh->two_factor_recovery_codes)->toBeNull();

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.two_factor_disabled',
        'user_id' => $user->id,
    ]);

    post('/logout')->assertRedirect('/');
    login2fa($user)->assertRedirect('/businesses');
});

it('refuses to disable 2fa with a wrong current password', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    enableTwoFactorFor($user);

    actingAs($user);
    withSession([TwoFactorService::CHALLENGE_SESSION_KEY => time()]);

    post('/two-factor/disable', ['current_password' => 'wrong-password'])
        ->assertSessionHasErrors('current_password');

    expect($user->fresh()->two_factor_secret)->not->toBeNull();
});

it('re-enrolls with a fresh secret after disabling', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    enableTwoFactorFor($user);
    $oldSecret = $user->fresh()->two_factor_secret;

    login2fa($user)->assertRedirect(route('two_factor.challenge'));
    carry2faSession(sessionId2faFor($user));

    post('/two-factor/challenge', ['code' => nextTwoFactorCode($user)])
        ->assertRedirect('/businesses');
    // Phase 21: satisfying 2FA rotates the session id; the
    // browser receives the new cookie — carry it like one.
    carry2faSession(sessionId2faFor($user));

    post('/two-factor/disable', ['current_password' => 'secret123'])
        ->assertRedirect(route('two_factor.manage'));

    get('/two-factor/enroll')->assertOk();

    $newSecret = $user->fresh()->two_factor_secret;

    expect($newSecret)->not->toBeNull();
    expect($newSecret)->not->toBe($oldSecret);

    post('/two-factor/confirm', ['code' => twoFactorService()->currentCode($user->fresh())])
        ->assertOk();

    expect($user->fresh()->hasTwoFactorEnabled())->toBeTrue();
});

it('regenerates recovery codes with the current password and invalidates the old set', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    $oldCodes = enableTwoFactorFor($user);

    login2fa($user)->assertRedirect(route('two_factor.challenge'));
    carry2faSession(sessionId2faFor($user));

    post('/two-factor/challenge', ['code' => nextTwoFactorCode($user)])
        ->assertRedirect('/businesses');
    // Phase 21: satisfying 2FA rotates the session id; the
    // browser receives the new cookie — carry it like one.
    carry2faSession(sessionId2faFor($user));

    post('/two-factor/recovery-codes', ['current_password' => 'secret123'])
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('TwoFactor/RecoveryCodes')
                ->has('recoveryCodes', 8),
        );

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.two_factor_recovery_codes_regenerated',
        'user_id' => $user->id,
    ]);

    // An old code no longer works: fresh challenge, old code rejected.
    post('/logout')->assertRedirect('/');
    login2fa($user)->assertRedirect(route('two_factor.challenge'));
    carry2faSession(sessionId2faFor($user));

    post('/two-factor/challenge', ['code' => $oldCodes[0]])
        ->assertSessionHasErrors('code');
});

it('remember-me does not bypass the challenge', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    enableTwoFactorFor($user);

    // Log in WITH "remember me" and capture the recaller cookie the
    // response sets (already encrypted — send it back unencrypted).
    $login = post('/login', [
        'email' => $user->email,
        'password' => 'secret123',
        'remember' => true,
    ])->assertRedirect(route('two_factor.challenge'));

    $recallerName = 'remember_web_'.sha1(SessionGuard::class);
    // Cookie objects keep the name in a protected property, so match
    // with a closure — firstWhere('name', ...) cannot see it.
    $recallerValue = collect($login->baseResponse->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === $recallerName)
        ?->getValue();

    expect($recallerValue)->not->toBeNull();

    // Present ONLY the recaller cookie, as a returning device would:
    // the guard restores the user into a fresh session, which has no
    // challenge flag — so the protected route still challenges.
    Auth::forgetGuards();
    app()->forgetInstance('session');
    app()->forgetInstance('session.store');
    withUnencryptedCookie($recallerName, $recallerValue);

    get('/profile')->assertRedirect(route('two_factor.challenge'));
});

it('a guest cannot reach the 2fa pages', function (): void {
    get('/two-factor/enroll')->assertRedirect('/login');
    get('/two-factor/challenge')->assertRedirect('/login');
    get('/two-factor')->assertRedirect('/login');
});
