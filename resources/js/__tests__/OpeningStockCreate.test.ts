import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import OpeningStockCreate from "../Pages/Business/Inventory/OpeningStockCreate.vue";

// Opening stock wizard (F6.3): per-line warehouse +
// product + quantity + unit cost, with a live total.
// The product is picked by live search (Batch C),
// and every field is labelled like the other pages.
describe("Business/Inventory/OpeningStockCreate", () => {
    function mountPage() {
        return mount(OpeningStockCreate, {
            props: {
                business: { id: 1, name: "Shop" },
                warehouses: [{ id: 1, name: "المخزن الرئيسي" }],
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

        expect(wrapper.text()).toContain("stock.opening_stock");
        expect(wrapper.text()).toContain("stock.warehouse");
        expect(wrapper.text()).toContain("stock.product");
        expect(wrapper.text()).toContain("stock.quantity");
        expect(wrapper.text()).toContain("stock.unit_cost");
        expect(wrapper.text()).toContain("stock.opening_total_value");
        expect(wrapper.find("input[placeholder='stock.product_search']").exists()).toBe(true);
        expect(wrapper.find("select").exists()).toBe(true);
        expect(wrapper.findAll("input[type='number']").length).toBe(0);
    });

    it("adds and removes lines", async () => {
        const wrapper = mountPage();

        const buttons = wrapper.findAll("button");
        const addButton = buttons.find((button) => button.text() === "app.actions.add_line");
        expect(addButton).toBeDefined();
        await addButton?.trigger("click");

        // Two lines now: two warehouse selects + two search boxes.
        expect(wrapper.findAll("select").length).toBe(2);
        expect(wrapper.findAll("input[placeholder='stock.product_search']").length).toBe(2);

        const removeButton = wrapper
            .findAll("button")
            .find((button) => button.text() === "app.actions.remove");
        expect(removeButton).toBeDefined();
        await removeButton?.trigger("click");

        expect(wrapper.findAll("select").length).toBe(1);
    });
});
