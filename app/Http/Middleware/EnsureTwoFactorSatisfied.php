<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Identity\Services\TwoFactorService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-factor enforcement (F2.2), second of the two enforcement
 * points — the first is the login redirect in AuthController.
 *
 * Owners without 2FA are sent to enrollment; 2FA users without a
 * satisfied challenge are sent to the challenge. Everyone else
 * passes. The 2FA routes themselves and logout are NOT behind this
 * middleware, so there is no redirect loop.
 */
final class EnsureTwoFactorSatisfied
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            // Guests are the `auth` middleware's job, not ours.
            return $next($request);
        }

        $twoFactor = app(TwoFactorService::class);

        $redirect = $twoFactor->requiresEnrollment($user)
            ? redirect()->route('two_factor.enroll')
            : ($twoFactor->requiresChallenge($user)
                ? redirect()->route('two_factor.challenge')
                : null);

        if ($redirect !== null) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => trans('two_factor.required'),
                ], Response::HTTP_FORBIDDEN);
            }

            return $redirect;
        }

        return $next($request);
    }
}
