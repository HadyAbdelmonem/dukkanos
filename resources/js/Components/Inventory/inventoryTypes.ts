/** One row from GET catalog/product-lookup (Batch C extension). */
export interface InventoryLookupVariant {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
}

export interface InventoryStockBalance {
    warehouse_id: number;
    variant_id: number | null;
    on_hand: string;
    reserved: string;
    available: string;
    average_cost: string;
}

export interface InventoryLookupProduct {
    id: number;
    name_ar: string;
    sku: string;
    barcode: string | null;
    unit: string | null;
    unit_symbol: string | null;
    variants: InventoryLookupVariant[];
    stock_by_warehouse: InventoryStockBalance[];
}

/** Balance for one warehouse + variant, or null when no row exists yet. */
export function balanceFor(
    product: InventoryLookupProduct | null,
    warehouseId: number | null | undefined,
    variantId: number | null,
): InventoryStockBalance | null {
    if (product === null || !warehouseId) {
        return null;
    }
    return (
        product.stock_by_warehouse.find(
            (row) => row.warehouse_id === warehouseId && row.variant_id === variantId,
        ) ?? null
    );
}
