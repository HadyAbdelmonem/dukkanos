import { mount } from "@vue/test-utils";
import { expect, it, vi } from "vitest";
import Chart from "../Pages/Accounting/Chart/Index.vue";
const patch = vi.hoisted(() => vi.fn());
vi.mock("@inertiajs/vue3", () => ({
    Link: true,
    router: { patch },
    usePage: () => ({ props: {} }),
}));
vi.mock("laravel-vue-i18n", () => ({
    trans: (key: string, params: { balance: string }) => `${key} ${params.balance}`,
}));
it.each([1, 2, 3, 4, 5])(
    "shows the balance before deactivation and waits for confirmation (%i)",
    async () => {
        patch.mockClear();
        const confirm = vi
            .spyOn(window, "confirm")
            .mockReturnValueOnce(false)
            .mockReturnValueOnce(true);
        const page = mount(Chart, {
            global: {
                stubs: {
                    AppLayout: { template: "<div><slot /></div>" },
                    PrintButton: true,
                    Link: true,
                },
                mocks: { $t: (key: string) => key },
            },
            props: {
                business: { id: 99, name: "Isolated QA" },
                types: ["asset"],
                normalBalances: ["debit"],
                accounts: [
                    {
                        id: 3,
                        code: "100",
                        name_ar: "QA",
                        name_en: null,
                        parent_id: null,
                        account_type: "asset",
                        normal_balance: "debit",
                        is_system: false,
                        is_active: true,
                        balance: "17.1000",
                    },
                ],
            },
        });
        const toggle = page
            .findAll("button")
            .find((b) => b.text() === "accounting.chart_deactivate");
        expect(toggle).toBeDefined();
        await toggle!.trigger("click");
        expect(confirm).toHaveBeenCalledWith("accounting.chart_deactivate_balance 17.10");
        expect(patch).not.toHaveBeenCalled();
        await toggle!.trigger("click");
        expect(patch).toHaveBeenCalledWith(
            "/businesses/99/accounting/chart/3/active",
            { is_active: false },
            { preserveScroll: true },
        );
        confirm.mockRestore();
        page.unmount();
    },
);
