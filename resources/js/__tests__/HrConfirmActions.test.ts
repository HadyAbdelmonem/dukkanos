import { mount } from "@vue/test-utils";
import { afterEach, expect, it, vi } from "vitest";
import Payroll from "../Pages/Hr/Payroll/Show.vue";
import Leaves from "../Pages/Hr/Leaves/Index.vue";

const router = vi.hoisted(() => ({ post: vi.fn(), delete: vi.fn(), patch: vi.fn() }));
vi.mock("@inertiajs/vue3", () => ({
    router,
    useForm: (data: object) => ({ ...data, errors: {} }),
}));
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => `translated:${key}` }));
const global = {
    stubs: { AppLayout: { template: "<div><slot /></div>" } },
    mocks: {
        $t: (key: string) => key,
        $datetime: (value: string) => value,
        $date: (value: string) => value,
    },
};
const business = { id: 99, name: "Isolated QA" };
const leaf = {
    id: 42,
    employee_id: 1,
    employee_name: "QA",
    employee_code: "T",
    type: "annual",
    start_date: "2026-12-01",
    end_date: "2026-12-01",
    days: "1",
    status: "pending",
    reason: null,
};
const payroll = () =>
    mount(Payroll, {
        global,
        props: {
            business,
            locale: "ar",
            alreadyPaidEmployeeIds: [],
            payslips: [],
            rates: { employee: 0, employer: 0, min_wage: 0, max_wage: 0 },
            run: {
                id: 8,
                period: "2026-12",
                status: "draft",
                employees_count: 0,
                gross_total: "0",
                insurance_total: "0",
                employer_insurance_total: "0",
                tax_total: "0",
                net_total: "0",
                closed_at: null,
            },
        },
    });
const leaves = () =>
    mount(Leaves, {
        global,
        props: {
            business,
            year: 2026,
            locale: "ar",
            requests: [leaf],
            balances: [],
            employees: [],
            types: ["annual"],
        },
    });
afterEach(() => {
    vi.restoreAllMocks();
    vi.clearAllMocks();
});
it.each(Array.from({ length: 5 }, (_, i) => i + 1))(
    "payroll close shows a translated prompt (%i)",
    async () => {
        const confirm = vi.spyOn(window, "confirm").mockReturnValue(true);
        const page = payroll();
        await page.get("button.btn-primary").trigger("click");
        expect(confirm).toHaveBeenCalledWith("translated:hr.close_confirm");
        expect(router.post).toHaveBeenCalledWith("/businesses/99/hr/payroll/8/close");
        page.unmount();
    },
);
it.each(Array.from({ length: 5 }, (_, i) => i + 1))(
    "payroll deletion shows a translated prompt (%i)",
    async () => {
        const confirm = vi.spyOn(window, "confirm").mockReturnValue(false);
        const page = payroll();
        const button = page.findAll("button").find((b) => b.text().includes("hr.delete"));
        expect(button).toBeDefined();
        await button!.trigger("click");
        expect(confirm).toHaveBeenCalledWith("translated:hr.confirm_delete_run");
        expect(router.delete).not.toHaveBeenCalled();
        page.unmount();
    },
);
it.each(Array.from({ length: 5 }, (_, i) => i + 1))(
    "leave deletion shows a translated prompt (%i)",
    async () => {
        const confirm = vi.spyOn(window, "confirm").mockReturnValue(true);
        const page = leaves();
        const button = page.findAll("button").find((b) => b.text().includes("hr.delete"));
        expect(button).toBeDefined();
        await button!.trigger("click");
        expect(confirm).toHaveBeenCalledWith("translated:hr.confirm_delete_leave");
        expect(router.delete).toHaveBeenCalledWith("/businesses/99/hr/leaves/42", {
            preserveScroll: true,
        });
        page.unmount();
    },
);
