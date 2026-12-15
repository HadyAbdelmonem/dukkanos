import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import ProductShow from "../Pages/Catalog/Products/Show.vue";

const AppLayoutStub = { template: "<div><slot /></div>" };
const ConfirmDialogStub = { props: ["open", "title", "message"], template: "<div />" };
const EmptyStateStub = { props: ["title"], template: "<div />" };

interface PriceRow {
    id: number;
    variant_id: number | null;
    variant_name: string | null;
    unit_id: number;
    unit_name: string;
    price_list_id: number;
    price_list_name: string;
    price: string;
    minimum_price: string | null;
    target_margin_percent: string | null;
    min_quantity: string;
}

function mountShow(prices: PriceRow[], suggested: Record<string, string> = {}) {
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
                product_units: [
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
                        barcode: null,
                    },
                ],
            },
            images: [],
            units: [
                { id: 1, name_ar: "قطعة", symbol: "قطعة", precision: 0 },
                { id: 2, name_ar: "كرتونة", symbol: "كرتونة", precision: 3 },
            ],
            price_lists: [{ id: 1, name: "Retail" }],
            prices,
            suggested_prices: suggested,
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

describe("Catalog ProductShow prices section (F3.3)", () => {
    it("renders distinct piece and carton prices", () => {
        const wrapper = mountShow([
            {
                id: 1,
                variant_id: null,
                variant_name: null,
                unit_id: 1,
                unit_name: "قطعة",
                price_list_id: 1,
                price_list_name: "Retail",
                price: "10.0000",
                minimum_price: null,
                target_margin_percent: null,
                min_quantity: "1.000",
            },
            {
                id: 2,
                variant_id: null,
                variant_name: null,
                unit_id: 2,
                unit_name: "كرتونة",
                price_list_id: 1,
                price_list_name: "Retail",
                price: "200.0000",
                minimum_price: null,
                target_margin_percent: null,
                min_quantity: "1.000",
            },
        ]);

        expect(wrapper.text()).toContain("10.0000");
        expect(wrapper.text()).toContain("200.0000");
        expect(wrapper.text()).toContain("كرتونة");
    });

    it("shows the factor-suggested price when unit and list are chosen", async () => {
        const wrapper = mountShow([], { "2:1": "240.0000" });

        // Selects on the page: attribute type, unit-assign unit,
        // unit-assign role, price unit, price list.
        const selects = wrapper.findAll("select");
        await selects[3].setValue("2");
        await selects[4].setValue("1");

        expect(wrapper.text()).toContain("240.0000");
    });
});
