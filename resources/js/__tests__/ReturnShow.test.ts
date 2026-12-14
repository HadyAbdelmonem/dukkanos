import { describe, expect, it, vi } from "vitest";
import { mount } from "@vue/test-utils";
import SalesReturnShow from "../Pages/Business/Sales/SalesReturnShow.vue";
import PurchaseReturnShow from "../Pages/Business/Purchasing/ReturnShow.vue";

// Fix v2 item 2: the return detail pages rendered blank. The
// backend sends Eloquent relations snake_case
// (quarantine_warehouse, applied_to_invoice, refund_payment,
// exchange_invoice — null when absent); the pages read
// camelCase keys, so `!== null` was true for undefined and
// `.name` threw. These props mirror the real Inertia payload.
vi.mock("@inertiajs/vue3", () => ({
    useForm: (data: Record<string, unknown> = {}) => ({
        ...data,
        errors: {},
        processing: false,
        post: vi.fn(),
        delete: vi.fn(),
        transform: () => ({ post: vi.fn() }),
    }),
}));

const global = {
    mocks: { $t: (key: string) => key },
    stubs: { AppLayout: { template: "<div><slot /></div>" } },
};

describe("Business/Sales/SalesReturnShow", () => {
    function mountPage(quarantineWarehouse: { id: number; name: string } | null) {
        return mount(SalesReturnShow, {
            props: {
                business: { id: 1, name: "Shop" },
                salesReturn: {
                    id: 1,
                    document_number: "SRT-0001",
                    status: "posted",
                    return_type: "linked",
                    disposition: "restock",
                    settlement: "credit",
                    subtotal_amount: "40.0000",
                    tax_amount: "5.6000",
                    total_amount: "45.6000",
                    reason: null,
                    applied_amount: null,
                    customer: null,
                    invoice: null,
                    warehouse: null,
                    quarantine_warehouse: quarantineWarehouse,
                    applied_to_invoice: null,
                    refund_payment: null,
                    exchange_invoice: null,
                    lines: [],
                },
                offsetInvoices: [],
                canManage: false,
                canPost: false,
                canExchange: false,
                canDelete: false,
                canCancel: false,
                paymentMethods: [],
                cashAccounts: [],
            },
            global,
        });
    }

    it("renders without a quarantine warehouse", () => {
        const wrapper = mountPage(null);
        expect(wrapper.text()).toContain("SRT-0001");
        expect(wrapper.text()).toContain("—");
    });

    it("renders the quarantine warehouse name when present", () => {
        const wrapper = mountPage({ id: 2, name: "Quarantine A" });
        expect(wrapper.text()).toContain("Quarantine A");
    });
});

describe("Business/Purchasing/ReturnShow", () => {
    function mountPage(quarantineWarehouse: { id: number; name: string } | null) {
        return mount(PurchaseReturnShow, {
            props: {
                business: { id: 1, name: "Shop" },
                purchaseReturn: {
                    id: 1,
                    document_number: "PRT-0001",
                    status: "posted",
                    return_type: "linked",
                    disposition: "restock",
                    reason: null,
                    total_amount: "100.0000",
                    supplier: null,
                    invoice: null,
                    warehouse: null,
                    quarantine_warehouse: quarantineWarehouse,
                    lines: [],
                },
                canManage: false,
            },
            global,
        });
    }

    it("renders without a quarantine warehouse", () => {
        const wrapper = mountPage(null);
        expect(wrapper.text()).toContain("PRT-0001");
        expect(wrapper.text()).toContain("—");
    });

    it("renders the quarantine warehouse name when present", () => {
        const wrapper = mountPage({ id: 2, name: "Quarantine B" });
        expect(wrapper.text()).toContain("Quarantine B");
    });
});
