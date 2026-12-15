import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import Index from "../Pages/Catalog/Import/Index.vue";
import Show from "../Pages/Catalog/Import/Show.vue";

// Catalog import UI (F3.7): upload form + import list with
// progress, and the preview page with the duplicate decision.
describe("Catalog/Import", () => {
    it("lists imports with their progress and counts", () => {
        const wrapper = mount(Index, {
            props: {
                business: { id: 1, name: "Shop" },
                imports: [
                    {
                        id: 1,
                        original_filename: "products.xlsx",
                        status: "completed",
                        duplicate_mode: "skip",
                        total_rows: 10,
                        valid_rows: 9,
                        invalid_rows: 1,
                        processed_rows: 10,
                        created_count: 8,
                        updated_count: 1,
                        skipped_count: 0,
                        failed_count: 1,
                        error: null,
                        has_error_file: true,
                        created_at: "2026-12-01 20:00:00",
                    },
                ],
            },
            global: {
                mocks: { $t: (key: string) => key },
                stubs: {
                    AppLayout: { template: "<div><slot /></div>" },
                    EmptyState: { template: "<div />" },
                },
            },
        });

        expect(wrapper.text()).toContain("products.xlsx");
        expect(wrapper.text()).toContain("completed");
        expect(wrapper.text()).toContain("catalog.import_error_file");
    });

    it("shows the preview rows and the duplicate decision on the import page", () => {
        const wrapper = mount(Show, {
            props: {
                business: { id: 1, name: "Shop" },
                import: {
                    id: 1,
                    original_filename: "products.xlsx",
                    status: "pending",
                    duplicate_mode: null,
                    total_rows: 2,
                    valid_rows: 1,
                    invalid_rows: 1,
                    processed_rows: 0,
                    created_count: 0,
                    updated_count: 0,
                    skipped_count: 0,
                    failed_count: 0,
                    preview: [
                        {
                            row: 2,
                            name_ar: "لمبة LED",
                            sku: "LED-9W",
                            errors: [],
                        },
                        {
                            row: 3,
                            name_ar: "كابل",
                            sku: "CAB-1",
                            errors: ["الفئة غير موجودة في النظام."],
                        },
                    ],
                    new_brands: ["ABB"],
                    created_brands: [],
                    new_categories: ["لمبات ليد"],
                    created_categories: [],
                    error: null,
                    has_error_file: false,
                },
            },
            global: {
                mocks: { $t: (key: string) => key },
                stubs: {
                    AppLayout: { template: "<div><slot /></div>" },
                    EmptyState: { template: "<div />" },
                },
            },
        });

        expect(wrapper.text()).toContain("لمبة LED");
        expect(wrapper.text()).toContain("الفئة غير موجودة في النظام.");
        expect(wrapper.text()).toContain("catalog.duplicate_mode");
        expect(wrapper.text()).toContain("catalog.import_apply");
        // A pending import lists the brands it will
        // auto-create, so the owner can review the names.
        expect(wrapper.text()).toContain("catalog.import_new_brands");
        expect(wrapper.text()).toContain("ABB");
        // Same for the categories it will auto-create.
        expect(wrapper.text()).toContain("catalog.import_new_categories");
        expect(wrapper.text()).toContain("لمبات ليد");
    });
});
