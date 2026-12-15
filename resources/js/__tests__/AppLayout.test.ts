import { describe, expect, it, vi } from "vitest";
import { mount } from "@vue/test-utils";
import AppLayout from "../Layouts/AppLayout.vue";

const mockPage: {
    url: string;
    permissions?: string[];
    business?: { id: number; name: string } | null;
} = { url: "/" };

vi.mock("@inertiajs/vue3", () => ({
    usePage: () => ({
        props: {
            locale: "ar",
            dir: "rtl",
            permissions: mockPage.permissions,
            business: mockPage.business,
        },
        url: mockPage.url,
    }),
    router: { post: vi.fn() },
}));

describe("AppLayout", () => {
    it("renders the app name, the slot and the locale switcher", () => {
        mockPage.url = "/";

        const wrapper = mount(AppLayout, {
            global: { mocks: { $t: (key: string) => key } },
            slots: { default: "Hello" },
        });

        expect(wrapper.text()).toContain("app.name");
        expect(wrapper.text()).toContain("Hello");
        expect(wrapper.find("button").exists()).toBe(true);
    });

    it("shows the business sections in the sidebar on business pages", () => {
        mockPage.url = "/businesses/1/products";
        mockPage.permissions = [
            "dashboard.view",
            "catalog.view",
            "warehouse.view",
            "stock.manage",
            "cash_account.view",
            "sales.view",
            "purchase.view",
            "accounting.manage",
            "business.settings.view",
            "business.view",
        ];

        const wrapper = mount(AppLayout, {
            global: { mocks: { $t: (key: string) => key } },
            slots: { default: "Hello" },
        });

        expect(wrapper.text()).toContain("business.settings");
        expect(wrapper.text()).toContain("catalog.catalog");
        expect(wrapper.text()).toContain("business.nav_inventory");
        expect(wrapper.text()).toContain("warehouses.title");
        expect(wrapper.text()).toContain("stock.opening_stock");
        expect(wrapper.text()).toContain("business.nav_finance_treasury");
        expect(wrapper.text()).toContain("sales.title");
        expect(wrapper.text()).toContain("business.nav_purchasing");
        expect(wrapper.text()).toContain("business.nav_accounting");
        expect(wrapper.text()).toContain("catalog.products");

        mockPage.url = "/";
        mockPage.permissions = undefined;
    });

    it("renders the full business sidebar and the shop name at the shop address", () => {
        // Same shop, reached through /s/<slug>: the sidebar and the shop
        // name must not depend on which link the user came in through.
        mockPage.url = "/s/shop-one/businesses/1/products";
        mockPage.business = { id: 1, name: "Shop One" };
        mockPage.permissions = [
            "dashboard.view",
            "catalog.view",
            "warehouse.view",
            "stock.manage",
            "cash_account.view",
            "sales.view",
            "purchase.view",
            "accounting.manage",
            "business.settings.view",
            "business.view",
        ];

        const wrapper = mount(AppLayout, {
            global: { mocks: { $t: (key: string) => key } },
            slots: { default: "Hello" },
        });

        expect(wrapper.text()).toContain("Shop One");
        expect(wrapper.text()).toContain("catalog.catalog");
        expect(wrapper.text()).toContain("business.nav_inventory");
        expect(wrapper.text()).toContain("sales.title");
        expect(wrapper.text()).toContain("business.nav_purchasing");
        expect(wrapper.text()).toContain("business.nav_accounting");

        mockPage.url = "/";
        mockPage.permissions = undefined;
        mockPage.business = null;
    });

    it("fails closed on a business page without shared permissions", () => {
        mockPage.url = "/businesses/1/products";
        mockPage.permissions = undefined;

        const wrapper = mount(AppLayout, {
            global: { mocks: { $t: (key: string) => key } },
            slots: { default: "Hello" },
        });

        expect(wrapper.text()).not.toContain("catalog.catalog");
        expect(wrapper.text()).not.toContain("business.settings");

        mockPage.url = "/";
    });

    it("marks branches active only on the business page itself", () => {
        mockPage.permissions = ["business.view", "cash_account.view"];

        mockPage.url = "/businesses/1";
        let wrapper = mount(AppLayout, {
            global: { mocks: { $t: (key: string) => key } },
            slots: { default: "Hello" },
        });
        let branches = wrapper.findAll("a").find((a) => a.text().includes("business.branches"));
        expect(branches?.attributes("aria-current")).toBe("page");
        wrapper.unmount();

        mockPage.url = "/businesses/1/cash-accounts";
        wrapper = mount(AppLayout, {
            global: { mocks: { $t: (key: string) => key } },
            slots: { default: "Hello" },
        });
        branches = wrapper.findAll("a").find((a) => a.text().includes("business.branches"));
        expect(branches?.attributes("aria-current")).toBeUndefined();

        mockPage.url = "/";
        mockPage.permissions = undefined;
    });

    it("hides sidebar links the role does not allow", () => {
        mockPage.url = "/businesses/1/sales/invoices";
        mockPage.permissions = ["sales.view"];

        const wrapper = mount(AppLayout, {
            global: { mocks: { $t: (key: string) => key } },
            slots: { default: "Hello" },
        });

        expect(wrapper.text()).toContain("sales.title");
        expect(wrapper.text()).toContain("sales.invoices");
        expect(wrapper.text()).not.toContain("business.nav_purchasing");
        expect(wrapper.text()).not.toContain("business.nav_accounting");
        expect(wrapper.text()).not.toContain("roles.roles");

        mockPage.url = "/";
        mockPage.permissions = undefined;
    });
});
