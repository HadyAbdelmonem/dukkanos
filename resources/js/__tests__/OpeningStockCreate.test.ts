import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import OpeningStockCreate from "../Pages/Business/Inventory/OpeningStockCreate.vue";

// Opening stock wizard (F6.3): per-line warehouse +
// product + quantity + unit cost, with a live total.
// The product is picked from a list, not typed by id,
// and every field is labelled like the other pages.
describe("Business/Inventory/OpeningStockCreate", () => {
    function mountPage() {
        return mount(OpeningStockCreate, {
            props: {
                business: { id: 1, name: "Shop" },
                warehouses: [{ id: 1, name: "المخزن الرئيسي" }],
                products: [{ id: 5, name_ar: "لمبة LED", sku: "LED-9W" }],
            },
            global: {
                mocks: { $t: (key: string) => key },
                stubs: {
                    AppLayout: { template: "<div><slot /></div>" },
                },
            },
        });
    }

    it("labels every field and lists the products by name and SKU", () => {
        const wrapper = mountPage();

        expect(wrapper.text()).toContain("stock.opening_stock");
        expect(wrapper.text()).toContain("stock.warehouse");
        expect(wrapper.text()).toContain("stock.product");
        expect(wrapper.text()).toContain("stock.quantity");
        expect(wrapper.text()).toContain("stock.unit_cost");
        expect(wrapper.text()).toContain("stock.choose_product");
        expect(wrapper.text()).toContain("لمبة LED");
        expect(wrapper.text()).toContain("LED-9W");
        expect(wrapper.find("select").exists()).toBe(true);
        expect(wrapper.findAll("input[type='number']").length).toBe(0);
    });

    it("adds and removes lines", async () => {
        const wrapper = mountPage();

        const buttons = wrapper.findAll("button");
        const addButton = buttons.find((button) => button.text() === "app.actions.add_line");
        expect(addButton).toBeDefined();
        await addButton?.trigger("click");

        // Two lines now: two product selects.
        expect(wrapper.findAll("select").length).toBe(4);

        const removeButton = wrapper
            .findAll("button")
            .find((button) => button.text() === "app.actions.remove");
        expect(removeButton).toBeDefined();
        await removeButton?.trigger("click");

        expect(wrapper.findAll("select").length).toBe(2);
    });
});
