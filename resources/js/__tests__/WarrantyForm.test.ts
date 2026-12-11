import { flushPromises, mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import WarrantyForm from "../Pages/Business/Sales/WarrantyForm.vue";

// Warranty form (F8.15, v3 item 5): the save button is disabled
// while no invoice line is selected, and the form must say why
// ("اختر بند الفاتورة أولاً") until a line is picked.
vi.mock("@inertiajs/vue3", () => ({
    useForm: (data: Record<string, unknown>) =>
        reactive({
            ...data,
            errors: {},
            processing: false,
            post: vi.fn(),
        }),
}));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

describe("Business/Sales/WarrantyForm", () => {
    const lines = [
        {
            id: 11,
            product: { id: 1, name_ar: "قاطع", sku: "S201C16" },
            variant: null,
            unit: { id: 1, name_ar: "قطعة" },
            unit_quantity: "2",
            warranties_count: 0,
        },
    ];

    function mountPage() {
        vi.stubGlobal(
            "fetch",
            vi.fn(async () => ({ ok: true, json: async () => ({ lines }) })),
        );

        return mount(WarrantyForm, {
            props: {
                business: { id: 1, name: "Shop" },
                warranty: null,
                invoices: [
                    {
                        id: 5,
                        document_number: "INV-1",
                        customer_name: "عميل اختبار",
                        posted_at: "2026-01-01",
                    },
                ],
            },
            global: {
                mocks: { $t: (key: string) => key },
                stubs: {
                    AppLayout: { template: "<div><slot /></div>" },
                    SalesPageHeader: { template: "<div />" },
                    SalesFormErrors: { template: "<div />" },
                    SalesEntitySearch: {
                        template:
                            '<button type="button" @click="$emit(\'update:model-value\', 5)">pick</button>',
                    },
                },
            },
        });
    }

    it("shows the hint and keeps save disabled while no line is selected", () => {
        const wrapper = mountPage();
        const button = wrapper.find('button[type="submit"]');

        expect(button.attributes("disabled")).toBeDefined();
        expect(wrapper.text()).toContain("warranty.select_line_first");
    });

    it("hides the hint and enables save once a line is selected", async () => {
        const wrapper = mountPage();

        // Pick the invoice (the stub emits its id), wait for the
        // lines fetch, then pick a line from the select.
        await wrapper.find("button").trigger("click");
        await flushPromises();

        const select = wrapper.find("select");
        expect(select.exists()).toBe(true);
        await select.setValue("11");

        const button = wrapper.find('button[type="submit"]');
        expect(button.attributes("disabled")).toBeUndefined();
        expect(wrapper.text()).not.toContain("warranty.select_line_first");
    });
});
