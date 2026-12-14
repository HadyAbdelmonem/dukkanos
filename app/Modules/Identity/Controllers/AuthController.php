<?php

declare(strict_types=1);

namespace App\Modules\Identity\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Actions\LoginAction;
use App\Modules\Identity\Actions\LogoutAction;
use App\Modules\Identity\Actions\RequestPasswordResetAction;
use App\Modules\Identity\Actions\ResetPasswordAction;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Requests\ForgotPasswordRequest;
use App\Modules\Identity\Requests\LoginRequest;
use App\Modules\Identity\Requests\ResetPasswordRequest;
use App\Modules\Identity\Services\PostLoginLanding;
use App\Modules\Identity\Services\TwoFactorService;
use App\Modules\Platform\Support\ShopAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Authentication screens (F2.1). Thin controller: validate (Form
 * Request), call one Action, redirect with a flash message.
 */
final class AuthController extends Controller
{
    public function showLogin(Request $request): Response
    {
        return Inertia::render('Auth/Login', [
            'shop' => $this->shopProps($request),
        ]);
    }

    public function login(
        LoginRequest $request,
        LoginAction $action,
        TwoFactorService $twoFactor,
    ): RedirectResponse {
        $shop = $this->shop($request);
        $action($request->validated(), $request->ip(), $shop, $request->userAgent());

        // Two-factor enforcement, first point (F2.2). The intended URL
        // is deliberately NOT consumed here: it stays in the session
        // so the challenge handler can redirect to it after the code.
        $user = $this->user();

        // Landing (Phase 18, F18.4/F18.5): a shop-address sign-in
        // lands on that shop's dashboard; otherwise the landing
        // rule decides (console / single-shop dashboard /
        // chooser), with a deep intended URL still winning. The
        // target is stored as the intended URL before a
        // two-factor detour so the challenge returns here.
        $landing = app(PostLoginLanding::class);

        // A sign-in on the shop's own subdomain
        // (`<slug>.<shop_address_domain>`) lands on that shop's
        // dashboard — the platform owner included: the address he
        // typed names the shop he meant, not the console.
        \Illuminate\Support\Facades\Log::error('landing-probe', ['host' => $request->getHost(), 'xfh' => $request->headers->get('X-Forwarded-Host'), 'forwarded' => $request->headers->get('Forwarded'), 'server' => $request->server('HTTP_HOST'), 'domain' => config('platform.shop_address_domain'), 'owner' => $user->isPlatformOwner()]);
        $hostShop = ShopAddress::shopForRequest($request, $user);
        $hostLanding = $hostShop !== null ? ShopAddress::hostDashboardPath($hostShop) : null;

        $intended = $landing->intendedPath($request, $user, $hostLanding);
        $target = $intended;

        if ($shop !== null && ! $user->isPlatformOwner()) {
            $address = ShopAddress::pathFor($shop);
            $intendedPath = parse_url($intended, PHP_URL_PATH);
            $target = $address !== null
                && is_string($intendedPath)
                && str_starts_with($intendedPath, $address.'/')
                    ? $intended
                    : ShopAddress::dashboardPath($shop);
        }

        if ($twoFactor->requiresEnrollment($user) || $twoFactor->requiresChallenge($user)) {
            session()->put('url.intended', url($target));

            return redirect()->route(
                $twoFactor->requiresEnrollment($user) ? 'two_factor.enroll' : 'two_factor.challenge',
            );
        }

        return redirect()->to($target);
    }

    public function logout(LogoutAction $action): RedirectResponse
    {
        $action($this->user());

        return redirect('/')->with('success', trans('auth.logged_out'));
    }

    public function showForgotPassword(Request $request): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'shop' => $this->shopProps($request),
        ]);
    }

    public function sendResetLink(
        ForgotPasswordRequest $request,
        RequestPasswordResetAction $action,
    ): RedirectResponse {
        // The reset link carries the shop (F18.4): the URL
        // callback in AppServiceProvider reads this slug and
        // points the emailed link at /s/<slug>/reset-password/…
        $shop = $this->shop($request);

        if ($shop !== null) {
            session()->put('password_reset_shop_slug', $shop->subdomain);
        } else {
            session()->forget('password_reset_shop_slug');
        }

        $action($request->validated('email'));

        // The same generic reply whether or not the email exists.
        return back()->with('success', trans('auth.reset_link_sent'));
    }

    public function showResetPassword(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => $request->query('email', ''),
            'shop' => $this->shopProps($request),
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

        // Back to the sign-in the reset started from (F18.4).
        $shop = $this->shop($request);
        session()->forget('password_reset_shop_slug');

        return redirect()->to($shop !== null ? ShopAddress::loginPath($shop) : '/login')
            ->with('success', trans('auth.password_reset_success'));
    }

    /** The shop resolved from the address, when signing in there. */
    private function shop(Request $request): ?Business
    {
        $shop = $request->attributes->get('shop_business');

        return $shop instanceof Business ? $shop : null;
    }

    /** @return array{name: string, address: string|null, login_path: string, forgot_password_path: string, reset_password_path: string}|null */
    private function shopProps(Request $request): ?array
    {
        $shop = $this->shop($request);

        if ($shop === null) {
            return null;
        }

        $address = ShopAddress::pathFor($shop);

        return [
            'name' => $shop->name,
            'address' => $address,
            'login_path' => $address.'/login',
            'forgot_password_path' => $address.'/forgot-password',
            'reset_password_path' => $address.'/reset-password',
        ];
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
