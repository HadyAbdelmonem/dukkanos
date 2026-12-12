import { flushPromises, mount } from "@vue/test-utils";
import { afterEach, expect, it, vi } from "vitest";
import Alerts from "../Pages/Business/Alerts/Index.vue";

const { reload } = vi.hoisted(() => ({ reload: vi.fn() }));
vi.mock("@inertiajs/vue3", () => ({
    router: { reload },
    Link: { template: "<a><slot /></a>" },
    useForm: (data: object) => ({ ...data, errors: {} }),
}));
vi.mock("laravel-vue-i18n", () => ({
    trans: (key: string, counts?: { created: string; resolved: string }) =>
        counts ? `${key} ${counts.created}/${counts.resolved}` : key,
}));
afterEach(() => {
    vi.unstubAllGlobals();
    reload.mockClear();
});

function render(canEvaluate: boolean) {
    return mount(Alerts, {
        props: {
            business: { id: 99, name: "QA" },
            alerts: [],
            groups: null,
            unreadCount: 0,
            rules: [],
            canEvaluate,
            pagination: { current_page: 1, last_page: 1, total: 0, per_page: 20 },
            filters: { rule_key: null, status: null, unread: false, group: null },
        },
        global: {
            stubs: { AppLayout: { template: "<div><slot /></div>" } },
            mocks: { $t: (key: string) => key },
        },
    });
}

it.each([1, 2, 3, 4, 5])(
    "shows progress and a result even when there are zero new alerts (%i)",
    async () => {
        let finish!: (value: unknown) => void;
        const response = new Promise((resolve) => {
            finish = resolve;
        });
        const fetch = vi.fn().mockReturnValue(response);
        vi.stubGlobal("fetch", fetch);
        const page = render(true);
        const button = page.findAll("button").find((b) => b.text() === "alerts.evaluate")!;
        await button.trigger("click");
        expect(button.attributes()).toHaveProperty("disabled");
        expect(page.get('[role="status"]').text()).toBe("alerts.evaluating");
        expect(fetch).toHaveBeenCalledTimes(1);
        finish({ ok: true, json: async () => ({ created: 0, resolved: 0, recipients: 0 }) });
        await flushPromises();
        expect(page.get('[role="status"]').text()).toBe("alerts.evaluate_done 0/0");
        expect(button.attributes()).not.toHaveProperty("disabled");
        expect(reload).toHaveBeenCalledTimes(1);
        page.unmount();
    },
);

it.each([1, 2, 3, 4, 5])(
    "shows failure, and does not offer an unauthorized action (%i)",
    async () => {
        const fetch = vi.fn().mockResolvedValue({ ok: false });
        vi.stubGlobal("fetch", fetch);
        const viewer = render(false);
        expect(viewer.text()).not.toContain("alerts.evaluate");
        viewer.unmount();
        const page = render(true);
        await page
            .findAll("button")
            .find((b) => b.text() === "alerts.evaluate")!
            .trigger("click");
        await flushPromises();
        expect(page.get('[role="alert"]').text()).toBe("alerts.action_failed");
        expect(reload).not.toHaveBeenCalled();
        page.unmount();
    },
);
