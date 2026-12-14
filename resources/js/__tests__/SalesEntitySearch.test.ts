import { mount } from "@vue/test-utils";
import { afterEach, describe, expect, it, vi } from "vitest";
import SalesEntitySearch from "../Components/Sales/SalesEntitySearch.vue";

// The invoice list's customer filter searches the server (searchUrl)
// instead of receiving the shop's whole customer book: 30,000 rows
// were 2.7 MB of a 3.8 MB page. Everything else keeps the local list.

function options() {
    return [
        { id: 1, label: "مؤسسة النور", sublabel: "CUS-1" },
        { id: 2, label: "عميل تاني", sublabel: "CUS-2" },
    ];
}

afterEach(() => {
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

describe("SalesEntitySearch", () => {
    it("filters the loaded options when no searchUrl is given", async () => {
        const wrapper = mount(SalesEntitySearch, {
            props: { modelValue: null, options: options() },
        });

        await wrapper.find("input[role=combobox]").setValue("النور");
        await wrapper.find("input[role=combobox]").trigger("input");

        const rows = wrapper.findAll("li[role=option]");
        expect(rows).toHaveLength(1);
        expect(rows[0]?.text()).toContain("مؤسسة النور");
    });

    it("asks the server when searchUrl is set", async () => {
        vi.useFakeTimers();
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                customers: [{ id: 42, name: "عميل بعيد", code: "CUS-42", phone: "+201000000042" }],
            }),
        });
        vi.stubGlobal("fetch", fetchMock);

        const wrapper = mount(SalesEntitySearch, {
            props: {
                modelValue: null,
                options: [],
                searchUrl: "/businesses/1/sales/invoices/customer-lookup",
            },
        });

        const input = wrapper.find("input[role=combobox]");
        await input.setValue("بعيد");
        await input.trigger("input");

        // Debounced: nothing goes out before the pause.
        expect(fetchMock).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(250);

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(String(fetchMock.mock.calls[0]?.[0])).toBe(
            "/businesses/1/sales/invoices/customer-lookup?q=%D8%A8%D8%B9%D9%8A%D8%AF",
        );

        await wrapper.vm.$nextTick();
        const rows = wrapper.findAll("li[role=option]");
        expect(rows).toHaveLength(1);
        expect(rows[0]?.text()).toContain("عميل بعيد");
    });

    it("keeps the label of the customer the filter is already on", () => {
        const wrapper = mount(SalesEntitySearch, {
            props: {
                modelValue: 7,
                options: [{ id: 7, label: "عميل مختار", sublabel: "CUS-7" }],
                searchUrl: "/businesses/1/sales/invoices/customer-lookup",
            },
        });

        const input = wrapper.find("input[role=combobox]").element as HTMLInputElement;
        expect(input.value).toBe("عميل مختار");
    });
});
