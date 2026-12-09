// Shared sales-page types (Phase B2).

/** One row from GET sales/invoices/product-lookup. */
export type LookupProduct = {
    id: number;
    sku: string;
    name_ar: string;
    name_en: string | null;
    barcode: string | null;
    unit_price: string | null;
    available_qty: string | null;
    unit_id: number | null;
    unit_name: string | null;
};
