import { mount } from "@vue/test-utils";
import { expect, it } from "vitest";
import ReturnForm from "../Pages/Business/Purchasing/ReturnForm.vue";
import Categories from "../Pages/Catalog/Categories/Index.vue";

const global = {
    stubs: { AppLayout: { template: "<div><slot /></div>" } },
    mocks: { $t: (key: string) => key },
};
const business = { id: 99, name: "Isolated QA" };
it.each([1, 2, 3, 4, 5])("uses the linked invoice warehouse and no arbitrary fallback (%i)", () => {
    for (const [invoiceWarehouse, expected] of [
        [8, "8"],
        [77, "0"],
    ] as const) {
        const page = mount(ReturnForm, {
            global,
            props: {
                business,
                purchaseReturn: null,
                invoice: {
                    id: 1,
                    document_number: "PI-TEST",
                    supplier_id: 1,
                    warehouse_id: invoiceWarehouse,
                    supplier: null,
                    lines: [],
                },
                warehouses: [{ id: 8, name: "Source warehouse", type: "normal" }],
                returnable: {},
                stock: {},
                suppliers: [],
                products: [],
                productUnits: [],
            },
        });
        const select = page.get("label:has(option[value='8']) select");
        expect((select.element as HTMLSelectElement).value).toBe(expected);
        page.unmount();
    }
});
it.each([1, 2, 3, 4, 5])("distinguishes no category results from no categories (%i)", () => {
    for (const [q, label] of [
        ["unlikely", "catalog.no_categories_match"],
        [null, "catalog.no_categories"],
    ] as const) {
        const page = mount(Categories, {
            global,
            props: {
                business,
                parents: [],
                filters: { q },
                categories: {
                    data: [],
                    total: 0,
                    current_page: 1,
                    last_page: 1,
                    prev_page_url: null,
                    next_page_url: null,
                },
            },
        });
        expect(page.text()).toContain(label);
        page.unmount();
    }
});
