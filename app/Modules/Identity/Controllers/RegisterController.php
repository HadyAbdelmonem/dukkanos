<?php

declare(strict_types=1);

namespace App\Modules\Identity\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\RegisterUserAction;
use App\Modules\Identity\Actions\SendVerificationCodeAction;
use App\Modules\Identity\Actions\VerifyEmailCodeAction;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Requests\RegisterRequest;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public sign-up and the emailed code that completes it (18 Dec 2026).
 *
 * Nothing is logged in until the code is entered: the pending account
 * id rides in the session, and the login action refuses an unverified
 * address, so a half-registered account can never reach a shop.
 */
final class RegisterController extends Controller
{
    private const SESSION_KEY = 'signup.pending_user_id';

    private const RESEND_PER_MINUTE = 3;

    public function showRegister(): Response
    {
        return Inertia::render('Auth/Register');
    }

    public function register(
        RegisterRequest $request,
        RegisterUserAction $createUser,
        SendVerificationCodeAction $sendCode,
    ): RedirectResponse {
        $user = $createUser($request->safe()->only(['name', 'email', 'password']));

        $request->session()->put(self::SESSION_KEY, $user->getKey());

        $sent = $sendCode($user);

        return redirect()->route('verification.notice')->with(
            $sent ? 'success' : 'error',
            trans($sent ? 'auth.register_code_sent' : 'auth.register_code_failed'),
        );
    }

    public function showVerify(Request $request): Response|RedirectResponse
    {
        $user = $this->pending($request);

        if ($user === null) {
            return redirect()->route('register');
        }

        return Inertia::render('Auth/VerifyEmail', [
            'email' => $user->email,
            'expiresInMinutes' => SendVerificationCodeAction::TTL_MINUTES,
            'sentAt' => $user->email_verification_sent_at?->toIso8601String(),
        ]);
    }

    public function verify(Request $request, VerifyEmailCodeAction $verifyCode): RedirectResponse
    {
        $user = $this->pending($request);

        if ($user === null) {
            return redirect()->route('register');
        }

        $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ], [], ['code' => (string) trans('auth.register_code')]);

        $key = 'verify-email:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages([
                'code' => trans('auth.register_code_throttled', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }
        RateLimiter::hit($key, 600);

        if (! $verifyCode($user, (string) $request->input('code'))) {
            throw ValidationException::withMessages([
                'code' => trans('auth.register_code_invalid'),
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->forget(self::SESSION_KEY);

        Auth::login($user);
        $request->session()->regenerate();

        AuditLogger::record('auth.email_verified', $user, [], $user);

        // A verified user with no shop belongs in the setup wizard,
        // which now also starts the 14-day trial.
        return redirect()->route('setup.index');
    }

    public function resend(Request $request, SendVerificationCodeAction $sendCode): RedirectResponse
    {
        $user = $this->pending($request);

        if ($user === null) {
            return redirect()->route('register');
        }

        $key = 'verify-resend:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::RESEND_PER_MINUTE)) {
            throw ValidationException::withMessages([
                'code' => trans('auth.register_code_throttled', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }
        RateLimiter::hit($key, 60);

        $sent = $sendCode($user);

        return back()->with(
            $sent ? 'success' : 'error',
            trans($sent ? 'auth.register_code_resent' : 'auth.register_code_failed'),
        );
    }

    private function pending(Request $request): ?User
    {
        $id = $request->session()->get(self::SESSION_KEY);

        if (! is_int($id) && ! is_string($id)) {
            return null;
        }

        $user = User::query()->find((int) $id);

        return $user instanceof User && $user->email_verified_at === null ? $user : null;
    }
}
