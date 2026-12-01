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

        const buttons = wrapper.findAll("button");
        await buttons[1].trigger("click");
        expect(wrapper.emitted("confirm")).toBeTruthy();

        await buttons[0].trigger("click");
        expect(wrapper.emitted("cancel")).toBeTruthy();
    });
});
