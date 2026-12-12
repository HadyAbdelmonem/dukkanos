import { mount } from "@vue/test-utils";
import { expect, it } from "vitest";
import DayClose from "../Pages/Business/DayCloses/Show.vue";

it.each([1, 2, 3, 4, 5])("gives each count input a label associated by account (%i)", () => {
    const page = mount(DayClose, {
        global: {
            stubs: { AppLayout: { template: "<div><slot /></div>" } },
            mocks: { $t: (key: string) => key, $date: (value: string) => value },
        },
        props: {
            business: { id: 99, name: "Isolated QA" },
            close: {
                id: 1,
                date: "2026-12-12",
                status: "draft",
                locked_by: null,
                locked_at: null,
                note: null,
            },
            canLock: true,
            hasDrift: false,
            drift: {},
            lines: [1, 2, 3].map((id) => ({
                id,
                cash_account: {
                    id,
                    name_ar: `خزنة ${id}`,
                    name_en: null,
                    currency: "EGP",
                    type: "cash",
                },
                opening_balance: "0",
                expected_close: "0",
                actual_close: null,
                variance: null,
                categories: [],
            })),
        },
    });
    for (const id of [1, 2, 3]) {
        const input = page.get(`#actual-close-${id}`).element as HTMLInputElement;
        expect(input.labels?.[0]?.textContent).toContain(`خزنة ${id}`);
        expect(input.labels?.[0]?.textContent).toContain("day_close.actual_close");
    }
    page.unmount();
});
