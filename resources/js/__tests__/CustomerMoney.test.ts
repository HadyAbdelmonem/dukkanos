import { mount } from "@vue/test-utils";
import { expect, it, vi } from "vitest";
import Customer from "../Pages/Parties/Customers/Show.vue";

vi.mock("@inertiajs/vue3", () => ({
    Link: { template: "<a><slot /></a>" },
    useForm: () => ({ errors: {} }),
}));

it.each([1, 2, 3, 4, 5])("prints two-decimal balances and limits on the customer card (%i)", () => {
    const page = mount(Customer, {
        global: {
            stubs: { AppLayout: { template: "<div><slot /></div>" } },
            mocks: { $t: (key: string) => key },
        },
        props: {
            business: { id: 99, name: "QA" },
            customer: {
                id: 1,
                code: "QA",
                name: "QA",
                group_id: null,
                phone: null,
                email: null,
                tax_id: null,
                group_name: null,
                price_list_name: null,
                credit_limit: "50000.0000",
                payment_terms_days: 15,
                default_price_list_id: null,
                status: "active",
                notes: null,
                opening_balance: "0.0000",
                tags: null,
                is_walk_in: false,
                merged_into_customer_id: null,
                merged_into_name: null,
                marketing_consent: false,
                contacts: [],
                addresses: [],
            },
            openingEntry: null,
            linkedRecords: null,
            canExportData: false,
            canAnonymize: false,
            balance: "17.1000",
            overdue: "1.0000",
            canManage: false,
            aging: {
                buckets: {
                    current: "17.1000",
                    days_1_30: "0.0000",
                    days_31_60: "0.0000",
                    days_61_90: "0.0000",
                    days_90_plus: "0.0000",
                },
                total_outstanding: "17.1000",
            },
        },
    });
    expect(page.text()).toContain("17.10");
    expect(page.text()).toContain("50,000.00");
    expect(page.text()).not.toContain("17.1000");
    expect(page.text()).not.toContain("50000.0000");
    page.unmount();
});
