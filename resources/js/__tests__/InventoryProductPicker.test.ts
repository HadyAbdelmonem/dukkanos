import { describe, expect, it, vi, afterEach } from "vitest";
import { mount, flushPromises } from "@vue/test-utils";
import InventoryProductPicker from "../Components/Inventory/InventoryProductPicker.vue";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

// Shared inventory picker (Batch C): live search against the
// catalog lookup, variant choice, balance at the warehouse.
describe("Components/Inventory/InventoryProductPicker", () => {
    afterEach(() => {
        vi.restoreAllMocks();
        vi.useRealTimers();
    });

    it("searches, picks a product and shows variant + balance", async () => {
        vi.useFakeTimers();
        const product = {
            id: 5,
            name_ar: "قاطع كهربائي",
            sku: "BATCHC-1",
            barcode: null,
            unit: "قطعة",
            unit_symbol: null,
            variants: [{ id: 9, name: "أحمر", sku: "BATCHC-1-R", barcode: null }],
            stock_by_warehouse: [
                {
                    warehouse_id: 1,
                    variant_id: null,
                    on_hand: "10.000",
                    reserved: "4.000",
                    available: "6.000",
                    average_cost: "25.0000",
                },
            ],
        };
        vi.stubGlobal(
            "fetch",
            vi.fn(async () => ({ ok: true, json: async () => ({ products: [product] }) })),
        );

        const wrapper = mount(InventoryProductPicker, {
            props: { businessId: 1, productId: 0, variantId: null, warehouseId: 1 },
            global: { mocks: { $t: (key: string) => key } },
        });

        await wrapper.find("input").setValue("قاطع");
        await vi.advanceTimersByTimeAsync(300);
        await flushPromises();

        expect(wrapper.text()).toContain("قاطع كهربائي");
        const result = wrapper.findAll("button").find((b) => b.text().includes("BATCHC-1"));
        await result?.trigger("click");

        expect(wrapper.emitted("update:productId")).toEqual([[5]]);
        expect(wrapper.text()).toContain("stock.selected_product");
        expect(wrapper.text()).toContain("stock.variant");
        expect(wrapper.text()).toContain("10.000");
        expect(wrapper.text()).toContain("6.000");
    });
});
