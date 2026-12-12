import { mount } from "@vue/test-utils";
import { expect, it } from "vitest";
import WarehouseCreate from "../Pages/Business/Warehouses/Create.vue";
import Pagination from "../Components/Pagination.vue";

const global = {
    stubs: { AppLayout: { template: "<div><slot /></div>" } },
    mocks: { $t: (key: string) => key },
};
it.each([1, 2, 3, 4, 5])(
    "links to first branch only when permitted, and shows the form after one exists (%i)",
    () => {
        for (const canCreateBranch of [true, false]) {
            const page = mount(WarehouseCreate, {
                global,
                props: {
                    business: { id: 99, name: "QA" },
                    canCreateBranch,
                    suppliers: [],
                    branches: [],
                },
            });
            expect(page.find("form").exists()).toBe(false);
            expect(page.find("[role=status]").text()).toContain(
                "warehouses.no_branch_for_warehouse",
            );
            expect(page.find("a[href='/businesses/99/branches/create']").exists()).toBe(
                canCreateBranch,
            );
            page.unmount();
        }
        const page = mount(WarehouseCreate, {
            global,
            props: {
                business: { id: 99, name: "QA" },
                canCreateBranch: true,
                suppliers: [],
                branches: [{ id: 5, name_ar: "First" }],
            },
        });
        expect((page.get("select").element as HTMLSelectElement).value).toBe("5");
        expect(page.find("form").exists()).toBe(true);
        page.unmount();
    },
);
it.each([1, 2, 3, 4, 5])(
    "hides redundant page controls while preserving real pages (%i)",
    async () => {
        const links = [
            { url: null, label: "Previous", active: false },
            { url: "/?page=1", label: "1", active: true },
            { url: null, label: "Next", active: false },
        ];
        const page = mount(Pagination, {
            props: { links },
            global: {
                stubs: { Link: { props: ["href"], template: '<a :href="href"><slot /></a>' } },
            },
        });
        expect(page.find("nav").exists()).toBe(false);
        await page.setProps({
            links: [
                ...links.slice(0, 2),
                { url: "/?page=2", label: "2", active: false },
                { url: "/?page=2", label: "Next", active: false },
            ],
        });
        expect(page.find("nav").exists()).toBe(true);
        expect(page.find("a[href='/?page=2']").exists()).toBe(true);
        page.unmount();
    },
);
