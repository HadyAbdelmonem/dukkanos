import { describe, expect, it } from "vitest";
import { prefixShopPath, shopSlugFromPath } from "../utils/shopAddress";

// Phase 18 (F18.2/F18.3): inside /s/<slug>, Inertia visits to
// legacy /businesses/<id>/... paths stay under the shop address;
// everything else is untouched.
describe("shopAddress", () => {
    it("reads the slug from a shop address path", () => {
        expect(shopSlugFromPath("/s/al-nour/businesses/3/dashboard")).toBe("al-nour");
        expect(shopSlugFromPath("/s/al-nour")).toBe("al-nour");
        expect(shopSlugFromPath("/businesses/3/dashboard")).toBeNull();
        expect(shopSlugFromPath("/platform/shops")).toBeNull();
        expect(shopSlugFromPath("/s/AB")).toBeNull();
    });

    it("prefixes business visits inside a shop address", () => {
        expect(prefixShopPath("/s/al-nour/businesses/3/dashboard", "/businesses/3/sales")).toBe(
            "/s/al-nour/businesses/3/sales",
        );
        expect(prefixShopPath("/s/al-nour", "/businesses/3")).toBe("/s/al-nour/businesses/3");
    });

    it("never rewrites visits that leave the shop", () => {
        const current = "/s/al-nour/businesses/3/dashboard";
        expect(prefixShopPath(current, "/businesses")).toBe("/businesses");
        expect(prefixShopPath(current, "/platform")).toBe("/platform");
        expect(prefixShopPath(current, "/login")).toBe("/login");
        expect(prefixShopPath(current, "/two-factor/challenge")).toBe("/two-factor/challenge");
        expect(prefixShopPath(current, "/s/other-shop/businesses/4")).toBe(
            "/s/other-shop/businesses/4",
        );
    });

    it("does nothing outside a shop address", () => {
        expect(prefixShopPath("/businesses/3/dashboard", "/businesses/3/sales")).toBe(
            "/businesses/3/sales",
        );
    });
});
