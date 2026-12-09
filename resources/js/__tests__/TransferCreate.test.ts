import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import TransferCreate from "../Pages/Business/Inventory/TransferCreate.vue";

// Stock transfer create form (F6.5): source +
// destination warehouse, multi-line (Batch C),
// in-transit flag. The product is picked by
// live search, not typed by id, and
// every field is labelled like the other pages.
describe("Business/Inventory/TransferCreate", () => {
    function mountPage() {
        return mount(TransferCreate, {
            props: {
                business: { id: 1, name: "Shop" },
                warehouses: [
                    { id: 1, name: "المخزن الرئيسي" },
                    { id: 2, name: "مخزن فرعي" },
                ],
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

        expect(wrapper.text()).toContain("stock.transfer");
        expect(wrapper.text()).toContain("stock.from_warehouse");
        expect(wrapper.text()).toContain("stock.to_warehouse");
        expect(wrapper.text()).toContain("stock.product");
        expect(wrapper.text()).toContain("stock.quantity");
        expect(wrapper.text()).toContain("stock.quarantine_warehouse");
        expect(wrapper.text()).toContain("app.notes");
        expect(wrapper.find("input[placeholder='stock.product_search']").exists()).toBe(true);
        expect(wrapper.find("select").exists()).toBe(true);
        expect(wrapper.findAll("input[type='number']").length).toBe(0);
    });
});
