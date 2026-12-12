import { flushPromises, mount } from "@vue/test-utils";
import { afterEach, expect, it, vi } from "vitest";
import Pos from "../Pages/Business/Sales/Pos.vue";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@inertiajs/vue3", () => ({
    router: { reload: vi.fn() },
    usePage: () => ({ props: {} }),
    useForm: (data: object) => ({ ...data, errors: {} }),
}));
afterEach(() => vi.unstubAllGlobals());
function mountedPos(savedTotal: string) {
    const walkInCustomer = { id: 3, name: "Test", code: "QA", is_walk_in: true };
    return mount(Pos, {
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
                subtotal_amount: savedTotal,
                tax_amount: "0.0000",
                total_amount: savedTotal,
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
}

it.each([1, 2, 3, 4, 5])("explains why a saved zero-total cart cannot post (%i)", () => {
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue({ ok: false }));
    const page = mountedPos("0.0000");
    const button = page.findAll("button").find((b) => b.text() === "sales.checkout");
    expect(button?.attributes()).toHaveProperty("disabled");
    expect(page.text()).toContain("sales.checkout_zero_total");
    page.unmount();
});

it.each([1, 2, 3, 4, 5])(
    "uses the saved total for payment while the tax preview refreshes (%i)",
    async () => {
        vi.useFakeTimers();
        try {
            const preview = {
                lines: [],
                gross_total: "100",
                line_discount_total: "0",
                invoice_discount_total: "0",
                net_total: "100",
                tax_total: "14",
                total: "0.00",
                warnings: [],
                violations: [],
                credit: null,
            };
            const fetch = vi.fn().mockImplementation((url: string) =>
                Promise.resolve({
                    ok: true,
                    json: async () =>
                        url.endsWith("/preview")
                            ? preview
                            : { invoice: { id: 1, total_amount: "114.00" } },
                }),
            );
            vi.stubGlobal("fetch", fetch);
            const page = mountedPos("0.0000");
            await flushPromises();
            expect(page.text()).toContain("sales_pages.tax_exclusive_note");
            const inclusive = page
                .findAll("label")
                .find((l) => l.text().trim() === "sales.tax_inclusive_option")!;
            await inclusive.get('input[type="checkbox"]').setValue(true);
            await vi.advanceTimersByTimeAsync(410);
            await flushPromises();
            expect(page.text()).toContain("sales.tax_inclusive");
            expect(page.text()).not.toContain("sales_pages.tax_exclusive_note");
            const payloads = fetch.mock.calls
                .map(([, options]) => options?.body)
                .filter(Boolean)
                .map((body) => JSON.parse(body));
            expect(payloads.some((payload) => payload.is_tax_inclusive === true)).toBe(true);
            await page
                .findAll("button")
                .find((b) => b.text() === "sales.hold_cart")!
                .trigger("click");
            await flushPromises();
            expect(
                page
                    .findAll("button")
                    .find((b) => b.text() === "sales.checkout")
                    ?.attributes(),
            ).not.toHaveProperty("disabled");
            expect(page.text()).not.toContain("sales.checkout_zero_total");
            page.unmount();
        } finally {
            vi.useRealTimers();
        }
    },
);
