import { mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import { defineComponent } from "vue";
import ProductShow from "../Pages/Catalog/Products/Show.vue";

const AppLayoutStub = defineComponent({
    template: "<div><slot /></div>",
});

const ConfirmDialogStub = defineComponent({
    props: ["open", "title", "message"],
    template: '<div v-if="open"><slot /></div>',
});

const EmptyStateStub = defineComponent({
    props: ["title"],
    template: "<div>{{ title }}</div>",
});

interface ProductUnitRow {
    id: number;
    unit_id: number;
    unit_name: string;
    unit_symbol: string;
    unit_role: string;
    conversion_factor: string;
    barcode: string | null;
}

function mountShow(productUnits: ProductUnitRow[]) {
    return mount(ProductShow, {
        global: {
            stubs: {
                AppLayout: AppLayoutStub,
                ConfirmDialog: ConfirmDialogStub,
                EmptyState: EmptyStateStub,
            },
            mocks: {
                $t: (key: string) => key,
            },
        },
        props: {
            business: { id: 1, name: "Shop" },
            product: {
                id: 1,
                name_ar: "كابل",
                name_en: null,
                sku: "CAB-1",
                barcode: null,
                product_type: "stock",
                status: "active",
                minimum_stock: "0",
                reorder_quantity: "0",
                default_supplier_id: null,
                category: null,
                brand: null,
                variants: [],
                attributes: [],
                aliases: [],
                product_units: productUnits,
            },
            images: [],
            units: [
                { id: 1, name_ar: "قطعة", symbol: "قطعة", precision: 0 },
                { id: 2, name_ar: "كرتونة", symbol: "كرتونة", precision: 3 },
            ],
            price_lists: [],
            prices: [],
            suggested_prices: {},
            supplier_codes: [],
            duplicate_candidates: [],
            relationships: [],
            relationshipTypes: ["substitute", "complement", "accessory", "compatible", "upgrade"],
            suppliers: [],
            stock_balances: [],
            canUpdate: true,
            canArchive: true,
            canManagePrices: true,
            canViewPriceHistory: true,
            canUploadImages: true,
            canDeleteImages: true,
            canManageSupplierPrices: true,
            canViewStock: true,
            supplier_prices: {
                summary: {
                    last_from_supplier: null,
                    last_from_any: null,
                    lowest_12m: null,
                    average_cost: null,
                    threshold: "5.00",
                },
                history: [],
                quotes: [],
                sparkline: [],
                substitutes: [],
            },
        },
    });
}

describe("Catalog ProductShow units section (F3.2)", () => {
    it("renders assigned units with role and factor", () => {
        const wrapper = mountShow([
            {
                id: 1,
                unit_id: 1,
                unit_name: "قطعة",
                unit_symbol: "قطعة",
                unit_role: "base",
                conversion_factor: "1.00000000",
                barcode: null,
            },
            {
                id: 2,
                unit_id: 2,
                unit_name: "كرتونة",
                unit_symbol: "كرتونة",
                unit_role: "selling",
                conversion_factor: "24.00000000",
                barcode: "U-1",
            },
        ]);

        const text = wrapper.text();
        expect(text).toContain("قطعة");
        expect(text).toContain("كرتونة");
        expect(text).toContain("24.00000000");
        expect(text).toContain("units.set_base");
    });

    it("shows the empty state when no unit is assigned", () => {
        const wrapper = mountShow([]);
        expect(wrapper.text()).toContain("units.empty_product_units");
    });
});

vi.mock("@inertiajs/vue3", async (importOriginal) => {
    const actual = await importOriginal<typeof import("@inertiajs/vue3")>();
    return {
        ...actual,
        useForm: (initial: Record<string, unknown>) => ({
            ...initial,
            errors: {},
            processing: false,
            post: () => {},
            reset: () => {},
            transform: function () {
                return this;
            },
        }),
    };
});
