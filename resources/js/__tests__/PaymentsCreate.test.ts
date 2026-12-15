import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import PaymentsCreate from "../Pages/Business/Payments/Create.vue";

// Record a payment / receipt (F5.6): the
// party is picked from a list, not typed
// by id, and every split field is labelled.
describe("Business/Payments/Create", () => {
    function mountPage() {
        return mount(PaymentsCreate, {
            props: {
                business: { id: 1, name: "Shop" },
                methods: [
                    {
                        id: 1,
                        code: "cash",
                        name_ar: "نقدي",
                        name_en: "Cash",
                        requires_reference: false,
                        split_eligible: true,
                        is_manual_entry: true,
                    },
                ],
                accounts: [
                    {
                        id: 2,
                        name_ar: "الخزنة",
                        name_en: "Cashbox",
                        type: "cashbox",
                        branch_id: null,
                        currency: "EGP",
                    },
                ],
                currencies: [{ code: "EGP", name_ar: "جنيه", name_en: "Pound", symbol: "ج.م" }],
                baseCurrency: "EGP",
                customers: [{ id: 10, name: "عميل اختبار" }],
                suppliers: [{ id: 20, name: "مورد اختبار" }],
                prefill: {
                    payment_type: "payment",
                    party_type: null,
                    party_id: null,
                    allocatable_type: null,
                    allocatable_id: null,
                },
                allocatableDocuments: [],
                withholdingRules: [],
            },
            global: {
                mocks: { $t: (key: string) => key },
                stubs: {
                    AppLayout: { template: "<div><slot /></div>" },
                },
            },
        });
    }

    it("picks the party from a list instead of a number input", async () => {
        const wrapper = mountPage();

        // No number input asks for the party id.
        expect(wrapper.find("#party_id").exists()).toBe(true);
        expect(wrapper.find("#party_id").element.tagName).toBe("SELECT");
        expect(wrapper.find("input#party_id").exists()).toBe(false);

        // The type select gates the party list.
        const typeSelect = wrapper.find("#party_type");
        expect(typeSelect.exists()).toBe(true);
        await typeSelect.setValue("customer");
        expect(wrapper.find("#party_id").text()).toContain("عميل اختبار");
        expect(wrapper.find("#party_id").text()).not.toContain("مورد اختبار");

        await typeSelect.setValue("supplier");
        expect(wrapper.find("#party_id").text()).toContain("مورد اختبار");
        expect(wrapper.find("#party_id").text()).not.toContain("عميل اختبار");
    });

    it("labels every split field", () => {
        const wrapper = mountPage();

        expect(wrapper.text()).toContain("payment_methods.method");
        expect(wrapper.text()).toContain("expenses.cash_account");
        expect(wrapper.text()).toContain("expenses.amount");
        expect(wrapper.text()).toContain("sales.operation_reference");
    });
});
