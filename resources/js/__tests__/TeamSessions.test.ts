import { beforeEach, describe, expect, it, vi } from "vitest";
import { mount } from "@vue/test-utils";
import TeamSessions from "../Pages/Business/Members/Sessions.vue";

const mockDelete = vi.fn();
const mockPost = vi.fn();

beforeEach(() => {
    mockDelete.mockClear();
    mockPost.mockClear();
    HTMLDialogElement.prototype.showModal = vi.fn();
    HTMLDialogElement.prototype.close = vi.fn();
});

vi.mock("@inertiajs/vue3", () => ({
    router: {
        delete: (...args: unknown[]) => mockDelete(...args),
        post: (...args: unknown[]) => mockPost(...args),
    },
    Link: { template: "<a><slot /></a>", props: ["href"] },
    usePage: () => ({
        props: { locale: "ar", dir: "rtl", auth: { user: null }, flash: {} },
    }),
}));

const props = {
    business: { id: 1, name: "محل الفريق" },
    member: {
        id: 7,
        status: "active",
        is_self: false,
        user: { id: 2, name: "الكاشير", email: "cashier@team.test" },
        roles: [{ role_name: "Cashier", template: "cashier" }],
    },
    canRevoke: true,
    sessions: [
        {
            reference: "0123456789abcdef",
            ip_address: "198.51.100.9",
            device_type: "mobile",
            browser: "safari",
            os: "ios",
            started_at: "2026-12-13 10:00:00",
            last_activity_at: "2026-12-13 10:30:00",
            is_current: false,
            is_new_device: true,
            two_factor_pending: true,
        },
    ],
    history: [
        {
            id: 3,
            reference: "fedcba9876543210",
            ip_address: "203.0.113.5",
            device_type: "desktop",
            browser: "chrome",
            os: "windows",
            is_new_device: false,
            two_factor_required: false,
            two_factor_pending: false,
            logged_in_at: "2026-12-11 09:00:00",
            logged_out_at: "2026-12-11 12:00:00",
            ended_reason: "logout",
            revoked_by_name: null,
            is_active: false,
        },
    ],
    retentionDays: 90,
};

function mountPage(overrides: Record<string, unknown> = {}) {
    return mount(TeamSessions, {
        props: { ...props, ...overrides },
        global: {
            mocks: {
                $t: (key: string) => key,
                $datetime: (value: string | null) => value ?? "",
            },
            stubs: { AppLayout: { template: "<div><slot /></div>" } },
        },
    });
}

describe("Business/Members/Sessions (Phase 21)", () => {
    it("shows device, badges, IP and history without raw session data", () => {
        const wrapper = mountPage();

        expect(wrapper.text()).toContain("الكاشير");
        expect(wrapper.text()).toContain("members.device_mobile");
        expect(wrapper.text()).toContain("members.new_device");
        expect(wrapper.text()).toContain("members.two_factor_pending");
        expect(wrapper.text()).toContain("198.51.100.9");
        expect(wrapper.text()).toContain("members.ended_logout");
        expect(wrapper.text()).not.toContain("0123456789abcdef");
    });

    it("revokes one session by opaque reference after confirmation", async () => {
        const wrapper = mountPage();

        const revokeButton = wrapper
            .findAll("li button")
            .find((button) => button.text().includes("members.revoke_session"));
        expect(revokeButton).toBeDefined();
        await revokeButton?.trigger("click");

        const dialogs = wrapper.findAll("dialog");
        const confirm = dialogs[0].findAll("button")[1];
        await confirm.trigger("click");

        expect(mockDelete).toHaveBeenCalledWith(
            "/businesses/1/members/7/sessions/0123456789abcdef",
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it("hides revoke controls when the actor cannot revoke", () => {
        const wrapper = mountPage({ canRevoke: false });

        expect(wrapper.find("input").exists()).toBe(false);
        expect(wrapper.findAll("li button")).toHaveLength(0);
    });
});
