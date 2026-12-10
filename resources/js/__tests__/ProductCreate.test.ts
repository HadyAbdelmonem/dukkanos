import { mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import { defineComponent, reactive } from "vue";
import ProductCreate from "../Pages/Catalog/Products/Create.vue";

const posted: { url: string; data: Record<string, unknown> }[] = [];

vi.mock("@inertiajs/vue3", () => ({
    useForm: (initial: Record<string, unknown>) => {
        const form = reactive({
            ...initial,
            errors: {},
            processing: false,
            transform(callback: (data: Record<string, unknown>) => Record<string, unknown>) {
                form._transform = callback;
                return form;
            },
            post(url: string) {
                const data: Record<string, unknown> = {};
                for (const key of Object.keys(initial)) {
                    data[key] = (form as Record<string, unknown>)[key];
                }
                posted.push({ url, data: form._transform ? form._transform(data) : data });
            },
            _transform: null as ((data: Record<string, unknown>) => Record<string, unknown>) | null,
        });
        return form;
    },
}));

const AppLayoutStub = defineComponent({
    template: "<div><slot /></div>",
});

describe("Product create form", () => {
    it("submits with a sale price typed into the number input", async () => {
        posted.length = 0;
        const wrapper = mount(ProductCreate, {
            global: {
                stubs: { AppLayout: AppLayoutStub },
                mocks: { $t: (key: string) => key },
            },
            props: {
                business: { id: 1, name: "Shop" },
                categories: [{ id: 1, name_ar: "تأسيس" }],
                brands: [],
                units: [{ id: 1, name_ar: "قطعة", symbol: "pc" }],
                suppliers: [],
                canManagePrices: true,
            },
        });

        await wrapper.get("#name_ar").setValue("مفتاح كهرباء");
        await wrapper.get("#category_id").setValue(1);
        await wrapper.get("#sku").setValue("SW-1");
        await wrapper.get("#base_unit_id").setValue(1);
        // type=number: Vue casts the v-model value to a number.
        await wrapper.get("#sale_price").setValue("45.5");

        await wrapper.get("form").trigger("submit");

        expect(posted).toHaveLength(1);
        expect(posted[0].url).toBe("/businesses/1/products");
        expect(posted[0].data.sale_price).toBe("45.5");
    });
});
