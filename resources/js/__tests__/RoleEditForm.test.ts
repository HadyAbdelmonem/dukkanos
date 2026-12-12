import { mount } from "@vue/test-utils";
import { expect, it, vi } from "vitest";
import Edit from "../Pages/Business/Roles/Edit.vue";

const sent = vi.hoisted(() => vi.fn());
vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));
vi.mock("@inertiajs/vue3", () => ({
    useForm: (data: { name: string; permissions: string[] }) => {
        let transform = (value: typeof data): unknown => value;
        const form = {
            ...data,
            errors: {},
            transform: (fn: typeof transform) => {
                transform = fn;
                return form;
            },
            patch: (url: string) =>
                sent(url, transform({ name: form.name, permissions: form.permissions })),
        };
        return form;
    },
}));
it.each([true, false])(
    "saves permissions with a role name only for custom roles (template=%s)",
    async (isTemplate) => {
        for (let i = 0; i < 5; i++) {
            sent.mockClear();
            const page = mount(Edit, {
                global: {
                    stubs: {
                        AppLayout: { template: "<div><slot /></div>" },
                        PermissionGroups: true,
                    },
                    mocks: { $t: (key: string) => key },
                },
                props: {
                    business: { id: 99, name: "Isolated QA" },
                    catalog: {},
                    role: {
                        id: 3,
                        name: "Cashier",
                        template: isTemplate ? "cashier" : "custom",
                        is_template: isTemplate,
                        permissions: ["business.view"],
                    },
                },
            });
            if (!isTemplate) await page.get("#name").setValue("Renamed custom role");
            await page.get("form").trigger("submit");
            expect(sent).toHaveBeenCalledWith("/businesses/99/roles/3", {
                permissions: ["business.view"],
                ...(!isTemplate ? { name: "Renamed custom role" } : {}),
            });
            page.unmount();
        }
    },
);
