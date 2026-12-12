import { mount } from "@vue/test-utils";
import { expect, it, vi } from "vitest";
import Cheque from "../Pages/Business/Cheques/Create.vue";
import Rates from "../Pages/Business/Fx/ExchangeRates/Index.vue";

const { post, transform } = vi.hoisted(() => ({ post: vi.fn(), transform: vi.fn() }));
vi.mock("@inertiajs/vue3", () => ({
    useForm: (data: object) => ({ ...data, errors: {}, post, transform }),
    Link: { template: "<a><slot /></a>" },
}));
const global = {
    stubs: { AppLayout: { template: "<div><slot /></div>" } },
    mocks: { $t: (key: string) => key },
};

it.each([1, 2, 3, 4, 5])(
    "keeps cheque dates as ISO values and disambiguates duplicate accounts (%i)",
    async () => {
        transform.mockImplementation(() => ({ post }));
        const page = mount(Cheque, {
            global,
            props: {
                business: { id: 99, name: "QA", currency: "EGP" },
                direction: "issued",
                customers: [],
                suppliers: [],
                branches: [],
                bankAccounts: [
                    {
                        id: 12,
                        name_ar: "QA account",
                        name_en: "QA account",
                        currency: "EGP",
                        type: "bank",
                    },
                    {
                        id: 34,
                        name_ar: "QA account",
                        name_en: "QA account",
                        currency: "EGP",
                        type: "bank",
                    },
                ],
                salesInvoices: [],
                purchaseInvoices: [],
            },
        });
        await page.get("#issued_at").setValue("20/12/2026");
        await page.get("#due_date").setValue("25/12/2026");
        expect(page.get<HTMLInputElement>("#issued_at").element.value).toBe("20/12/2026");
        const options = page
            .get("#issued_from_account_id")
            .findAll("option")
            .map((option) => option.text());
        expect(options).toContain("QA account (#12) · EGP");
        expect(options).toContain("QA account (#34) · EGP");
        expect(
            page
                .findAll<HTMLInputElement>('input[type="date"]')
                .map((input) => input.element.value),
        ).toEqual(["2026-12-20", "2026-12-25"]);
        page.unmount();
    },
);

it.each([1, 2, 3, 4, 5])("trims rate padding but preserves its precision (%i)", () => {
    const page = mount(Rates, {
        global,
        props: {
            business: { id: 99, name: "QA" },
            baseCurrency: "EGP",
            currencies: {},
            canManage: false,
            rates: {
                links: [],
                data: [
                    {
                        id: 1,
                        currency: "USD",
                        rate: "48.50000000",
                        effective_from: "2026-12-20",
                        effective_to: null,
                        is_active: true,
                    },
                    {
                        id: 2,
                        currency: "EUR",
                        rate: "1.12345670",
                        effective_from: "2026-12-20",
                        effective_to: null,
                        is_active: true,
                    },
                ],
            },
        },
    });
    expect(page.text()).toContain("48.5");
    expect(page.text()).not.toContain("48.50000000");
    expect(page.text()).toContain("1.1234567");
    page.unmount();
});
