import { mount } from "@vue/test-utils";
import { expect, it } from "vitest";
import SalesReturnForm from "../Pages/Business/Sales/SalesReturnForm.vue";

// The "عمل مرتجع" button on a posted invoice opens
// /sales/returns/create?sales_invoice_id=…: the server resolves
// that invoice and ships it as `prefillInvoice` with every line's
// returnable quantity, and the form must open filled — invoice,
// customer, warehouse and the line rows. An unread prop left the
// form blank (the platform review's "empty return form").
const global = {
    stubs: { AppLayout: { template: "<div><slot /></div>" } },
    mocks: { $t: (key: string) => key },
};

const business = { id: 99, name: "Isolated QA" };

const line = {
    id: 501,
    product_id: 7,
    variant_id: null,
    unit_id: 3,
    unit_quantity: "2.000",
    base_quantity: "2.000",
    line_total: "20.0000",
    tax_amount: "0.0000",
    cable_roll_id: null,
    returnable_base_quantity: "1.000",
    product: { id: 7, name_ar: "لمبة ليد", sku: "L-1" },
    variant: null,
    unit: { id: 3, name_ar: "قطعة" },
};

const props = {
    business,
    salesReturn: null,
    prefillInvoice: {
        id: 12,
        document_number: "INV-0012",
        customer_id: 5,
        warehouse_id: 2,
        total_amount: "20.0000",
        lines: [line],
    },
    customers: [{ id: 5, name: "عميل تجريبي", code: "C-1", is_walk_in: false }],
    warehouses: [
        { id: 2, name: "المخزن الرئيسي", warehouse_type: "normal" },
        { id: 9, name: "مخزن تانٍ", warehouse_type: "normal" },
    ],
    quarantineWarehouses: [],
    postedInvoices: [
        {
            id: 12,
            document_number: "INV-0012",
            customer_id: 5,
            customer_name: "عميل تجريبي",
            warehouse_id: 2,
            total_amount: "20.0000",
            posted_at: "2026-12-01",
        },
    ],
    products: [{ id: 7, name_ar: "لمبة ليد", sku: "L-1" }],
    productUnits: [
        {
            product_id: 7,
            unit_id: 3,
            unit_name: "قطعة",
            unit_role: "base",
            conversion_factor: "1.000",
        },
    ],
    productVariants: [],
    salesReturnPolicy: null,
};

it.each([1, 2, 3, 4, 5])("opens filled from the invoice it was linked to (%i)", () => {
    const page = mount(SalesReturnForm, { global, props });

    // The invoice's lines are on screen, with their returnable
    // quantity — not an empty form.
    expect(page.text()).toContain("لمبة ليد");
    expect(page.text()).toContain("sales.returnable_quantity");
    // 1 base unit returnable on a 2-base line = 1 unit.
    expect(page.text()).toContain("1");

    // The invoice's warehouse is preselected (not the empty
    // "choose a warehouse" placeholder).
    const warehouse = page.get("label:has(option[value='2']) select");
    expect((warehouse.element as HTMLSelectElement).value).toBe("2");

    // Every prefilled line is returnable: the quantity box the
    // user types the returned amount into is there for it.
    expect(page.find("input[inputmode='decimal']").exists()).toBe(true);
    expect(page.text()).toContain("sales_pages.quantity_returned");

    page.unmount();
});

it.each([1, 2, 3])("stays empty when the form was opened without an invoice (%i)", () => {
    const page = mount(SalesReturnForm, { global, props: { ...props, prefillInvoice: null } });

    expect(page.text()).not.toContain("لمبة ليد");
    expect(
        (page.get("label:has(option[value='2']) select").element as HTMLSelectElement).value,
    ).toBe("");

    page.unmount();
});
