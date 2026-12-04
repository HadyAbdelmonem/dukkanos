import { describe, expect, it, vi } from "vitest";
import { defineComponent, h } from "vue";
import { mount } from "@vue/test-utils";
import { useConnectivity } from "../composables/useConnectivity";

describe("useConnectivity", () => {
    const Probe = defineComponent({
        setup() {
            return useConnectivity();
        },
        render() {
            return h("span");
        },
    });

    it("starts from navigator.onLine and flips on window events", () => {
        Object.defineProperty(window.navigator, "onLine", { value: true, configurable: true });

        const wrapper = mount(Probe);
        const state = wrapper.vm as unknown as { isOnline: boolean };

        expect(state.isOnline).toBe(true);

        window.dispatchEvent(new Event("offline"));
        expect(state.isOnline).toBe(false);

        window.dispatchEvent(new Event("online"));
        expect(state.isOnline).toBe(true);

        wrapper.unmount();
    });

    it("removes its listeners on unmount", () => {
        const removeSpy = vi.spyOn(window, "removeEventListener");

        const wrapper = mount(Probe);
        wrapper.unmount();

        expect(removeSpy).toHaveBeenCalledWith("online", expect.any(Function));
        expect(removeSpy).toHaveBeenCalledWith("offline", expect.any(Function));
        removeSpy.mockRestore();
    });
});
