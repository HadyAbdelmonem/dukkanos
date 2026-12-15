// Shop address (Phase 18, F18.2/F18.3): each shop lives at
// /s/<slug>. In-app links are generated as legacy
// /businesses/<id>/... paths all over the Vue pages; when the
// current page is inside a shop address, Inertia visits to those
// paths are rewritten under the same address so the user stays
// inside their shop (and the server can assert slug == business).
// Visits that deliberately leave the shop (chooser, platform
// console, sign-in, two-factor) are never rewritten.

const SHOP_PATH = /^\/s\/([a-z0-9](?:[a-z0-9-]{1,28}[a-z0-9]))(?:\/|$)/;
const BUSINESS_PATH = /^\/businesses\/\d+(?:\/|$)/;

export function shopSlugFromPath(pathname: string): string | null {
    const match = SHOP_PATH.exec(pathname);
    return match ? match[1] : null;
}

/**
 * The pathname an Inertia visit should use: prefixed with the
 * current shop address when it targets a business page, the
 * target unchanged otherwise.
 */
export function prefixShopPath(currentPathname: string, targetPathname: string): string {
    const slug = shopSlugFromPath(currentPathname);

    if (slug === null || !BUSINESS_PATH.test(targetPathname)) {
        return targetPathname;
    }

    return `/s/${slug}${targetPathname}`;
}
