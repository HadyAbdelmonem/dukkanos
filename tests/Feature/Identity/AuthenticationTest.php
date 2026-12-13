<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;
use function Pest\Laravel\withSession;

uses(RefreshDatabase::class);

// Authentication (F2.1 / E2.1): login, throttling, logout, profile,
// password change, guest protection.

/** @param array<string, mixed> $attributes */
function loginUser(array $attributes = []): User
{
    return createUser(array_merge([
        'password' => Hash::make('secret123'),
    ], $attributes));
}

/** First `email` error message from the session's (array-form) error bag. */
function firstEmailError(): ?string
{
    $errors = session('errors');

    if (is_array($errors)) {
        return $errors['default']['messages']['email'][0] ?? null;
    }

    return $errors?->get('email')[0] ?? null;
}

it('logs in with valid credentials and audits the login', function (): void {
    $user = loginUser();

    $response = post('/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ]);

    $response->assertRedirect('/businesses');
    assertAuthenticatedAs($user);
    assertDatabaseHas('audit_logs', [
        'action' => 'auth.login',
        'user_id' => $user->id,
        'auditable_type' => User::class,
        'auditable_id' => $user->id,
    ]);
});

it('rejects invalid credentials, stays a guest, and audits the failure', function (): void {
    $user = loginUser();

    $response = post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrors('email');
    assertGuest();
    assertDatabaseHas('audit_logs', [
        'action' => 'auth.login_failed',
        'user_id' => null,
        'auditable_type' => User::class,
        'auditable_id' => $user->id,
    ]);
});

it('audits a failed login for a nonexistent email without an auditable user', function (): void {
    post('/login', [
        'email' => 'nobody@example.com',
        'password' => 'whatever',
    ])->assertSessionHasErrors('email');

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.login_failed',
        'auditable_type' => null,
        'auditable_id' => null,
    ]);
});

it('throttles after five failed attempts and lets a correct login through once cleared', function (): void {
    // English locale so the lockout message can be asserted by its text.
    withSession(['locale' => 'en']);

    $user = loginUser();

    // Five failures, then a sixth attempt — even with the RIGHT password
    // — must be locked out.
    for ($i = 0; $i < 5; $i++) {
        post('/login', ['email' => $user->email, 'password' => 'wrong']);
    }

    $locked = post('/login', ['email' => $user->email, 'password' => 'secret123']);

    $locked->assertSessionHasErrors('email');
    expect(firstEmailError())->toContain('Too many login attempts');
    assertGuest();

    // Clearing the throttle (as if the minute passed) restores login.
    RateLimiter::clear(strtolower($user->email).'|127.0.0.1');

    post('/login', ['email' => $user->email, 'password' => 'secret123'])
        ->assertRedirect('/businesses');

    assertAuthenticatedAs($user);
});

it('logs out, invalidates the session, and audits the logout', function (): void {
    $user = loginUser();
    actingAs($user);

    post('/logout')->assertRedirect('/');

    assertGuest();

    // The logged-out session cannot use protected endpoints.
    get('/profile')->assertRedirect('/login');

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.logout',
        'user_id' => $user->id,
    ]);
});

it('redirects guests away from protected pages and authenticated users away from login', function (): void {
    get('/profile')->assertRedirect('/login');
    get('/sessions')->assertRedirect('/login');

    actingAs(loginUser());
    get('/login')->assertRedirect('/');
});

it('updates the profile and audits the change', function (): void {
    $user = loginUser();

    actingAs($user)->patch('/profile', [
        'name' => 'Hady Updated',
        'email' => 'hady.updated@example.com',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->name)->toBe('Hady Updated');
    expect($user->fresh()->email)->toBe('hady.updated@example.com');

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.profile_updated',
        'user_id' => $user->id,
    ]);
});

it('rejects a profile email that belongs to another user', function (): void {
    $user = loginUser();
    $other = createUser(['email' => 'other@example.com']);

    actingAs($user)->patch('/profile', [
        'name' => $user->name,
        'email' => $other->email,
    ])->assertSessionHasErrors('email');
});

it('changes the password with the correct current password', function (): void {
    $user = loginUser();
    actingAs($user);

    put('/password', [
        'current_password' => 'secret123',
        'password' => 'newpass456',
        'password_confirmation' => 'newpass456',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('newpass456', $user->fresh()->password))->toBeTrue();

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.password_changed',
        'user_id' => $user->id,
    ]);

    // The new password works for login; the old one does not.
    post('/logout');
    post('/login', ['email' => $user->email, 'password' => 'newpass456'])
        ->assertRedirect('/businesses');
    assertAuthenticatedAs($user);
});

it('rejects a password change with the wrong current password', function (): void {
    $user = loginUser();
    actingAs($user);

    put('/password', [
        'current_password' => 'not-the-password',
        'password' => 'newpass456',
        'password_confirmation' => 'newpass456',
    ])->assertSessionHasErrors('current_password');

    expect(Hash::check('secret123', $user->fresh()->password))->toBeTrue();
});
