import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import CashSessionShow from "../Pages/Business/CashSessions/Show.vue";

// Cash session detail (F9.2): the handover recipient is picked
// from the business members, not typed as a user id.
describe("Business/CashSessions/Show", () => {
    function mountPage() {
        return mount(CashSessionShow, {
            props: {
                business: { id: 1, name: "Shop" },
                account: {
                    id: 1,
                    name_ar: "الخزنة الرئيسية",
                    name_en: "Main cashbox",
                    currency: "EGP",
                    type: "cashbox",
                },
                session: {
                    id: 1,
                    session_number: "SES-1",
                    status: "open",
                    float_amount: "1000.0000",
                    opening_balance: "1000.0000",
                    counted_closing: null,
                    expected_closing: null,
                    variance: null,
                    close_mode: null,
                    opened_at: "2026-12-03 12:00:00",
                    closed_at: null,
                    reviewed_at: null,
                    review_reason: null,
                    opening_note: null,
                    variance_reason: null,
                    opener: { id: 2, name: "Cashier" },
                    holder: { id: 2, name: "Cashier" },
                    closer: null,
                    reviewer: null,
                    handovers: [],
                },
                summary: {
                    inflows: "0.0000",
                    outflows: "0.0000",
                    drops: "0.0000",
                    payouts: "0.0000",
                    receipts: "0.0000",
                    count: 0,
                },
                movements: [],
                expectedClosing: null,
                denominations: ["200", "100"],
                members: [
                    { id: 2, name: "Cashier" },
                    { id: 3, name: "Manager" },
                ],
                canManage: true,
                canReview: true,
            },
            global: {
                mocks: { $t: (key: string) => key },
                stubs: {
                    AppLayout: { template: "<div><slot /></div>" },
                },
            },
        });
    }

    it("lists the members in the handover select instead of a user-id input", () => {
        const wrapper = mountPage();

        const select = wrapper.find("select#incoming_user_id");
        expect(select.exists()).toBe(true);
        expect(select.text()).toContain("Cashier");
        expect(select.text()).toContain("Manager");
        expect(wrapper.find("input#incoming_user_id").exists()).toBe(false);
    });
});
