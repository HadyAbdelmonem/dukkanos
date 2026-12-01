import { describe, expect, it, vi } from "vitest";
import { mount } from "@vue/test-utils";
import Toast from "../components/ui/Toast.vue";
import { useToast } from "../composables/useToast";

const mocks = { $t: (key: string) => key };

describe("Toast", () => {
    it("shows a toast and dismisses it on click", async () => {
        const { show, clear } = useToast();
        clear();

        const wrapper = mount(Toast, { global: { mocks } });
        show("Hello", "success");
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain("Hello");

        await wrapper.find("button").trigger("click");
        expect(wrapper.text()).not.toContain("Hello");
    });

    it("auto-dismisses after the timeout", async () => {
        vi.useFakeTimers();
        const { show, clear } = useToast();
        clear();

        const wrapper = mount(Toast, { global: { mocks } });
        show("Bye", "info", 1000);
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain("Bye");

        vi.advanceTimersByTime(1000);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).not.toContain("Bye");

        vi.useRealTimers();
    });
});
