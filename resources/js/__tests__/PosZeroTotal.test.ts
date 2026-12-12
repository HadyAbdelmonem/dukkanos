import { mount } from "@vue/test-utils";
import { afterEach, expect, it, vi } from "vitest";
import Pos from "../Pages/Business/Sales/Pos.vue";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@inertiajs/vue3", () => ({
    router: {},
    usePage: () => ({ props: {} }),
    useForm: (data: object) => ({ ...data, errors: {} }),
}));
afterEach(() => vi.unstubAllGlobals());
it.each([1, 2, 3, 4, 5])("explains why a saved zero-total cart cannot post (%i)", () => {
    const fetch = vi.fn().mockResolvedValue({ ok: false });
    vi.stubGlobal("fetch", fetch);
    const walkInCustomer = { id: 3, name: "Test", code: "QA", is_walk_in: true };
    const page = mount(Pos, {
        global: {
            stubs: { AppLayout: { template: "<div><slot /></div>" } },
            mocks: { $t: (key: string) => key },
        },
        props: {
            business: { id: 99, name: "QA" },
            customers: [walkInCustomer],
            walkInCustomer,
            warehouses: [{ id: 8, name: "QA" }],
            branches: [],
            cashAccounts: [],
            paymentMethods: [],
            heldCarts: [],
            canManage: true,
            activeCart: {
                id: 1,
                document_number: "QA-001",
                status: "draft",
                customer_id: 3,
                warehouse_id: 8,
                branch_id: null,
                discount_amount: "100",
                invoice_discount_type: "percent",
                invoice_discount_value: "100",
                is_tax_inclusive: false,
                subtotal_amount: "0.0000",
                tax_amount: "0.0000",
                total_amount: "0.0000",
                currency: "EGP",
                notes: null,
                customer: walkInCustomer,
                lines: [
                    {
                        product_id: 1,
                        variant_id: null,
                        unit_id: 7,
                        unit_quantity: "1",
                        discount_percent: "0",
                        is_tax_inclusive: false,
                        cable_roll_id: null,
                        use_last_price: false,
                        product: { id: 1, name_ar: "QA", sku: "QA-1" },
                        variant: null,
                        unit: { id: 7, name_ar: "Unit" },
                    },
                ],
            },
        },
    });
    const button = page.findAll("button").find((b) => b.text() === "sales.checkout");
    expect(button?.attributes()).toHaveProperty("disabled");
    expect(page.text()).toContain("sales.checkout_zero_total");
    page.unmount();
});
