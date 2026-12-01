import { describe, expect, it, vi } from "vitest";
import { mount } from "@vue/test-utils";
import AppLayout from "../Layouts/AppLayout.vue";

vi.mock("@inertiajs/vue3", () => ({
    usePage: () => ({ props: { locale: "ar", dir: "rtl" } }),
    router: { post: vi.fn() },
}));

describe("AppLayout", () => {
    it("renders the app name, the slot and the locale switcher", () => {
        const wrapper = mount(AppLayout, {
            global: { mocks: { $t: (key: string) => key } },
            slots: { default: "Hello" },
        });

        expect(wrapper.text()).toContain("app.name");
        expect(wrapper.text()).toContain("Hello");
        expect(wrapper.find("button").exists()).toBe(true);
    });
});
