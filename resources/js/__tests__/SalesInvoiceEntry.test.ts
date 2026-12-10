import { flushPromises, mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import SalesInvoiceForm from "../Pages/Business/Sales/SalesInvoiceForm.vue";

vi.mock("@inertiajs/vue3", () => ({
    useForm: (data: Record<string, unknown>) =>
        reactive({
            ...data,
            errors: {},
            processing: false,
            post: vi.fn(),
            put: vi.fn(),
            transform: vi.fn(),
        }),
    usePage: () => ({ props: { locale: "ar" } }),
}));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

describe("Sales invoice entry commit", () => {
    it("adds the searched item to the table without crashing", async () => {
        vi.useFakeTimers();
        const product = {
            id: 7,
            sku: "S201C25",
            name_ar: "قاطع أحادي 25 أمبير",
            name_en: null,
            barcode: null,
            unit_price: null,
            available_qty: "60.0000",
            unit_id: 1,
            unit_name: "قطعة",
        };
        vi.stubGlobal(
            "fetch",
            vi.fn(async (url: string) => ({
                ok: true,
                json: async () =>
                    url.includes("product-lookup")
                        ? { products: [product] }
                        : url.includes("pricing/preview")
                          ? {
                                price_list: { id: 1, name: "Retail" },
                                lines: [
                                    {
                                        product_id: 7,
                                        variant_id: null,
                                        unit_id: 1,
                                        unit_quantity: "1",
                                        unit_price: "215",
                                        gross: "215",
                                        line_discount: "0",
                                        net: "215",
                                        tax: "0",
                                        rate: "0",
                                        line_total: "215",
                                    },
                                ],
                                gross_total: "215",
                                line_discount_total: "0",
                                invoice_discount_total: "0",
                                net_total: "215",
                                tax_total: "0",
                                total: "215",
                                warnings: [],
                                violations: [],
                                credit: null,
                            }
                          : url.includes("cable-rolls")
                            ? { rolls: [] }
                            : { last: null, average: null, last_three: [] },
            })),
        );

        const wrapper = mount(SalesInvoiceForm, {
            props: {
                business: { id: 1, name: "Shop" },
                invoice: null,
                customers: [{ id: 1, name: "عميل الكاش", code: "", is_walk_in: true, phone: null }],
                warehouses: [{ id: 1, name: "المخزن الرئيسي" }],
                branches: [],
                salespeople: [],
                currencies: ["EGP"],
                baseCurrency: "EGP",
                products: [{ id: 7, name_ar: product.name_ar, sku: product.sku }],
                productUnits: [
                    {
                        product_id: 7,
                        unit_id: 1,
                        unit_name: "قطعة",
                        unit_role: "base",
                        conversion_factor: "1",
                    },
                ],
                productVariants: [],
                canEditPrice: true,
                cashAccounts: [],
                paymentMethods: [],
            },
            global: {
                mocks: { $t: (key: string) => key },
                stubs: { AppLayout: { template: "<div><slot /></div>" } },
            },
        });

        const search = wrapper.find('input[placeholder="sales.product_search_placeholder"]');
        await search.setValue("قاطع");
        await vi.advanceTimersByTimeAsync(300);
        await flushPromises();
        const result = wrapper.findAll("button").find((b) => b.text().includes(product.name_ar));
        expect(result).toBeDefined();
        await result!.trigger("mousedown");
        await flushPromises();

        const commit = wrapper
            .findAll("button")
            .find((b) => b.text().includes("sales.add_to_invoice"));
        expect(commit).toBeDefined();
        await commit!.trigger("click");
        await vi.advanceTimersByTimeAsync(500);
        await flushPromises();

        expect(wrapper.find("tbody").text()).toContain(product.name_ar);
        vi.useRealTimers();
    });
});
