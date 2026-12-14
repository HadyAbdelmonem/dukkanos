import { mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import SalesReturnShow from "../Pages/Business/Sales/SalesReturnShow.vue";

// A posted return can be cancelled by reversal from its page: the
// button opens a reason panel and posts to the cancel endpoint. The
// reason is required by the server, and its refusal shows in the panel.
const postSpy = vi.fn();

vi.mock("@inertiajs/vue3", () => ({
    useForm: (data: object) => {
        const form = reactive({
            ...data,
            errors: {},
            processing: false,
            post: postSpy,
            delete: vi.fn(),
        });
        return form;
    },
}));

const global = {
    mocks: { $t: (key: string) => key, $date: (date: unknown) => date },
    stubs: {
        AppLayout: { template: "<div><slot /></div>" },
        AttributionBlock: true,
        SalesPageHeader: { template: "<div><slot /></div>" },
        ConfirmDialog: { props: ["open"], template: "<div />" },
    },
};

const postedReturn = {
    id: 4,
    document_number: "SRT-0002",
    status: "posted",
    return_type: "linked",
    disposition: "restock",
    settlement: "credit",
    reason: null,
    total_amount: "250.0000",
    subtotal_amount: "217.3900",
    tax_amount: "32.6100",
    applied_amount: "0.0000",
    posted_at: "2026-12-14 16:10:00",
    customer: { id: 13, name: "QA customer", code: "CUS-0003", is_walk_in: false },
    warehouse: { id: 1, name: "QA warehouse" },
    invoice: { id: 43, document_number: "INV-0004" },
    quarantine_warehouse: null,
    applied_to_invoice: null,
    refund_payment: null,
    exchange_invoice: null,
    lines: [],
};

describe("sales return show", () => {
    it("offers cancel by reversal on a posted return and posts the reason", async () => {
        const wrapper = mount(SalesReturnShow, {
            global,
            props: {
                business: { id: 4, name: "QA shop" },
                canManage: true,
                canPost: false,
                canCancel: true,
                canDelete: false,
                canExchange: false,
                salesReturn: postedReturn,
                warehouses: [],
                paymentMethods: [],
                cashAccounts: [],
                offsetInvoices: [],
                attribution: [],
                attachments: [],
            },
        });

        const button = wrapper
            .findAll("button")
            .find((b) => b.text() === "sales.cancel_return_button");
        expect(button).toBeDefined();

        // The reason panel is closed until asked for.
        expect(wrapper.find("input[maxlength='500']").exists()).toBe(false);

        await button!.trigger("click");
        const input = wrapper.get("input[maxlength='500']");
        await input.setValue("خطأ في الكمية");

        // The panel's form submits the reason to the cancel endpoint.
        const form = wrapper.findAll("form").find((f) => f.find("input[maxlength='500']").exists());
        await form!.trigger("submit");

        expect(postSpy).toHaveBeenCalledWith("/businesses/4/sales/returns/4/cancel");
        wrapper.unmount();
    });

    it("hides the action when the user may not cancel", () => {
        const wrapper = mount(SalesReturnShow, {
            global,
            props: {
                business: { id: 4, name: "QA shop" },
                canManage: false,
                canPost: false,
                canCancel: false,
                canDelete: false,
                canExchange: false,
                salesReturn: postedReturn,
                warehouses: [],
                paymentMethods: [],
                cashAccounts: [],
                offsetInvoices: [],
                attribution: [],
                attachments: [],
            },
        });

        expect(
            wrapper.findAll("button").some((b) => b.text() === "sales.cancel_return_button"),
        ).toBe(false);
        wrapper.unmount();
    });
});
