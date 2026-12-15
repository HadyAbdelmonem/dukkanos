import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import ConfirmDialog from "../components/ui/ConfirmDialog.vue";

describe("ConfirmDialog", () => {
    it("renders title and message and emits confirm/cancel", async () => {
        const wrapper = mount(ConfirmDialog, {
            props: { open: true, title: "Sure?", message: "Really?" },
            global: { mocks: { $t: (key: string) => key } },
        });

        expect(wrapper.text()).toContain("Sure?");
        expect(wrapper.text()).toContain("Really?");

        // The dialog must stay centred: Tailwind's preflight
        // resets its margin to 0, which pins a native <dialog>
        // to the inline-start side (right in RTL).
        expect(wrapper.find("dialog").classes()).toContain("m-auto");

        const buttons = wrapper.findAll("button");
        await buttons[1].trigger("click");
        expect(wrapper.emitted("confirm")).toBeTruthy();

        await buttons[0].trigger("click");
        expect(wrapper.emitted("cancel")).toBeTruthy();
    });
});
