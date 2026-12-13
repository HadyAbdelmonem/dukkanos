<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\Totp;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withCookie;

uses(RefreshDatabase::class);

// Two-factor enrollment (F2.2 / E2.2). The suite's default session
// driver is `array`, so these tests switch to the `database` driver:
// enrollment and challenge span several HTTP requests and the session
// (including the challenge flag) must persist between them. The
// helpers below have 2FA-specific names: SessionManagementTest already
// defines loginViaHttp/carrySession, and Pest loads every test file
// into one process.

beforeEach(function (): void {
    config(['session.driver' => 'database']);
});

function twoFactorService(): TwoFactorService
{
    return app(TwoFactorService::class);
}

/** Enroll + confirm a user through the service; returns the 8 codes. */
/** @return array<int, string> */
function enableTwoFactorFor(User $user): array
{
    $service = twoFactorService();
    $service->beginEnrollment($user);
    $codes = $service->confirmEnrollment($user->fresh(), $service->currentCode($user->fresh()));

    expect($codes)->not->toBeNull();

    // Confirming sets the session challenge flag (the user just proved
    // possession). A test that then logs in over HTTP must start from a
    // clean session — otherwise the singleton session store leaks the
    // flag into the login request and the challenge is skipped (the
    // F2.1 session-singleton lesson). Forget it here; the challenge
    // flow under test sets it again through the real endpoint.
    session()->forget(TwoFactorService::CHALLENGE_SESSION_KEY);

    return $codes;
}

/**
 * The TOTP code for the NEXT 30-second window. A challenge after
 * enrollment must use this, not the current code: confirming
 * enrollment consumes the current window's counter (the replay
 * guard), so presenting the same code again is correctly rejected.
 * The ±1-step window accepts the next window's code while the
 * current counter is still this window or the next.
 */
function nextTwoFactorCode(User $user): string
{
    $secret = $user->fresh()->two_factor_secret;

    return Totp::codeForCounter($secret, (int) floor(time() / Totp::STEP_SECONDS) + 1);
}

/** @return TestResponse<RedirectResponse> */
function login2fa(User $user, string $password = 'secret123'): TestResponse
{
    return post('/login', ['email' => $user->email, 'password' => $password]);
}

function sessionId2faFor(User $user): string
{
    // Phase 21: satisfying 2FA rotates the session id and the
    // pre-rotation row may still be present in the test store;
    // the current store id is the live one (the browser's new
    // cookie).
    $current = session()->getId();

    if ($current !== '' && DB::table('sessions')
        ->where('id', $current)->where('user_id', $user->id)->exists()) {
        return $current;
    }

    $id = DB::table('sessions')->where('user_id', $user->id)->value('id');

    expect($id)->not->toBeNull();

    return $id;
}

function carry2faSession(string $sessionId): void
{
    withCookie(config('session.cookie'), $sessionId);
}

it('shows the enroll page and stores the secret encrypted, unconfirmed', function (): void {
    $user = createUser();

    actingAs($user);

    get('/two-factor/enroll')->assertOk()->assertInertia(
        fn ($page) => $page
            ->component('TwoFactor/Enroll')
            ->has('qrUrl')
            ->has('secret')
            ->where('qrUrl', fn (string $url) => str_starts_with($url, 'otpauth://totp/Dukkan:')),
    );

    $fresh = $user->fresh();

    expect($fresh->two_factor_secret)->not->toBeNull()
        ->and($fresh->two_factor_confirmed_at)->toBeNull();

    // The raw stored value is ciphertext, never the plaintext secret.
    $raw = DB::table('users')->where('id', $user->id)->value('two_factor_secret');

    expect($raw)->not->toBe($fresh->two_factor_secret);
});

it('confirms enrollment with the current code and renders the recovery codes once', function (): void {
    $user = createUser();
    actingAs($user);

    get('/two-factor/enroll')->assertOk();

    $secret = $user->fresh()->two_factor_secret;
    $code = twoFactorService()->currentCode($user->fresh());

    post('/two-factor/confirm', ['code' => $code])
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('TwoFactor/RecoveryCodes')
                ->has('recoveryCodes', 8),
        )
        // The recovery-codes response must not contain the TOTP secret.
        ->assertDontSee($secret);

    $fresh = $user->fresh();

    expect($fresh->two_factor_confirmed_at)->not->toBeNull()
        ->and($fresh->two_factor_recovery_codes)->toHaveCount(8)
        ->and($fresh->two_factor_last_verified_at)->not->toBeNull();

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.two_factor_enabled',
        'user_id' => $user->id,
    ]);
});

it('rejects a wrong confirmation code', function (): void {
    $user = createUser();
    actingAs($user);

    get('/two-factor/enroll')->assertOk();

    $code = twoFactorService()->currentCode($user->fresh());
    $wrong = $code === '000000' ? '000001' : '000000';

    post('/two-factor/confirm', ['code' => $wrong])
        ->assertSessionHasErrors('code');

    expect($user->fresh()->two_factor_confirmed_at)->toBeNull();
});

it('rejects an expired confirmation code', function (): void {
    $user = createUser();
    actingAs($user);

    get('/two-factor/enroll')->assertOk();

    $secret = $user->fresh()->two_factor_secret;
    $expired = Totp::codeForCounter($secret, (int) floor((time() - 120) / 30));

    post('/two-factor/confirm', ['code' => $expired])
        ->assertSessionHasErrors('code');

    expect($user->fresh()->two_factor_confirmed_at)->toBeNull();
});

it('rejects a replayed confirmation code', function (): void {
    $user = createUser();
    actingAs($user);

    get('/two-factor/enroll')->assertOk();

    $code = twoFactorService()->currentCode($user->fresh());

    post('/two-factor/confirm', ['code' => $code])->assertOk();

    // Second confirm with the same code fails: enrollment is already
    // confirmed. (The counter guard itself is proven at the Totp level
    // in TotpTest and through the challenge in TwoFactorChallengeTest:
    // for an unconfirmed user the last-verified counter is always null,
    // so the already-confirmed guard is the one that fires here.)
    post('/two-factor/confirm', ['code' => $code])
        ->assertSessionHasErrors('code');
});

it('redirects an owner without 2fa to enrollment on login and on protected routes', function (): void {
    $owner = createUser(['password' => Hash::make('secret123')]);
    createBusinessFor($owner);

    login2fa($owner)->assertRedirect(route('two_factor.enroll'));

    actingAs($owner);

    get('/profile')->assertRedirect(route('two_factor.enroll'));
    get('/sessions')->assertRedirect(route('two_factor.enroll'));
});

it('lets an owner without 2fa log in normally when enforcement is off', function (): void {
    config(['two_factor.owner_enforced' => false]);

    $owner = createUser(['password' => Hash::make('secret123')]);
    $business = createBusinessFor($owner);

    login2fa($owner)->assertRedirect("/businesses/{$business->getKey()}/dashboard");

    actingAs($owner);

    get('/profile')->assertOk();
});

it('lets a non-owner without 2fa log in normally', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);

    login2fa($user)->assertRedirect('/businesses');

    actingAs($user);

    get('/profile')->assertOk();
});
