import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import Show from "../Pages/Catalog/Products/Show.vue";

// Product detail rendering (F3.1). The variant form only appears
// for variant-type products; attribute values render as text.
function mountShow(productType = "variant", suppliers: { id: number; name: string }[] = []) {
    return mount(Show, {
        props: {
            business: { id: 1, name: "Shop" },
            product: {
                id: 1,
                name_ar: "كابل كهرباء",
                name_en: "Electric Cable",
                sku: "CAB-1",
                barcode: "6221001234567",
                product_type: productType,
                status: "active",
                minimum_stock: "5",
                reorder_quantity: "10",
                default_supplier_id: null,
                category: { id: 1, name_ar: "تأسيس" },
                brand: { id: 1, name: "Schneider" },
                variants: [
                    {
                        id: 1,
                        name: "أحمر",
                        sku: "V-RED",
                        barcode: null,
                        is_active: true,
                    },
                ],
                attributes: [
                    {
                        id: 1,
                        attribute_name: "اللون",
                        attribute_type: "text",
                        attribute_value: "أحمر",
                        options: null,
                    },
                ],
                aliases: [{ id: 1, alias: "سلك" }],
                product_units: [],
            },
            images: [],
            units: [],
            price_lists: [],
            prices: [],
            suggested_prices: {},
            supplier_codes: [],
            duplicate_candidates: [],
            relationships: [],
            relationshipTypes: ["substitute", "complement", "accessory", "compatible", "upgrade"],
            suppliers,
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
        global: {
            mocks: { $t: (key: string) => key },
            stubs: {
                AppLayout: { template: "<div><slot /></div>" },
                ConfirmDialog: { template: "<div />" },
                EmptyState: { template: "<div />" },
            },
        },
    });
}

describe("Catalog/Products/Show", () => {
    it("renders the product, its variant, attribute and alias", () => {
        const wrapper = mountShow();

        expect(wrapper.text()).toContain("كابل كهرباء");
        expect(wrapper.text()).toContain("CAB-1");
        expect(wrapper.text()).toContain("V-RED");
        expect(wrapper.text()).toContain("سلك");
    });

    it("lays out the header as a card with a details grid and a status badge", () => {
        const wrapper = mountShow();

        expect(wrapper.find("h1").classes()).toContain("text-2xl");
        expect(wrapper.find("dl").classes()).toContain("grid");
        expect(wrapper.find("dl").text()).toContain("CAB-1");
        expect(wrapper.find("dl").text()).toContain("تأسيس");
        // The status shows as a pill, not as a plain row.
        const badge = wrapper.find("span.rounded-full");
        expect(badge.exists()).toBe(true);
        expect(badge.text()).toContain("catalog.active");
    });

    it("shows the variant form only for variant-type products", () => {
        const variantWrapper = mountShow("variant");
        const stockWrapper = mountShow("stock");

        expect(variantWrapper.text()).toContain("catalog.add_variant");
        expect(stockWrapper.text()).not.toContain("catalog.add_variant");
    });

    it("picks the supplier code's supplier from a list instead of a typed id", () => {
        const wrapper = mountShow("stock", [{ id: 7, name: "ABB" }]);

        const form = wrapper
            .findAll("form")
            .find((candidate) => candidate.text().includes("catalog.add_supplier_code"));
        expect(form?.exists()).toBe(true);

        const select = form?.find("select");
        expect(select?.exists()).toBe(true);
        expect(select?.text()).toContain("ABB");
    });

    it("renders supplier codes with the supplier name (F3.5, Batch B)", () => {
        const wrapper = mount(Show, {
            props: {
                business: { id: 1, name: "Shop" },
                product: {
                    id: 1,
                    name_ar: "كابل كهرباء",
                    name_en: "Electric Cable",
                    sku: "CAB-1",
                    barcode: "6221001234567",
                    product_type: "stock",
                    status: "active",
                    minimum_stock: "5",
                    reorder_quantity: "10",
                    default_supplier_id: null,
                    category: { id: 1, name_ar: "تأسيس" },
                    brand: { id: 1, name: "Schneider" },
                    variants: [],
                    attributes: [],
                    aliases: [],
                    product_units: [],
                },
                images: [],
                units: [],
                price_lists: [],
                prices: [],
                suggested_prices: {},
                supplier_codes: [
                    {
                        id: 1,
                        supplier_id: 5,
                        supplier_code: "SUP-777",
                        supplier_name: "كابل سويدي 16مم",
                    },
                ],
                duplicate_candidates: [
                    {
                        id: 2,
                        name_ar: "لمبه ليد 9 وات",
                        sku: "LED-9X",
                        barcode: "6221002222222",
                        matched_on: ["name"],
                    },
                ],
                relationships: [],
                relationshipTypes: [
                    "substitute",
                    "complement",
                    "accessory",
                    "compatible",
                    "upgrade",
                ],
                suppliers: [{ id: 5, name: "السويدي" }],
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
            global: {
                mocks: {
                    $t: (key: string, params?: Record<string, string>) =>
                        params?.id !== undefined ? `${key}:${params.id}` : key,
                },
                stubs: {
                    AppLayout: { template: "<div><slot /></div>" },
                    ConfirmDialog: { template: "<div />" },
                    EmptyState: { template: "<div />" },
                },
            },
        });

        expect(wrapper.text()).toContain("SUP-777");
        expect(wrapper.text()).toContain("كابل سويدي 16مم");
        expect(wrapper.text()).toContain("السويدي");
        // Duplicate candidate (F3.6) renders with its match
        // reason and a merge button.
        expect(wrapper.text()).toContain("لمبه ليد 9 وات");
        expect(wrapper.text()).toContain("LED-9X");
        expect(wrapper.text()).toContain("catalog.merge");
    });
});
