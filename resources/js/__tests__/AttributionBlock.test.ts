import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import AttributionBlock from "../Components/AttributionBlock.vue";
import { formatDateTime } from "../utils/format";

// Phase 20 (F20.4/F20.7/F20.8): one block with creator, poster
// and collector, dd/mm/yyyy timestamps, an inferred badge on a
// backfilled poster, and no-print so it can never reach paper.
describe("AttributionBlock", () => {
    it("shows creator, poster and collector with role and dd/mm/yyyy time", () => {
        const wrapper = mount(AttributionBlock, {
            props: {
                entries: [
                    {
                        key: "created_by",
                        column: "created_by",
                        user: { id: 1, name: "أحمد المنشئ", role: "كاشير" },
                        at: "2026-12-13T10:00:00+02:00",
                        backfilled: false,
                        document_number: null,
                    },
                    {
                        key: "posted_by",
                        column: "posted_by",
                        user: { id: 2, name: "باسم المرحل", role: "مدير" },
                        at: "2026-12-13T11:30:00+02:00",
                        backfilled: true,
                        document_number: null,
                    },
                    {
                        key: "collected_by",
                        column: "collected_by",
                        user: { id: 3, name: "جمال المحصل", role: null },
                        at: "2026-12-13T12:00:00+02:00",
                        backfilled: false,
                        document_number: "PAY-0001",
                    },
                ],
            },
            global: {
                mocks: {
                    $t: (key: string) => key,
                    $datetime: (value: string) => formatDateTime(value, "ar"),
                },
            },
        });

        const text = wrapper.text();
        expect(text).toContain("أحمد المنشئ");
        expect(text).toContain("باسم المرحل");
        expect(text).toContain("جمال المحصل");
        expect(text).toContain("PAY-0001");
        expect(text).toContain("13/12/2026");
        expect(text).toContain("attribution.backfilled_short");
        expect(wrapper.find("[data-attribution-block]").classes()).toContain("no-print");
    });

    it("renders nothing without entries and says not posted yet for a null poster", () => {
        const empty = mount(AttributionBlock, {
            props: { entries: [] },
            global: { mocks: { $t: (key: string) => key, $datetime: (v: string) => v } },
        });
        expect(empty.find("[data-attribution-block]").exists()).toBe(false);

        const draft = mount(AttributionBlock, {
            props: {
                entries: [
                    {
                        key: "posted_by",
                        column: "posted_by",
                        user: null,
                        at: null,
                        backfilled: false,
                        document_number: null,
                    },
                ],
            },
            global: { mocks: { $t: (key: string) => key, $datetime: (v: string) => v } },
        });
        expect(draft.text()).toContain("attribution.not_posted_yet");
    });
});
