import { mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import InvoiceShow from "../Pages/Business/Purchasing/InvoiceShow.vue";

// The server refuses to post a zero or negative purchase total
// (PostPurchaseInvoiceAction throws on the `total` key). The show page
// used to swallow that: the button looked dead. It now shows the reason
// the same way the return and RMA pages do.
const totalError = "purchasing.total_not_positive";

vi.mock("@inertiajs/vue3", () => ({
    useForm: (data: object) => {
        const form = reactive({ ...data, errors: {}, processing: false, post: vi.fn() });
        form.post.mockImplementation(() => {
            form.errors = { total: totalError };
        });
        return form;
    },
}));

const global = {
    mocks: { $t: (key: string) => key, $date: (date: unknown) => date },
    stubs: {
        AppLayout: { template: "<div><slot /></div>" },
        AttributionBlock: true,
    },
};

const invoice = {
    id: 6,
    document_number: "PI-0004",
    status: "draft",
    total_amount: "0.0000",
    paid_amount: "0.0000",
    outstanding_amount: "0.0000",
    supplier: { id: 2, name: "QA supplier", code: "SUP-0001" },
    warehouse: { id: 1, name: "QA warehouse" },
    lines: [],
    attachments: [],
    freight_amount: "0.0000",
    freight_allocation: "none",
    discount_amount: "0.0000",
    supplier_invoice_number: null,
    supplier_invoice_date: null,
    due_date: null,
    is_tax_inclusive: false,
    exchange_rate: "1.0000",
    posted_at: null,
    notes: null,
    cancelled_at: null,
    cancel_reason: null,
    supplier_id: 2,
    receipt: null,
    currency: "EGP",
};

describe("purchase invoice show", () => {
    it("shows the reason the post was refused", async () => {
        const wrapper = mount(InvoiceShow, {
            global,
            props: {
                business: { id: 4, name: "QA shop" },
                canManage: true,
                canPay: false,
                canReturn: false,
                canCancel: false,
                invoice,
                journalEntry: null,
                allocatedAmount: "0.0000",
                outstandingAmount: "0.0000",
                returnedAmount: "0.0000",
                costChanges: [],
                attachments: [],
                attribution: [],
            },
        });

        expect(wrapper.find('[role="alert"]').exists()).toBe(false);

        const postButton = wrapper.findAll("button").find((b) => b.text() === "purchasing.post");
        expect(postButton).toBeDefined();
        await postButton!.trigger("submit");
        await wrapper.find("form").trigger("submit");

        expect(wrapper.find('[role="alert"]').text()).toContain(totalError);
        wrapper.unmount();
    });
});
