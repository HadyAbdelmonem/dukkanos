<?php

declare(strict_types=1);

use App\Modules\Identity\Controllers\AuthController;
use App\Modules\Identity\Controllers\RegisterController;
use App\Modules\Identity\Controllers\ProfileController;
use App\Modules\Identity\Controllers\SessionController;
use App\Modules\Identity\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Identity routes (F2.1)
|--------------------------------------------------------------------------
|
| Required from routes/web.php. Guest routes redirect authenticated
| users away (the `guest` middleware); protected routes redirect
| guests to the login page (the `auth` middleware, route name `login`).
|
*/

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);

    // Self-service sign-up (18 Dec 2026): the account exists but
    // cannot sign in until the mailed 6-digit code is entered.
    Route::get('/register', [RegisterController::class, 'showRegister'])->name('register');
    Route::post('/register', [RegisterController::class, 'register'])
        ->middleware('throttle:5,1');
    Route::get('/verify-email', [RegisterController::class, 'showVerify'])->name('verification.notice');
    Route::post('/verify-email', [RegisterController::class, 'verify'])->name('verification.verify');
    Route::post('/verify-email/resend', [RegisterController::class, 'resend'])->name('verification.resend');

    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])
        ->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])
        ->name('password.email')
        ->middleware('throttle:password-reset');

    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])
        ->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->name('password.update')
        ->middleware('throttle:password-reset');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    /*
    | Two-factor routes (F2.2). These are NOT behind the `two-factor`
    | middleware: they are the routes that satisfy the requirement.
    */
    Route::get('/two-factor/enroll', [TwoFactorController::class, 'enroll'])
        ->name('two_factor.enroll');
    Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])
        ->name('two_factor.confirm')
        ->middleware('throttle:two-factor-confirm');
    Route::get('/two-factor/challenge', [TwoFactorController::class, 'challenge'])
        ->name('two_factor.challenge');
    Route::post('/two-factor/challenge', [TwoFactorController::class, 'verifyChallenge'])
        ->name('two_factor.verify');

    // Protected routes: owners without 2FA are sent to enrollment,
    // 2FA users without a satisfied challenge to the challenge.
    Route::middleware('two-factor')->group(function (): void {
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password.change');

        Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::post('/sessions/revoke-others', [SessionController::class, 'revokeOthers'])
            ->name('sessions.revoke_others');
        Route::delete('/sessions/{session}', [SessionController::class, 'revoke'])
            ->name('sessions.revoke');

        Route::get('/two-factor', [TwoFactorController::class, 'manage'])
            ->name('two_factor.manage');
        Route::post('/two-factor/disable', [TwoFactorController::class, 'disable'])
            ->name('two_factor.disable');
        Route::post('/two-factor/recovery-codes', [TwoFactorController::class, 'regenerate'])
            ->name('two_factor.regenerate');
    });
});

/*
|--------------------------------------------------------------------------
| Sign-in under the shop address (Phase 18, F18.4)
|--------------------------------------------------------------------------
|
| `/s/<slug>/login` (and its password-reset screens) authenticate
| against that shop: a member lands on its dashboard, a
| non-member is refused with a clear message, and the reset flow
| returns the user to this shop's sign-in. ResolveShopSlug runs
| first, so an unknown slug 404s before any credential is read.
|
*/

Route::middleware(['shop-slug', 'guest'])
    ->prefix('s/{shopSlug}')
    ->name('shop.')
    ->group(function (): void {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [AuthController::class, 'login']);

        // Self-service sign-up (18 Dec 2026): the account exists but
    // cannot sign in until the mailed 6-digit code is entered.
    Route::get('/register', [RegisterController::class, 'showRegister'])->name('register');
    Route::post('/register', [RegisterController::class, 'register'])
        ->middleware('throttle:5,1');
    Route::get('/verify-email', [RegisterController::class, 'showVerify'])->name('verification.notice');
    Route::post('/verify-email', [RegisterController::class, 'verify'])->name('verification.verify');
    Route::post('/verify-email/resend', [RegisterController::class, 'resend'])->name('verification.resend');

    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])
            ->name('password.request');
        Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])
            ->name('password.email')
            ->middleware('throttle:password-reset');

        Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])
            ->name('password.reset');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])
            ->name('password.update')
            ->middleware('throttle:password-reset');
    });
