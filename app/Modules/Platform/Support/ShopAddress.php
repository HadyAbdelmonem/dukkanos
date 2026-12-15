<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Http\Request;

/**
 * The shop's public address (Phase 18, F18.1–F18.3, P18-ADR-01).
 *
 * No wildcard TLS is available on the current hosting, so the
 * address ships as a path prefix — `/s/<slug>` — behind the same
 * middleware contract a subdomain would use (P17-ADR-06): the slug
 * is stored in `businesses.subdomain`, resolved by
 * ResolveShopSlug before authentication, and must agree with the
 * `{business}` route parameter or the request 404s. Switching to
 * real subdomains later changes how the slug is read, not this
 * contract.
 */
final class ShopAddress
{
    /**
     * True only while routes/web.php re-registers the business
     * module routes under the `/s/{shopSlug}` prefix. Route files
     * use it to keep non-business surfaces (setup wizard, invites,
     * the e-invoice webhook) out of the shop address.
     */
    public static bool $registeringPrefixedRoutes = false;

    public static function prefix(): string
    {
        $prefix = trim((string) config('platform.shop_address_prefix', 's'), '/');

        return $prefix === '' ? 's' : $prefix;
    }

    /** `/s/<slug>` for a slug, or null when the shop has none yet. */
    public static function pathForSlug(?string $slug): ?string
    {
        return $slug === null || $slug === ''
            ? null
            : '/'.self::prefix().'/'.$slug;
    }

    public static function pathFor(Business $business): ?string
    {
        return self::pathForSlug($business->subdomain);
    }

    /**
     * Where a member lands inside this shop: the dashboard under
     * the shop address when a slug exists, the legacy id URL
     * otherwise (grandfathered shops before the backfill).
     */
    public static function dashboardPath(Business $business): string
    {
        $address = self::pathFor($business);

        return $address !== null
            ? $address.'/businesses/'.$business->getKey().'/dashboard'
            : '/businesses/'.$business->getKey().'/dashboard';
    }

    public static function loginPath(Business $business): string
    {
        $address = self::pathFor($business);

        return $address !== null ? $address.'/login' : '/login';
    }

    /**
     * The shop whose own subdomain served this request, for the
     * sign-in landing rule (F18.4): `<slug>.<shop_address_domain>`.
     *
     * Host is read here and nowhere else. That is safe because the
     * answer only picks a landing page for a user who is already
     * signed in: it is filtered to a shop the user holds an ACTIVE
     * membership in, and every route below still authorizes
     * through the membership — a forged Host cannot open a shop it
     * could not open by URL.
     */
    public static function shopForHost(string $host, User $user): ?Business
    {
        $domain = strtolower(trim((string) config('platform.shop_address_domain', '')));

        if ($domain === '') {
            return null;
        }

        $host = strtolower($host);
        $suffix = '.'.$domain;

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $slug = substr($host, 0, -strlen($suffix));

        if ($slug === '' || str_contains($slug, '.') || ! Subdomain::isValid($slug)) {
            return null;
        }

        return Business::query()
            ->where('subdomain', $slug)
            ->where('status', '!=', Business::STATUS_SUSPENDED)
            ->whereHas('members', fn ($query) => $query
                ->withoutGlobalScope(TenantScope::class)
                ->where('user_id', $user->getKey())
                ->where('status', BusinessMember::STATUS_ACTIVE))
            ->first();
    }

    /** Where a member lands inside this shop when the shop was
     * addressed by its own subdomain: the plain id dashboard. */
    public static function hostDashboardPath(Business $business): string
    {
        return '/businesses/'.$business->getKey().'/dashboard';
    }

    /**
     * The shop whose subdomain addressed this request. The host
     * can arrive rewritten by the hosting proxy (alwaysdata serves
     * every site on one account), so the forwarded host is tried
     * too — either name still has to pass the membership filter in
     * shopForHost().
     */
    public static function shopForRequest(Request $request, User $user): ?Business
    {
        $forwarded = array_map(
            static fn (string $host): string => trim($host),
            explode(',', (string) $request->headers->get('X-Forwarded-Host', '')),
        );

        // The edge worker forwards the address the browser typed in
        // X-Forwarded-Host; the hosting proxy rewrites Host to the
        // site's own name, and the same-origin Referer is the last
        // resort for a request that arrives without the header.
        $refererHost = parse_url((string) $request->headers->get('Referer', ''), PHP_URL_HOST);

        $candidates = array_unique(array_filter(array_merge(
            $forwarded,
            [$request->getHost()],
            is_string($refererHost) ? [$refererHost] : [],
        )));

        foreach ($candidates as $host) {
            $shop = self::shopForHost($host, $user);

            if ($shop !== null) {
                return $shop;
            }
        }

        return null;
    }
}
