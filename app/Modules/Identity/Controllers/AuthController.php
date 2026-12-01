<?php

declare(strict_types=1);

namespace App\Modules\Identity\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\LoginAction;
use App\Modules\Identity\Actions\LogoutAction;
use App\Modules\Identity\Actions\RequestPasswordResetAction;
use App\Modules\Identity\Actions\ResetPasswordAction;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Requests\ForgotPasswordRequest;
use App\Modules\Identity\Requests\LoginRequest;
use App\Modules\Identity\Requests\ResetPasswordRequest;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Authentication screens (F2.1). Thin controller: validate (Form
 * Request), call one Action, redirect with a flash message.
 */
final class AuthController extends Controller
{
    public function showLogin(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function login(
        LoginRequest $request,
        LoginAction $action,
        TwoFactorService $twoFactor,
    ): RedirectResponse {
        $action($request->validated(), $request->ip());

        // Two-factor enforcement, first point (F2.2). The intended URL
        // is deliberately NOT consumed here: it stays in the session
        // so the challenge handler can redirect to it after the code.
        $user = $this->user();

        if ($twoFactor->requiresEnrollment($user)) {
            return redirect()->route('two_factor.enroll');
        }

        if ($twoFactor->requiresChallenge($user)) {
            return redirect()->route('two_factor.challenge');
        }

        return redirect()->intended('/');
    }

    public function logout(LogoutAction $action): RedirectResponse
    {
        $action($this->user());

        return redirect('/')->with('success', trans('auth.logged_out'));
    }

    public function showForgotPassword(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function sendResetLink(
        ForgotPasswordRequest $request,
        RequestPasswordResetAction $action,
    ): RedirectResponse {
        $action($request->validated('email'));

        // The same generic reply whether or not the email exists.
        return back()->with('success', trans('auth.reset_link_sent'));
    }

    public function showResetPassword(string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => request()->query('email', ''),
        ]);
    }

    public function resetPassword(
        ResetPasswordRequest $request,
        ResetPasswordAction $action,
    ): RedirectResponse {
        $status = $action($request->validated());

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors([
                'email' => trans($status),
            ]);
        }

        return redirect()->route('login')->with('success', trans('auth.password_reset_success'));
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
