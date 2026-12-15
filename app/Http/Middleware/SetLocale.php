<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the application locale from the session (F1.4).
 *
 * Arabic is the default. Only the locales in LOCALES are accepted; anything
 * else falls back to Arabic. Runs before HandleInertiaRequests so the shared
 * Inertia props (`locale`, `dir`) already carry the right values.
 */
class SetLocale
{
    /** @var array<int, string> */
    public const LOCALES = ['ar', 'en'];

    public function handle(Request $request, \Closure $next): Response
    {
        $locale = $request->session()->get('locale', config('app.locale', 'ar'));

        if (! in_array($locale, self::LOCALES, true)) {
            $locale = 'ar';
        }

        App::setLocale($locale);

        return $next($request);
    }
}
