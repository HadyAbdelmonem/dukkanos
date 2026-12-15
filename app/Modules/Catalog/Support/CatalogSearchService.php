<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\SupplierProductCode;
use App\Shared\Arabic\ArabicNormalizer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Arabic smart search (F3.4, ADR-009). Hybrid plan:
 *
 * 1. Exact barcode / SKU / supplier-code lookup first
 *    (equality; the barcode branch uses the unique index).
 * 2. Token AND matching over the normalised `search_text`
 *    (every token by prefix or substring, order-independent).
 * 3. SQL ranking: exact barcode > exact SKU > exact alias >
 *    prefix > contains, stable tie-breaker `products.id`.
 *
 * Two query forms are used on purpose: the RAW trimmed query
 * (lowercased) for exact barcode/SKU/code equality — a SKU
 * such as `CAB-16` normalises to two tokens (`cab`, `16`)
 * and would never equal its own stored form — and the
 * NORMALISED token form for the search_text and alias
 * branches, which is the same single normaliser used at
 * index time (`ArabicNormalizer`).
 *
 * All values are bound parameters; the query is always scoped
 * to the business.
 */
final class CatalogSearchService
{
    /**
     * Search one business's catalogue. An empty (or
     * normalisation-empty) query returns an empty page.
     *
     * @return LengthAwarePaginator<int, Product>
     */
    public function search(Business $business, string $query, int $perPage = 15): LengthAwarePaginator
    {
        // Strip LIKE wildcards from query tokens: a user typing
        // `%` or `_` searches for the word, never widens the
        // match. (The normaliser keeps `%` in a token; the index
        // never contains a bare wildcard token.)
        $tokens = array_values(array_filter(
            array_map(
                fn (string $token): string => str_replace(['%', '_', '\\'], '', $token),
                ArabicNormalizer::tokens($query),
            ),
            fn (string $token): bool => $token !== '',
        ));
        $normalised = implode(' ', $tokens);

        if ($tokens === []) {
            return Product::query()->whereRaw('1 = 0')->paginate($perPage);
        }

        $raw = trim($query);
        $lower = mb_strtolower($raw);
        $businessId = $business->getKey();

        // Fast path (E3.8, barcode < 50 ms): an exact barcode /
        // SKU / supplier-code match is an indexed equality and
        // never runs the 50,000-row token scan. A barcode scan
        // wants the product, not a list — the exact matches are
        // the whole result, ranked barcode > SKU > code. The
        // merged query below would scan the full catalogue for
        // the same answer (measured: p95 115 ms for a barcode
        // query without this path, on sqlite with 50k rows).
        $exact = $this->exactMatches($businessId, $raw, $lower);
        if ($exact !== null) {
            return $exact;
        }

        // Archived products never appear in search (F3.6):
        // a merged duplicate's barcode must find nothing, and
        // its old name must find the survivor via the alias.
        $rows = Product::query()
            ->select('products.*')
            ->where('products.business_id', $businessId)
            ->where('products.status', Product::STATUS_ACTIVE)

            ->where(function ($q) use ($tokens, $raw, $lower): void {
                // Exact lookups (equality).
                $q->where('products.barcode', $raw)
                    ->orWhereRaw('LOWER(products.sku) = ?', [$lower])
                    ->orWhereExists(function ($exists) use ($lower): void {
                        $exists->select(DB::raw(1))
                            ->from('supplier_product_codes')
                            ->whereColumn('supplier_product_codes.product_id', 'products.id')
                            ->whereRaw('LOWER(supplier_product_codes.supplier_code) = ?', [$lower]);
                    })
                    // Token AND matching over search_text.
                    ->orWhere(function ($tokenQuery) use ($tokens): void {
                        foreach ($tokens as $token) {
                            $tokenQuery->where('products.search_text', 'like', '%'.$this->escapeLike($token).'%');
                        }
                    });
            })
            ->orderByRaw(
                'CASE '.
                'WHEN products.barcode = ? THEN 0 '.
                'WHEN LOWER(products.sku) = ? THEN 1 '.
                'WHEN EXISTS (SELECT 1 FROM product_aliases WHERE product_aliases.product_id = products.id AND product_aliases.alias = ?) THEN 2 '.
                'WHEN products.search_text LIKE ? THEN 3 '.
                'ELSE 4 END, products.id',
                [$raw, $lower, $normalised, $this->escapeLike($tokens[0]).'%'],
            )
            ->paginate($perPage)
            ->withQueryString();

        return $rows;
    }

    /**
     * Escape the LIKE wildcards in a token so a user typing
     * `%` or `_` cannot widen the match.
     */
    private function escapeLike(string $token): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $token);
    }

    /**
     * Exact matches by barcode, SKU or supplier code (indexed
     * equalities). Returns a paginator of the matches — barcode
     * first, then SKU, then code — or null when nothing matched
     * exactly and the token query must run.
     *
     * @return LengthAwarePaginator<int, Product>|null
     */
    private function exactMatches(int $businessId, string $raw, string $lower): ?LengthAwarePaginator
    {
        $ids = [];

        $barcodeId = Product::query()
            ->where('business_id', $businessId)
            ->where('status', Product::STATUS_ACTIVE)
            ->where('barcode', $raw)
            ->value('id');
        if ($barcodeId !== null) {
            $ids[] = (int) $barcodeId;
        }

        $skuIds = Product::query()
            ->where('business_id', $businessId)
            ->where('status', Product::STATUS_ACTIVE)
            ->whereRaw('LOWER(sku) = ?', [$lower])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        foreach ($skuIds as $id) {
            if (! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        $codeProductIds = SupplierProductCode::query()
            ->where('business_id', $businessId)
            ->whereRaw('LOWER(supplier_code) = ?', [$lower])
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        foreach ($codeProductIds as $id) {
            if (! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        if ($ids === []) {
            return null;
        }

        $products = Product::query()
            ->where('business_id', $businessId)
            ->where('status', Product::STATUS_ACTIVE)
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (Product $product) => array_search($product->getKey(), $ids, true))
            ->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 15;

        $paginator = new LengthAwarePaginator(
            $products->forPage($page, $perPage)->values(),
            $products->count(),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        );

        return $paginator->withQueryString();
    }
}
