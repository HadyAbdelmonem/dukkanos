import { mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import ReturnShow from "../Pages/Business/Purchasing/ReturnShow.vue";
import RmaShow from "../Pages/Business/Purchasing/RmaShow.vue";

const stockError = "الكمية المطلوبة أكبر من المخزون المتاح.";
vi.mock("@inertiajs/vue3", () => ({
    useForm: (data: object) => {
        const form = reactive({ ...data, errors: {}, processing: false, post: vi.fn() });
        form.post.mockImplementation(() => {
            form.errors = { quantity: stockError };
        });
        return form;
    },
}));
const global = {
    mocks: { $t: (key: string) => key, $date: (date: unknown) => date },
    stubs: {
        AppLayout: { template: "<div><slot /></div>" },
        ConfirmDialog: {
            props: ["open"],
            emits: ["confirm"],
            template:
                '<button v-if="open" data-confirm @click="$emit(\'confirm\')">Confirm</button>',
        },
    },
};
const business = { id: 99, name: "Isolated QA" };
const common = {
    id: 1,
    document_number: "TEST-1",
    status: "draft",
    reason: null,
    total_amount: "10",
    supplier: null,
    warehouse: null,
    quarantine_warehouse: null,
    lines: [],
};
const cases = [
    {
        name: "return post",
        action: "purchasing.post_return",
        page: () =>
            mount(ReturnShow, {
                global,
                props: {
                    business,
                    canManage: true,
                    purchaseReturn: {
                        ...common,
                        invoice: null,
                        return_type: "linked",
                        disposition: "restock",
                    },
                },
            }),
    },
    {
        name: "RMA registration",
        action: "purchasing.log",
        page: () =>
            mount(RmaShow, {
                global,
                props: {
                    business,
                    canManage: true,
                    canDelete: true,
                    attachments: [],
                    rma: {
                        ...common,
                        customer_return_reference: null,
                        warranty_until: null,
                        out_of_warranty: false,
                        out_of_warranty_reason: null,
                        rejected_disposition: null,
                        logged_at: null,
                        sent_at: null,
                        resolved_at: null,
                        closed_at: null,
                    },
                },
            }),
    },
];
describe.each(cases)("$name", ({ page, action }) => {
    it.each([1, 2, 3, 4, 5])("shows the refusal reason on the unchanged draft (%i)", async () => {
        const wrapper = page();
        const button = wrapper.findAll("button").find((b) => b.text() === action);
        expect(button).toBeDefined();
        await button!.trigger("click");
        await wrapper.get("[data-confirm]").trigger("click");
        expect(wrapper.text()).toContain("purchasing.draft");
        expect(wrapper.find('[role="alert"]').text()).toContain(stockError);
        wrapper.unmount();
    });
});
