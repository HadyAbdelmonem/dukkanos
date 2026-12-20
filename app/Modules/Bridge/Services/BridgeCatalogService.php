<?php

declare(strict_types=1);

namespace App\Modules\Bridge\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Read-only product snapshot for the shop website.
 *
 * Nothing here writes: it only reads the catalog tables the shop already
 * owns (products, brands, categories, units, product_prices, stock_balances)
 * and returns them as plain arrays. The website pulls this, so a product
 * created in DukkanOS shows up on the site without DukkanOS ever pushing.
 */
final class BridgeCatalogService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function snapshot(?int $businessId = null): array
    {
        // Scoped to the business the caller's key belongs to; the config value
        // is only the fallback for internal use.
        $businessId = $businessId ?? (int) config('bridge.business_id', 1);
        $priceListId = (int) config('bridge.price_list_id', 1);
        $warehouseId = (int) config('bridge.warehouse_id', 1);

        $products = DB::table('products as p')
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('categories as pc', 'pc.id', '=', 'c.parent_id')
            ->where('p.business_id', $businessId)
            // Only live products reach the shop. An archived product is one
            // the shop owner retired: publishing it would put a product back
            // on the website that was taken off sale in the books (QA-AUDIT-TEMP,
            // archived 12 Dec 2026, kept reappearing on the site on every pull).
            ->where('p.status', 'active')
            ->orderBy('p.id')
            ->get([
                'p.id', 'p.sku', 'p.name_ar', 'p.name_en', 'p.barcode', 'p.status',
                'p.updated_at', 'p.created_at',
                'b.name as brand_name',
                'c.name_ar as category_name',
                'pc.name_ar as category_parent_name',
            ]);

        $ids = $products->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $units = DB::table('product_units as pu')
            ->join('units as u', 'u.id', '=', 'pu.unit_id')
            ->whereIn('pu.product_id', $ids)
            ->where('pu.unit_role', 'base')
            ->get(['pu.product_id', 'pu.unit_id', 'u.name_ar as unit_name'])
            ->keyBy('product_id');

        $prices = [];
        foreach (DB::table('product_prices')
            ->whereIn('product_id', $ids)
            ->where('price_list_id', $priceListId)
            ->whereNull('variant_id')
            ->orderBy('id')
            ->get(['product_id', 'unit_id', 'price']) as $row) {
            $baseUnitId = isset($units[$row->product_id]) ? (int) $units[$row->product_id]->unit_id : null;
            if (! isset($prices[$row->product_id]) || (int) $row->unit_id === $baseUnitId) {
                $prices[$row->product_id] = (string) $row->price;
            }
        }

        $stock = [];
        foreach (DB::table('stock_balances')
            ->whereIn('product_id', $ids)
            ->where('warehouse_id', $warehouseId)
            ->get(['product_id', 'on_hand', 'reserved']) as $row) {
            $stock[$row->product_id] = (float) $row->on_hand - (float) ($row->reserved ?? 0);
        }

        $items = [];
        foreach ($products as $p) {
            $items[] = [
                'sku' => (string) $p->sku,
                'name' => (string) ($p->name_ar !== '' ? $p->name_ar : $p->name_en),
                'name_en' => (string) ($p->name_en ?? ''),
                'barcode' => (string) ($p->barcode ?? ''),
                'brand' => (string) ($p->brand_name ?? ''),
                'category' => (string) ($p->category_name ?? ''),
                'category_parent' => (string) ($p->category_parent_name ?? ''),
                'unit' => isset($units[$p->id]) ? (string) $units[$p->id]->unit_name : '',
                'price' => $prices[$p->id] ?? null,
                'stock' => number_format(max(0.0, $stock[$p->id] ?? 0.0), 3, '.', ''),
                'status' => (string) $p->status,
                'updated_at' => Carbon::parse($p->updated_at)->toIso8601String(),
                'created_at' => Carbon::parse($p->created_at)->toIso8601String(),
            ];
        }

        return $items;
    }
}
