<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use App\Modules\Business\Models\Business;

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
}
