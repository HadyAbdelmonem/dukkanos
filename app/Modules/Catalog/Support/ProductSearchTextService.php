<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Product;
use App\Shared\Arabic\ArabicNormalizer;

/**
 * Builds the normalised, index-only `search_text` of a product
 * (F3.1, plan §0.6). F3.4 builds the actual search on this column;
 * F3.1 only guarantees it is always current: the product
 * create/update Actions call `rebuild()` after every change, and
 * category/brand renames rebuild the affected products. F3.4
 * adds supplier product codes to the token build (and rebuilds
 * on code set/remove).
 *
 * Only the search column is normalised — display text is never
 * touched.
 */
final class ProductSearchTextService
{
    /**
     * Rebuild and persist the product's `search_text` from its
     * current names, SKU, barcode, brand, category ancestry,
     * attribute values, aliases and supplier codes.
     */
    public function rebuild(Product $product): void
    {
        $product->search_text = self::build($product);
        $product->save();
    }

    /**
     * The normalised search text for a product, without persisting.
     * The product's relations (brand, category, attributes, aliases,
     * supplier codes) are read when loaded; missing relations are
     * loaded here.
     */
    public static function build(Product $product): string
    {
        // `load`, not `loadMissing`: the factory's afterCreating
        // rebuild (F3.4) may have loaded these relations while
        // they were still empty, and `loadMissing` would then
        // reuse the stale empty collections.
        $product->load(['brand', 'category', 'attributes', 'aliases', 'supplierCodes']);

        $parts = [
            $product->name_ar,
            $product->name_en ?? '',
            $product->sku,
            $product->barcode ?? '',
            $product->brand === null ? '' : $product->brand->name,
        ];

        $category = $product->category;
        while ($category !== null) {
            $parts[] = $category->name_ar;
            $parts[] = $category->name_en ?? '';
            $category = $category->parent;
        }

        foreach ($product->attributes as $attribute) {
            $parts[] = $attribute->attribute_name;
            $parts[] = $attribute->attribute_value;
        }

        foreach ($product->aliases as $alias) {
            $parts[] = $alias->alias;
        }

        foreach ($product->supplierCodes as $code) {
            $parts[] = $code->supplier_code;
            $parts[] = $code->supplier_name ?? '';
        }

        $tokens = [];
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            foreach (ArabicNormalizer::tokens((string) $part) as $token) {
                $tokens[] = $token;
            }
        }

        return implode(' ', array_values(array_unique($tokens)));
    }
}
