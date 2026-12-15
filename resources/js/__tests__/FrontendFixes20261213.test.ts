import { describe, expect, it, vi } from "vitest";
import { mount } from "@vue/test-utils";
import PaymentSplitEntry from "../Components/PaymentSplitEntry.vue";
import { isValidSplitAmount, matchingCashAccount } from "../utils/paymentAccounts";
import { nextActiveIndex } from "../utils/combobox";
import { localizedName } from "../utils/localizedName";
import { isHiddenOnPhone, readLabels, stampTable } from "../utils/mobileTables";

vi.mock("laravel-vue-i18n", () => ({ trans: (key: string) => key }));

describe("payment account matching", () => {
    const accounts = [
        { id: 1, type: "instapay" },
        { id: 2, type: "cashbox" },
        { id: 3, type: "bank" },
    ];

    it("picks the account matching the method type, not the first", () => {
        expect(matchingCashAccount(accounts, "cash")?.id).toBe(2);
        expect(matchingCashAccount(accounts, "bank_transfer")?.id).toBe(3);
        expect(matchingCashAccount(accounts, "vodafone_cash")).toBeNull();
        expect(matchingCashAccount(accounts, "custom")).toBeNull();
    });

    it("rejects NaN, zero, negative and over-remaining split amounts", () => {
        expect(isValidSplitAmount(Number("abc"), 100)).toBe(false);
        expect(isValidSplitAmount(0, 100)).toBe(false);
        expect(isValidSplitAmount(-5, 100)).toBe(false);
        expect(isValidSplitAmount(100.01, 100)).toBe(false);
        expect(isValidSplitAmount(100, 100)).toBe(true);
        expect(isValidSplitAmount(40, 100)).toBe(true);
    });
});

describe("PaymentSplitEntry guards", () => {
    const methods = [
        { id: 1, name: "Cash", code: "cash" },
        { id: 2, name: "InstaPay", code: "instapay", requires_reference: true },
    ];
    const accounts = [
        { id: 10, name_ar: "InstaPay account", type: "instapay" },
        { id: 11, name_ar: "Drawer", type: "cashbox" },
    ];

    function mountEntry(remaining = 100) {
        return mount(PaymentSplitEntry, {
            props: { splits: [], remaining, paymentMethods: methods, cashAccounts: accounts },
            global: { mocks: { $t: (key: string) => key } },
        });
    }

    it("defaults to the cashbox account for the cash method", () => {
        const wrapper = mountEntry();
        expect((wrapper.find("select").element as HTMLSelectElement).value).toBe("11");
    });

    it("never emits a NaN or over-remaining split", async () => {
        const wrapper = mountEntry();
        const amount = wrapper.findAll("input")[0];
        await amount.setValue("abc");
        const add = wrapper.findAll("button").find((b) => b.text().includes("add_payment_split"));
        expect(add?.attributes("disabled")).toBeDefined();
        await amount.setValue("150");
        expect(add?.attributes("disabled")).toBeDefined();
        await amount.setValue("40");
        expect(add?.attributes("disabled")).toBeUndefined();
        await add?.trigger("click");
        expect(wrapper.emitted("update:splits")?.[0]?.[0]).toEqual([
            {
                payment_method_id: 1,
                cash_account_id: 11,
                amount: "40",
                external_reference: "",
            },
        ]);
    });

    it("warns instead of silently keeping the account when no type matches", async () => {
        const wrapper = mount(PaymentSplitEntry, {
            props: {
                splits: [],
                remaining: 100,
                paymentMethods: methods,
                cashAccounts: [{ id: 11, name_ar: "Drawer", type: "cashbox" }],
            },
            global: { mocks: { $t: (key: string) => key } },
        });
        const instapay = wrapper.findAll("button").find((b) => b.text() === "InstaPay");
        await instapay?.trigger("click");
        expect(wrapper.text()).toContain("sales.split_account_mismatch");
        const add = wrapper.findAll("button").find((b) => b.text().includes("add_payment_split"));
        expect(add?.attributes("disabled")).toBeDefined();
    });
});

describe("combobox keyboard", () => {
    it("arrows wrap and Home/End jump", () => {
        expect(nextActiveIndex(-1, 3, "ArrowDown")).toBe(0);
        expect(nextActiveIndex(2, 3, "ArrowDown")).toBe(0);
        expect(nextActiveIndex(0, 3, "ArrowUp")).toBe(2);
        expect(nextActiveIndex(-1, 3, "ArrowUp")).toBe(2);
        expect(nextActiveIndex(1, 3, "Home")).toBe(0);
        expect(nextActiveIndex(1, 3, "End")).toBe(2);
        expect(nextActiveIndex(1, 0, "ArrowDown")).toBe(-1);
    });
});

describe("localizedName", () => {
    it("prefers English in English UI and falls back to Arabic", () => {
        expect(localizedName({ name_ar: "خزنة", name_en: "Drawer" }, "en")).toBe("Drawer");
        expect(localizedName({ name_ar: "خزنة", name_en: null }, "en")).toBe("خزنة");
        expect(localizedName({ name_ar: "خزنة", name_en: "Drawer" }, "ar")).toBe("خزنة");
        expect(localizedName(null, "en")).toBe("");
    });
});

describe("mobile table labels", () => {
    it("expands header colspans and does not shift labels after wide cells", () => {
        document.body.innerHTML = `
            <table>
                <thead><tr><th colspan="2">Name</th><th>Amount</th></tr></thead>
                <tbody>
                    <tr><th scope="row">Row</th><td>a</td><td>10</td></tr>
                    <tr><td colspan="3">wide</td></tr>
                    <tr><td>x</td><td>y</td><td>20</td></tr>
                </tbody>
                <tfoot><tr><td colspan="2">Total</td><td>30</td></tr></tfoot>
            </table>`;
        const table = document.querySelector("table") as HTMLTableElement;
        expect(readLabels(table)).toEqual(["Name", "Name", "Amount"]);
        stampTable(table);
        const cells = table.querySelectorAll("tbody td");
        expect(cells[0].getAttribute("data-label")).toBe("Name");
        expect(cells[1].getAttribute("data-label")).toBe("Amount");
        expect(cells[2].getAttribute("data-label")).toBe("");
        expect(cells[5].getAttribute("data-label")).toBe("Amount");
        expect(table.querySelector("tfoot td:last-child")?.getAttribute("data-label")).toBe(
            "Amount",
        );
        expect(table.getAttribute("data-mobile-cards")).toBe("");
    });

    it("honours the explicit opt-out and responsive hide classes", () => {
        document.body.innerHTML = `
            <div class="max-md:hidden"><table id="a"><thead><tr><th>x</th><th>y</th></tr></thead></table></div>
            <table id="b" data-mobile-cards="off"><thead><tr><th>x</th><th>y</th></tr></thead></table>
            <table id="c"><thead><tr><th>x</th><th>y</th></tr></thead></table>`;
        expect(isHiddenOnPhone(document.querySelector("#a") as HTMLTableElement)).toBe(true);
        expect(isHiddenOnPhone(document.querySelector("#b") as HTMLTableElement)).toBe(true);
        expect(isHiddenOnPhone(document.querySelector("#c") as HTMLTableElement)).toBe(false);
    });
});
