<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\SupplierProductCode;
use App\Shared\Arabic\ArabicNormalizer;
use Illuminate\Database\Eloquent\Collection;

/**
 * Match a supplier's invoice line to our products (F3.5).
 * The F7 purchasing import calls this — it never guesses:
 * an exact code either matches one product or returns null,
 * and a name query returns candidates for a human to decide.
 * Every lookup is scoped to the business.
 */
final class SupplierCodeMatcher
{
    /**
     * Exact code match, case-insensitive. When a supplier id
     * is given, only that supplier's rows; when null, any
     * supplier in the business (first by id).
     */
    public function findByCode(Business $business, ?int $supplierId, string $code): ?Product
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        $row = SupplierProductCode::query()
            ->where('business_id', $business->getKey())
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->whereRaw('LOWER(supplier_code) = ?', [mb_strtolower($code)])
            ->orderBy('id')
            ->first();

        return $row === null ? null : $row->product;
    }

    /**
     * Name candidates: every token of the normalised query
     * must be a substring of the normalised `supplier_name`.
     * Ordered by product id. A name is a name, not an
     * identifier — the caller decides.
     *
     * @return Collection<int, Product>
     */
    public function findByName(Business $business, ?int $supplierId, string $name): Collection
    {
        $tokens = ArabicNormalizer::tokens($name);

        if ($tokens === []) {
            return new Collection;
        }

        $productIds = SupplierProductCode::query()
            ->where('business_id', $business->getKey())
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->whereNotNull('supplier_name')
            ->get(['product_id', 'supplier_name'])
            ->filter(function (SupplierProductCode $row) use ($tokens): bool {
                $normalised = ArabicNormalizer::normalize($row->supplier_name ?? '');

                foreach ($tokens as $token) {
                    if (! str_contains($normalised, $token)) {
                        return false;
                    }
                }

                return true;
            })
            ->map(fn (SupplierProductCode $row) => $row->product_id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($productIds === []) {
            return new Collection;
        }

        return Product::query()
            ->where('business_id', $business->getKey())
            ->whereIn('id', $productIds)
            ->orderBy('id')
            ->get();
    }
}
