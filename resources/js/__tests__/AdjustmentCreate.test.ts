import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import AdjustmentCreate from "../Pages/Business/Inventory/AdjustmentCreate.vue";

// Stock adjustment create form (F6.4): warehouse +
// product + signed quantity + reason + notes.
// The product is picked by live search (Batch C),
// and every field is labelled like the other pages.
describe("Business/Inventory/AdjustmentCreate", () => {
    function mountPage() {
        return mount(AdjustmentCreate, {
            props: {
                business: { id: 1, name: "Shop" },
                warehouses: [{ id: 1, name: "المخزن الرئيسي" }],
                reasons: ["other"],
            },
            global: {
                mocks: { $t: (key: string) => key },
                stubs: {
                    AppLayout: { template: "<div><slot /></div>" },
                },
            },
        });
    }

    it("labels every field and searches products live", () => {
        const wrapper = mountPage();

        expect(wrapper.text()).toContain("stock.adjustment");
        expect(wrapper.text()).toContain("stock.warehouse");
        expect(wrapper.text()).toContain("stock.product");
        expect(wrapper.text()).toContain("stock.quantity");
        expect(wrapper.text()).toContain("stock.reason");
        expect(wrapper.text()).toContain("app.notes");
        expect(wrapper.text()).toContain("stock.signed_quantity_hint");
        expect(wrapper.find("input[placeholder='stock.product_search']").exists()).toBe(true);
        expect(wrapper.find("select").exists()).toBe(true);
        expect(wrapper.findAll("input[type='number']").length).toBe(0);
    });
});
