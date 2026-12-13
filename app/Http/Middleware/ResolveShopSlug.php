<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Business\Models\Business;
use App\Modules\Platform\Models\BusinessSlugRedirect;
use App\Modules\Platform\Support\ShopAddress;
use App\Modules\Platform\Support\Subdomain;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the shop from its address (Phase 18, F18.2/F18.3).
 *
 * Runs FIRST on every `/s/{shopSlug}/...` route, before `auth`:
 * the slug names the tenant, exactly as a subdomain would
 * (P18-ADR-01 — path prefix because wildcard TLS is unavailable).
 * The slug comes from the URL path only; `Host` and
 * `X-Forwarded-Host` are never read, so a forged header cannot
 * switch tenants (E18.2).
 *
 * - Unknown, reserved or malformed slug: neutral 404, guest or
 *   signed in, page or JSON. Nothing leaks about which slugs
 *   exist beyond what the address itself already says.
 * - Mixed-case slug: redirect to the canonical lowercase address.
 * - Retired slug (renamed shop, F18.7): redirect to the new
 *   address while the 30-day redirect row is live.
 * - A `{business}` route parameter that disagrees with the slug:
 *   404 — even for a member of both shops. One tenant source.
 * - Non-business surfaces under the address (chooser, create,
 *   platform, setup): 404. Only the shop's own business routes
 *   and its sign-in screens live under `/s/<slug>`.
 *
 * The resolved business is bound as the `shop_business` request
 * attribute; ResolveTenantContext and ResolvesBusiness assert
 * against it again (defense in depth), and membership is still
 * enforced there — the slug alone grants nothing.
 */
final class ResolveShopSlug
{
    /**
     * Sign-in screens allowed under the shop address (F18.4),
     * plus the Phase 19 invitation acceptance screen the emailed
     * link points at.
     */
    private const AUTH_SEGMENTS = ['login', 'forgot-password', 'reset-password', 'invitations'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $rawSlug = (string) $request->route('shopSlug');
        $slug = Str::lower($rawSlug);

        if (! Subdomain::isValid($slug)) {
            abort(404);
        }

        if ($rawSlug !== $slug) {
            return $this->redirectToSlug($request, $slug);
        }

        $business = Business::query()->where('subdomain', $slug)->first();

        if ($business === null) {
            $redirect = BusinessSlugRedirect::query()
                ->where('old_slug', $slug)
                ->where('expires_at', '>', now())
                ->with('business')
                ->first();

            if ($redirect?->business?->subdomain !== null) {
                return $this->redirectToSlug($request, $redirect->business->subdomain);
            }

            abort(404);
        }

        $this->assertTenantMatches($request, $business);

        $request->attributes->set('shop_business', $business);
        $request->attributes->set('shop_slug', $slug);

        // The slug has done its job: drop it from the route
        // parameters so controllers receive exactly the
        // parameters their legacy route declares, in order
        // (Laravel passes scalar route parameters positionally).
        $request->route()?->forgetParameter('shopSlug');

        $response = $next($request);

        return $this->keepAddressOnRedirect($response, $slug);
    }

    private function assertTenantMatches(Request $request, Business $business): void
    {
        $businessParam = $request->route('business');

        if ($businessParam !== null) {
            if ((int) $businessParam !== (int) $business->getKey()) {
                abort(404);
            }

            return;
        }

        // No {business} parameter: only the shop home itself and
        // its sign-in screens may live under the address.
        $segments = $request->segments();
        $third = $segments[2] ?? null;

        if ($third !== null && ! in_array($third, self::AUTH_SEGMENTS, true)) {
            abort(404);
        }
    }

    private function redirectToSlug(Request $request, string $slug): RedirectResponse
    {
        $segments = $request->segments();
        $segments[1] = $slug;

        $target = '/'.implode('/', $segments);
        $query = $request->getQueryString();

        if ($query !== null && $query !== '') {
            $target .= '?'.$query;
        }

        // 307 keeps method and body for a POST to a retired or
        // mixed-case address; a plain GET gets a 302 so the
        // redirect is never cached past its 30-day life.
        return redirect()->to($target, $request->isMethodSafe() ? 302 : 307);
    }

    /**
     * Keep the user inside the shop address: a server redirect to
     * a legacy `/businesses/{id}/...` URL (controllers generate
     * those by route name) or to the generic `/login` (the auth
     * middleware bouncing a guest) is rewritten under
     * `/s/<slug>`. Redirects that deliberately leave the shop
     * (chooser, platform console, two-factor) are untouched.
     */
    private function keepAddressOnRedirect(Response $response, string $slug): Response
    {
        if (! $response instanceof RedirectResponse) {
            return $response;
        }

        $location = $response->getTargetUrl();
        $path = parse_url($location, PHP_URL_PATH);

        if (! is_string($path)) {
            return $response;
        }

        $prefix = '/'.ShopAddress::prefix().'/'.$slug;

        if (str_starts_with($path, $prefix.'/') || $path === $prefix) {
            return $response;
        }

        $rewritten = null;

        if ($path === '/login') {
            $rewritten = $prefix.'/login';
        } elseif (preg_match('#^/businesses/\d+(?:/|$)#', $path) === 1) {
            $rewritten = $prefix.$path;
        }

        if ($rewritten === null) {
            return $response;
        }

        $query = parse_url($location, PHP_URL_QUERY);
        $fragment = parse_url($location, PHP_URL_FRAGMENT);

        $response->setTargetUrl(
            $rewritten
            .($query !== null ? '?'.$query : '')
            .($fragment !== null ? '#'.$fragment : ''),
        );

        return $response;
    }
}
