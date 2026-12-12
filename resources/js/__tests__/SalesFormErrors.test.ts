import { mount } from "@vue/test-utils";
import { expect, it } from "vitest";
import Errors from "../Components/Sales/SalesFormErrors.vue";

it.each([1, 2, 3, 4, 5])("shows one summary entry per error message (%i)", (n) => {
    const message = `QA missing ${n}`;
    const page = mount(Errors, {
        props: {
            errors: { lines: message, "lines.0.product_id": message, warehouse_id: "QA warehouse" },
        },
        global: { mocks: { $t: (key: string) => key } },
    });
    expect(page.findAll("li").map((li) => li.text())).toEqual([message, "QA warehouse"]);
    page.unmount();
});
