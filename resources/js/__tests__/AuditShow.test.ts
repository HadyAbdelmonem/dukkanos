import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import Show from "../Pages/Business/Audit/Show.vue";

// Audit detail rendering (F2.6). Values render with text
// interpolation only (no v-html anywhere in the audit UI), so a
// change value containing markup must appear as literal text and
// must never create an element.
function mountShow() {
    return mount(Show, {
        props: {
            business: { id: 1, name: "Shop" },
            log: {
                id: 1,
                action: "business.updated",
                action_label: "Business updated",
                actor: { id: 1, name: "Owner", email: "owner@example.com" },
                entity_type: "Business",
                entity_label: "Business",
                entity_id: 1,
                created_at: "2026-12-01 15:00",
                ip_address: "127.0.0.1",
                user_agent: "Test Agent",
                diff: [
                    {
                        field: "name",
                        field_label: "Name",
                        old: "Shop",
                        new: '<img src=x onerror=alert("xss")>',
                        changed: true,
                    },
                    {
                        field: "note",
                        field_label: "Note",
                        old: "",
                        new: '<script>alert("xss")</script>',
                        changed: false,
                    },
                ],
            },
            timezone: "Africa/Cairo",
        },
        global: {
            mocks: { $t: (key: string) => key, $datetime: (value: string) => value },
            stubs: { AppLayout: { template: "<div><slot /></div>" } },
        },
    });
}

describe("Business/Audit/Show", () => {
    it("renders malicious change values as text, never as elements", () => {
        const wrapper = mountShow();

        expect(wrapper.find("img").exists()).toBe(false);
        expect(wrapper.find("script").exists()).toBe(false);
        expect(wrapper.text()).toContain('<img src=x onerror=alert("xss")>');
        expect(wrapper.text()).toContain('<script>alert("xss")</script>');
    });
});
