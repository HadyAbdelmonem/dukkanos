import { mount } from "@vue/test-utils";
import { expect, it, vi } from "vitest";
import Statement from "../Pages/Business/Statements/PartyShow.vue";

const { get } = vi.hoisted(() => ({ get: vi.fn() }));
vi.mock("@inertiajs/vue3", () => ({ router: { get } }));

it.each([1, 2, 3, 4, 5])(
    "identifies cancellation, return, and refund lines, and displays cents (%i)",
    async () => {
        const common = {
            date: "2026-12-12",
            debit: "0.0000",
            credit: "17.1000",
            currency: "EGP",
            running_balance: "-17.1000",
        };
        const page = mount(Statement, {
            global: {
                stubs: { AppLayout: { template: "<div><slot /></div>" } },
                mocks: { $t: (key: string) => key },
            },
            props: {
                business: { id: 99, name: "Isolated QA" },
                partyType: "customer",
                partyId: 1,
                from: "2026-12-01",
                to: "2026-12-31",
                whatsappUrl: null,
                statement: {
                    party: { name: "QA", code: "Q", opening_balance: "0.0000" },
                    opening_balance: "0.0000",
                    currency_balances: [],
                    closing_balance: "-17.1000",
                    lines: [
                        { ...common, type: "document_cancelled", number: "INV-1" },
                        { ...common, type: "sales_return", number: "SRT-1" },
                        {
                            ...common,
                            type: "refund",
                            number: "PAY-1",
                            debit: "17.1000",
                            credit: "0.0000",
                            running_balance: "0.0000",
                        },
                    ],
                },
            },
        });
        expect(page.get("tbody tr:first-child").text()).toContain("statements.document_cancelled");
        expect(page.get("tbody tr:nth-child(2)").text()).toContain("statements.sales_return");
        expect(page.get("tbody tr:last-child").text()).toContain("statements.refund");
        expect(page.get("tbody").text()).toContain("17.10");
        expect(page.text()).not.toContain("17.1000");
        expect(page.get("tbody").text()).toContain("12/12/2026");
        expect(
            page.get<HTMLInputElement>('input[aria-label="statements.from"]').element.value,
        ).toBe("01/12/2026");
        await page.get('input[aria-label="statements.from"]').setValue("03/11/2026");
        await page.get('input[aria-label="statements.to"]').setValue("22/12/2026");
        await page.get("form").trigger("submit");
        expect(get).toHaveBeenLastCalledWith(
            "/businesses/99/parties/customer/1/statement",
            { from: "2026-11-03", to: "2026-12-22" },
            expect.anything(),
        );
        page.unmount();
    },
);
