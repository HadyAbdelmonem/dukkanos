import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import SearchIndex from "../Pages/Catalog/Search/Index.vue";

const AppLayoutStub = { template: "<div><slot /></div>" };
const EmptyStateStub = { props: ["title"], template: "<div>{{ title }}</div>" };

interface ResultRow {
    id: number;
    name_ar: string;
    name_en: string | null;
    sku: string;
    barcode: string | null;
    status: string;
    category_name: string | null;
    stock_available: string | null;
    price: string | null;
}

interface Paginator {
    data: ResultRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

function mountSearch(results: Paginator | null) {
    return mount(SearchIndex, {
        global: {
            stubs: { AppLayout: AppLayoutStub, EmptyState: EmptyStateStub },
            mocks: { $t: (key: string) => key },
        },
        props: {
            business: { id: 1, name: "Shop" },
            query: "لمبه",
            results,
        },
    });
}

describe("Catalog Search page (F3.4)", () => {
    it("renders ranked results with name, SKU and barcode", () => {
        const wrapper = mountSearch({
            data: [
                {
                    id: 1,
                    name_ar: "لمبة LED موفرة",
                    name_en: null,
                    sku: "LED-9W",
                    barcode: "6221001111111",
                    status: "active",
                    category_name: "إنارة",
                    stock_available: "9.000",
                    price: "42.5000",
                },
            ],
            current_page: 1,
            last_page: 1,
            prev_page_url: null,
            next_page_url: null,
            total: 1,
        });

        expect(wrapper.text()).toContain("لمبة LED موفرة");
        expect(wrapper.text()).toContain("LED-9W");
        expect(wrapper.text()).toContain("6221001111111");
    });

    it("shows the empty state when there is no query", () => {
        const wrapper = mount(SearchIndex, {
            global: {
                stubs: { AppLayout: AppLayoutStub, EmptyState: EmptyStateStub },
                mocks: { $t: (key: string) => key },
            },
            props: {
                business: { id: 1, name: "Shop" },
                query: "",
                results: null,
            },
        });

        expect(wrapper.text()).toContain("search.empty_query");
    });
});
