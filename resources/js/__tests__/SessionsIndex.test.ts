import { beforeEach, describe, expect, it, vi } from "vitest";
import { mount } from "@vue/test-utils";
import SessionsIndex from "../Pages/Sessions/Index.vue";

const mockDelete = vi.fn();
const mockPost = vi.fn();

// jsdom does not implement HTMLDialogElement.showModal/close; the
// ConfirmDialog calls them when its `open` prop changes.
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
    usePage: () => ({
        props: { locale: "ar", dir: "rtl", auth: { user: null }, flash: {} },
    }),
}));

const sessions = [
    {
        id: "current-session-id",
        ip_address: "127.0.0.1",
        user_agent: "TestBrowser/1.0",
        last_activity: "2026-12-01 04:00:00",
        is_current: true,
    },
    {
        id: "other-session-id",
        ip_address: "203.0.113.5",
        user_agent: "OtherBrowser/2.0",
        last_activity: "2026-12-01 03:00:00",
        is_current: false,
    },
];

describe("Sessions/Index", () => {
    it("lists sessions and marks the current one", () => {
        const wrapper = mount(SessionsIndex, {
            props: { sessions },
            global: {
                mocks: { $t: (key: string) => key },
                stubs: { AppLayout: { template: "<div><slot /></div>" } },
            },
        });

        expect(wrapper.text()).toContain("127.0.0.1");
        expect(wrapper.text()).toContain("203.0.113.5");
        expect(wrapper.text()).toContain("auth.current_session");
        // Only the other session gets a revoke button (the confirm
        // dialog's buttons live outside the list).
        expect(wrapper.findAll("li button")).toHaveLength(1);
    });

    it("asks for confirmation and revokes the other session", async () => {
        const wrapper = mount(SessionsIndex, {
            props: { sessions },
            global: {
                mocks: { $t: (key: string) => key },
                stubs: { AppLayout: { template: "<div><slot /></div>" } },
            },
        });

        await wrapper.find("li button").trigger("click");

        // Two confirm dialogs exist (revoke-others first, single-session
        // second); the single-session dialog's second button confirms.
        const dialogs = wrapper.findAll("dialog");
        expect(dialogs).toHaveLength(2);
        const dialogButtons = dialogs[1].findAll("button");
        expect(dialogButtons).toHaveLength(2);
        await dialogButtons[1].trigger("click");

        expect(mockDelete).toHaveBeenCalledWith("/sessions/other-session-id");
        expect(mockPost).not.toHaveBeenCalled();
    });

    it("asks for confirmation and revokes all other sessions", async () => {
        const wrapper = mount(SessionsIndex, {
            props: { sessions },
            global: {
                mocks: { $t: (key: string) => key },
                stubs: { AppLayout: { template: "<div><slot /></div>" } },
            },
        });

        // The revoke-others button sits above the list (the first button
        // with that label; the dialog's confirm button shares it).
        const revokeOthersButton = wrapper
            .findAll("button")
            .find((button) => button.text() === "auth.revoke_other_sessions");
        expect(revokeOthersButton).toBeDefined();
        await revokeOthersButton!.trigger("click");
        expect(mockPost).not.toHaveBeenCalled();

        // The revoke-others dialog is first; its second button confirms.
        const dialogs = wrapper.findAll("dialog");
        expect(dialogs).toHaveLength(2);
        const dialogButtons = dialogs[0].findAll("button");
        expect(dialogButtons).toHaveLength(2);
        await dialogButtons[1].trigger("click");

        expect(mockPost).toHaveBeenCalledWith(
            "/sessions/revoke-others",
            {},
            { preserveScroll: true },
        );
        expect(mockDelete).not.toHaveBeenCalled();
    });
});
