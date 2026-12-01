<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;

/**
 * Business-wide SKU / barcode uniqueness checks (F3.1, plan §0.10).
 * Uniqueness spans two tables: a variant SKU may not equal any
 * product SKU in the same business (and vice versa), and the same
 * holds for barcodes. The per-table unique indexes are only a
 * backstop; these checks are the rule, and they always run through
 * the parent product (F2.5 rule).
 */
final class CatalogUniqueness
{
    public static function skuTaken(int $businessId, string $sku, ?int $ignoreProductId = null, ?int $ignoreVariantId = null): bool
    {
        $productTaken = Product::query()
            ->where('business_id', $businessId)
            ->where('sku', $sku)
            ->when($ignoreProductId !== null, fn ($q) => $q->where('id', '!=', $ignoreProductId))
            ->exists();

        if ($productTaken) {
            return true;
        }

        return ProductVariant::query()
            ->whereHas('product', fn ($q) => $q->where('business_id', $businessId))
            ->where('sku', $sku)
            ->when($ignoreVariantId !== null, fn ($q) => $q->where('id', '!=', $ignoreVariantId))
            ->exists();
    }

    public static function barcodeTaken(int $businessId, string $barcode, ?int $ignoreProductId = null, ?int $ignoreVariantId = null): bool
    {
        $productTaken = Product::query()
            ->where('business_id', $businessId)
            ->where('barcode', $barcode)
            ->when($ignoreProductId !== null, fn ($q) => $q->where('id', '!=', $ignoreProductId))
            ->exists();

        if ($productTaken) {
            return true;
        }

        return ProductVariant::query()
            ->whereHas('product', fn ($q) => $q->where('business_id', $businessId))
            ->where('barcode', $barcode)
            ->when($ignoreVariantId !== null, fn ($q) => $q->where('id', '!=', $ignoreVariantId))
            ->exists();
    }
}
