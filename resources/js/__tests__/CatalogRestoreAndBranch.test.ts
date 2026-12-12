import { mount } from "@vue/test-utils";
import { expect, it, vi } from "vitest";
import Products from "../Pages/Catalog/Products/Index.vue";
import Categories from "../Pages/Catalog/Categories/Index.vue";
import Brands from "../Pages/Catalog/Brands/Index.vue";
import Prices from "../Pages/Catalog/PriceLists/Index.vue";
import Branch from "../Pages/Branch/Show.vue";

const { post, patch, put, forms } = vi.hoisted(() => ({
    post: vi.fn(),
    patch: vi.fn(),
    put: vi.fn(),
    forms: [] as { errors: Record<string, string> }[],
}));
vi.mock("@inertiajs/vue3", async () => {
    const { reactive } = await import("vue");
    return {
        router: { post },
        useForm: (data: object) => {
            const f = reactive({ ...data, errors: {}, post, patch, put, processing: false });
            forms.push(f);
            return f;
        },
    };
});
const global = {
    stubs: {
        AppLayout: { template: "<div><slot /></div>" },
        ConfirmDialog: {
            props: ["open"],
            emits: ["confirm"],
            template: "<button v-if='open' @click='$emit(\"confirm\")'>QA confirm</button>",
        },
    },
    mocks: { $t: (key: string) => key },
};
const business = { id: 99, name: "QA" };
const pageOf = <T extends object>(entry: T) => ({
    data: [entry],
    current_page: 1,
    last_page: 1,
    prev_page_url: null,
    next_page_url: null,
    total: 1,
});

it.each([1, 2, 3, 4, 5])(
    "routes a respective restore button to the correct record (%i)",
    async (id) => {
        const product = mount(Products, {
            global,
            props: {
                business,
                products: pageOf({
                    id,
                    name_ar: "QA",
                    sku: "SKU",
                    product_type: "stock",
                    status: "archived",
                    category: null,
                    brand: null,
                    stock_on_hand: "1",
                    sale_price: "1",
                }),
                categories: [],
                filters: {},
                canCreate: false,
                canUpdate: true,
                canArchive: true,
                canImport: false,
                canExport: false,
                canPrintLabels: false,
            },
        });
        const category = mount(Categories, {
            global,
            props: {
                business,
                categories: pageOf({
                    id,
                    depth: 0,
                    parent_id: null,
                    parent_name: null,
                    name_ar: "QA",
                    name_en: null,
                    status: "archived",
                    children_count: 0,
                    products_count: 0,
                }),
                parents: [],
                filters: { q: null },
            },
        });
        const brand = mount(Brands, {
            global,
            props: {
                business,
                brands: pageOf({ id, name: "QA", is_active: false, products_count: 0 }),
                filters: { q: null, status: "archived" },
            },
        });
        const prices = mount(Prices, {
            global,
            props: {
                business,
                priceLists: pageOf({ id, name: "QA", status: "archived", prices_count: 0 }),
            },
        });
        for (const page of [product, category, brand, prices]) {
            await page
                .findAll("button")
                .find((b) => b.text() === "catalog.reactivate")!
                .trigger("click");
            page.unmount();
        }
        expect(post).toHaveBeenLastCalledWith(
            `/businesses/99/products/${id}/restore`,
            expect.anything(),
        );
        expect(patch).toHaveBeenCalledWith(`/businesses/99/categories/${id}`, expect.anything());
        expect(patch).toHaveBeenCalledWith(`/businesses/99/brands/${id}`, expect.anything());
        expect(put).toHaveBeenLastCalledWith(`/businesses/99/price-lists/${id}`, expect.anything());
    },
);

it.each([1, 2, 3, 4, 5])("confirms archive and shows a branch refusal (%i)", async (id) => {
    const page = mount(Branch, {
        global,
        props: {
            business,
            branch: {
                id,
                name_ar: "QA",
                name_en: "QA",
                status: "active",
                effective_timezone: "Africa/Cairo",
            },
            settings: [],
            allowedKeys: [],
            settingDefinitions: [],
            canEditBranch: true,
            canArchiveBranch: true,
            canUnarchiveBranch: false,
        },
    });
    await page
        .findAll("button")
        .find((b) => b.text() === "business.archive")!
        .trigger("click");
    await page
        .findAll("button")
        .find((b) => b.text() === "QA confirm")!
        .trigger("click");
    expect(post).toHaveBeenLastCalledWith(
        `/businesses/99/branches/${id}/archive`,
        expect.anything(),
    );
    Object.assign(forms.at(-1)!.errors, { branch: "QA final active branch refusal" });
    await page.vm.$nextTick();
    expect(page.get('[role="alert"]').text()).toContain("QA final active branch refusal");
    page.unmount();
});
