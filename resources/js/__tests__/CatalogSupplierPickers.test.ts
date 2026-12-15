import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import BulkPricesIndex from "../Pages/Catalog/BulkPrices/Index.vue";
import CableRollCreate from "../Pages/Catalog/CableRolls/Create.vue";

const AppLayoutStub = { template: "<div><slot /></div>" };
const EmptyStateStub = { props: ["title"], template: "<div>{{ title }}</div>" };
const ConfirmDialogStub = {
    props: ["open", "title", "message"],
    template: "<div />",
};

const suppliers = [
    { id: 7, name: "المورد الأول" },
    { id: 9, name: "المورد الثاني" },
];

describe("Catalog supplier pickers", () => {
    it("bulk prices filters by supplier from a list, not a typed id", () => {
        const wrapper = mount(BulkPricesIndex, {
            global: {
                stubs: {
                    AppLayout: AppLayoutStub,
                    EmptyState: EmptyStateStub,
                    ConfirmDialog: ConfirmDialogStub,
                },
                mocks: { $t: (key: string) => key },
            },
            props: {
                business: { id: 1, name: "Shop" },
                categories: [],
                brands: [],
                suppliers,
                priceLists: [],
                batches: [],
            },
        });

        expect(wrapper.find("input#supplier_id").exists()).toBe(false);
        const select = wrapper.find("select#supplier_id");
        expect(select.exists()).toBe(true);
        expect(select.findAll("option").map((option) => option.text())).toContain("المورد الأول");
    });

    it("cable roll create picks a supplier from a list, not a typed id", () => {
        const wrapper = mount(CableRollCreate, {
            global: {
                stubs: { AppLayout: AppLayoutStub },
                mocks: { $t: (key: string) => key },
            },
            props: {
                business: { id: 1, name: "Shop" },
                products: [{ id: 3, name_ar: "كابل", sku: "CAB-1" }],
                suppliers,
                warehouses: [{ id: 5, name: "المخزن الرئيسي" }],
            },
        });

        expect(wrapper.find("input#supplier_id").exists()).toBe(false);
        const select = wrapper.find("select#supplier_id");
        expect(select.exists()).toBe(true);
        expect(select.findAll("option").map((option) => option.text())).toContain("المورد الثاني");
    });
});
