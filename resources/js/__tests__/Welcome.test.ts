import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import Welcome from "../Pages/Welcome.vue";

describe("Welcome", () => {
    it("renders the app title key and the stack versions", () => {
        const wrapper = mount(Welcome, {
            props: { laravelVersion: "13.44.1", phpVersion: "8.4.28" },
            global: {
                // $t is provided by the i18n plugin in the real app; the test
                // only needs the key to pass through.
                mocks: { $t: (key: string) => key },
                stubs: { AppLayout: { template: "<div><slot /></div>" } },
            },
        });

        expect(wrapper.text()).toContain("app.welcome.title");
        expect(wrapper.text()).toContain("13.44.1");
        expect(wrapper.text()).toContain("8.4.28");
    });
});
