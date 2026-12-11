import { mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import { defineComponent, reactive } from "vue";
import ProductCreate from "../Pages/Catalog/Products/Create.vue";

// Fix prompt v3, item 1: the create form carries `novalidate` and no
// `required` attributes, so the browser cannot block the submit with its
// own English tooltip — the server FormRequest errors render in Arabic,
// and the first invalid field gets focus.
const posted: {
    url: string;
    options: Record<string, unknown>;
}[] = [];

vi.mock("@inertiajs/vue3", () => ({
    useForm: (initial: Record<string, unknown>) => {
        const form = reactive({
            ...initial,
            errors: {} as Record<string, string>,
            processing: false,
            transform(callback: (data: Record<string, unknown>) => Record<string, unknown>) {
                form._transform = callback;
                return form;
            },
            post(url: string, options: Record<string, unknown> = {}) {
                posted.push({ url, options });
            },
            _transform: null as ((data: Record<string, unknown>) => Record<string, unknown>) | null,
        });
        return form;
    },
}));

const AppLayoutStub = defineComponent({
    template: "<div><slot /></div>",
});

describe("Product create form validation", () => {
    it("carries novalidate, has no required attributes, and focuses the first invalid field", async () => {
        posted.length = 0;
        const wrapper = mount(ProductCreate, {
            // Attach to the document so focusFirstError's
            // document.getElementById lookup finds the fields.
            attachTo: document.body,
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

        expect(wrapper.find("form").attributes("novalidate")).toBeDefined();
        expect(wrapper.findAll("[required]")).toHaveLength(0);

        // An empty submit still reaches the server (no browser tooltip).
        await wrapper.get("form").trigger("submit");
        expect(posted).toHaveLength(1);
        expect(posted[0].url).toBe("/businesses/1/products");

        const onError = posted[0].options.onError as (errors: Record<string, string>) => void;
        expect(typeof onError).toBe("function");

        onError({ name_ar: "مطلوب", sku: "مطلوب" });
        expect(document.activeElement?.id).toBe("name_ar");

        wrapper.unmount();
    });
});
