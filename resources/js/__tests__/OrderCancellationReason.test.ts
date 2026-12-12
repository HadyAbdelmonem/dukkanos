import { mount } from "@vue/test-utils";
import { expect, it, vi } from "vitest";
import { reactive } from "vue";
import Order from "../Pages/Business/Sales/SalesOrderShow.vue";

const post = vi.hoisted(() => vi.fn());
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@inertiajs/vue3", () => ({
    useForm: (data: object) => {
        const form = reactive({
            ...data,
            errors: {} as Record<string, string>,
            post,
            setError: (key: string, value: string) => {
                form.errors[key] = value;
            },
            clearErrors: () => {
                form.errors = {};
            },
        });
        return form;
    },
}));
it.each([1, 2, 3, 4, 5])("shows a reason error before cancelling a sale order (%i)", async () => {
    post.mockClear();
    const page = mount(Order, {
        global: {
            stubs: {
                AppLayout: { template: "<div><slot /></div>" },
                ConfirmDialog: {
                    props: ["open"],
                    emits: ["confirm"],
                    template: `<button v-if="open" data-confirm @click="$emit('confirm')">Confirm</button>`,
                },
            },
            mocks: { $t: (key: string) => key, $date: (value: string) => value },
        },
        props: {
            business: { id: 99, name: "Isolated QA" },
            invoices: [],
            depositPolicy: null,
            depositFeePercent: null,
            canManage: true,
            canConfirm: false,
            canFulfill: false,
            canDeposit: false,
            canCancel: true,
            canDelete: false,
            warehouses: [],
            paymentMethods: [],
            cashAccounts: [],
            order: {
                id: 8,
                document_number: "SO-TEST",
                status: "confirmed",
                discount_amount: "0",
                is_tax_inclusive: false,
                subtotal_amount: "0",
                tax_amount: "0",
                total_amount: "0",
                currency: "EGP",
                notes: null,
                confirmed_at: null,
                cancelled_at: null,
                cancel_reason: null,
                customer: null,
                branch: null,
                salesperson: null,
                warehouse: null,
                quotation: null,
                lines: [],
                deposits: [],
            },
        },
    });
    const area = page.get("textarea");
    await area.setValue("  ");
    const form = page.get("form:has(textarea)");
    await form.trigger("submit");
    expect(page.get("#order-cancel-reason-error").text()).toBe("sales.cancel_reason_required");
    expect(page.find("[data-confirm]").exists()).toBe(false);
    expect(post).not.toHaveBeenCalled();
    await area.setValue("Duplicate test order");
    await form.trigger("submit");
    await page.get("[data-confirm]").trigger("click");
    expect(post).toHaveBeenCalledWith("/businesses/99/sales/orders/8/cancel");
    page.unmount();
});
