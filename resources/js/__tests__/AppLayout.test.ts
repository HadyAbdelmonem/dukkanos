import { describe, expect, it, vi } from "vitest";
import { mount } from "@vue/test-utils";
import AppLayout from "../Layouts/AppLayout.vue";

const mockPage = { url: "/" };

vi.mock("@inertiajs/vue3", () => ({
    usePage: () => ({
        props: { locale: "ar", dir: "rtl" },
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

        const wrapper = mount(AppLayout, {
            global: { mocks: { $t: (key: string) => key } },
            slots: { default: "Hello" },
        });

        expect(wrapper.text()).toContain("business.settings");
        expect(wrapper.text()).toContain("catalog.catalog");
        expect(wrapper.text()).toContain("business.nav_inventory");
        expect(wrapper.text()).toContain("warehouses.title");
        expect(wrapper.text()).toContain("stock.opening_stock");
        expect(wrapper.text()).toContain("business.nav_finance");
        expect(wrapper.text()).toContain("catalog.products");

        mockPage.url = "/";
    });
});
