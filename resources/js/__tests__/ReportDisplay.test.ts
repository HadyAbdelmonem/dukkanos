import { mount } from "@vue/test-utils";
import { expect, it } from "vitest";
import Report from "../Pages/Business/Reports/Show.vue";

it.each([1, 2, 3, 4, 5])(
    "formats money without changing count and renders only meaningful totals (%i)",
    async () => {
        const report = {
            id: "test",
            basis: "accrual",
            currency: "EGP",
            from: "2026-12-01",
            to: "2026-12-31",
            branch_id: null,
            note: null,
            columns: [
                { key: "name", label: "Name" },
                { key: "amount", label: "Amount" },
                { key: "quantity", label: "Quantity" },
            ],
            rows: [{ name: "Sample", amount: "17.1000", quantity: "4.005" }],
        };
        const page = mount(Report, {
            global: {
                stubs: { AppLayout: { template: "<div><slot /></div>" } },
                mocks: { $t: (key: string) => key },
            },
            props: {
                business: { id: 99, name: "QA" },
                branches: [],
                estimates: { total: 0, by_type: {} },
                report: { ...report, totals: { unrelated: "17.1000" } },
            },
        });
        expect(page.get("tbody").text()).toContain("17.10");
        expect(page.get("tbody").text()).not.toContain("17.1000");
        expect(page.get("tbody").text()).toContain("4.005");
        expect(page.find("tfoot").exists()).toBe(false);
        await page.setProps({ report: { ...report, totals: { amount: "0.0000" } } });
        expect(page.get("tfoot").text()).toContain("0.00");
        page.unmount();
    },
);
