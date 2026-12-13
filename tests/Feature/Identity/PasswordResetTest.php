<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

// Password reset (F2.1 / E2.1): request, expiry, single-use, completion.

function resetUser(): User
{
    return createUser([
        'password' => Hash::make('oldpass123'),
    ]);
}

/** Request a reset link and return the plain token from the notification. */
function requestResetLink(User $user): string
{
    Notification::fake();

    post('/forgot-password', ['email' => $user->email])
        ->assertSessionHas('success');

    $token = null;

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    return $token;
}

it('sends a reset link for a known email and audits the request', function (): void {
    $user = resetUser();

    $token = requestResetLink($user);

    expect($token)->not->toBeNull();

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.password_reset_requested',
        'user_id' => $user->id,
    ]);
});

it('replies the same way for an unknown email and sends nothing', function (): void {
    Notification::fake();

    post('/forgot-password', ['email' => 'nobody@example.com'])
        ->assertSessionHas('success');

    Notification::assertNothingSent();
});

it('resets the password with a valid token, and the new password works', function (): void {
    $user = resetUser();
    $token = requestResetLink($user);

    post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'newpass456',
        'password_confirmation' => 'newpass456',
    ])->assertRedirect('/login');

    expect(Hash::check('newpass456', $user->fresh()->password))->toBeTrue();
    expect(Hash::check('oldpass123', $user->fresh()->password))->toBeFalse();

    assertDatabaseHas('audit_logs', [
        'action' => 'auth.password_reset_completed',
        'user_id' => $user->id,
    ]);

    post('/login', ['email' => $user->email, 'password' => 'newpass456'])
        ->assertRedirect('/businesses');
});

it('rejects a reset token that has expired', function (): void {
    $user = resetUser();
    $token = requestResetLink($user);

    // Tokens expire after 60 minutes (config/auth.php).
    DB::table('password_reset_tokens')
        ->where('email', $user->email)
        ->update(['created_at' => now()->subMinutes(61)]);

    post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'newpass456',
        'password_confirmation' => 'newpass456',
    ])->assertSessionHasErrors('email');
});

it('rejects a reset token that was already used', function (): void {
    $user = resetUser();
    $token = requestResetLink($user);

    post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'newpass456',
        'password_confirmation' => 'newpass456',
    ])->assertRedirect('/login');

    post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'another789',
        'password_confirmation' => 'another789',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('newpass456', $user->fresh()->password))->toBeTrue();
});

it('rejects a reset with a password that breaks the policy', function (): void {
    $user = resetUser();
    $token = requestResetLink($user);

    post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'short',
        'password_confirmation' => 'short',
    ])->assertSessionHasErrors('password');
});
