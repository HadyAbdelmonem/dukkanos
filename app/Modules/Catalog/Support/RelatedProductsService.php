<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductRelationship;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads product relationships (F3.11): every relation
 * touching a product, from either side, because the
 * relation always reads as "related is [type] of
 * product". This is the seam the POS (F16.1) will
 * call — it returns the typed list and never decides
 * anything.
 */
final class RelatedProductsService
{
    /** @return Collection<int, ProductRelationship> */
    public function forProduct(Product $product): Collection
    {
        return ProductRelationship::query()
            ->where('business_id', $product->business_id)
            ->where(function ($query) use ($product): void {
                $query->where('product_id', $product->getKey())
                    ->orWhere('related_product_id', $product->getKey());
            })
            ->with(['product', 'relatedProduct'])
            ->orderBy('type')
            ->orderBy('id')
            ->get();
    }

    /**
     * The other side of a relation from this product's
     * point of view.
     */
    public function otherSide(ProductRelationship $relation, Product $product): Product
    {
        $other = (int) $relation->product_id === (int) $product->getKey()
            ? $relation->relatedProduct
            : $relation->product;

        if ($other === null) {
            throw new \LogicException('A relationship row must always have both products.');
        }

        return $other;
    }
}
