<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\ProductUnit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Price resolution (F3.3). Prices are keyed by
 * (product/variant, unit, price list) plus a quantity break.
 * The conversion factor only SUGGESTS a default — a stored
 * unit price is always its own number.
 */
final class PriceResolver
{
    /**
     * The price row for a quantity: the row with the greatest
     * `min_quantity ≤ quantity`, falling back to the base row
     * (min_quantity = 1). Null when no price exists for this
     * (product, variant, unit, list).
     */
    public function resolve(
        Product $product,
        ?int $variantId,
        int $unitId,
        int $priceListId,
        string $quantity,
    ): ?ProductPrice {
        $rows = ProductPrice::query()
            ->where('business_id', $product->business_id)
            ->where('product_id', $product->getKey())
            ->where('variant_id', $variantId)
            ->where('unit_id', $unitId)
            ->where('price_list_id', $priceListId)
            ->orderByDesc('min_quantity')
            ->get();

        $wanted = BigDecimal::of($quantity);

        foreach ($rows as $row) {
            if (BigDecimal::of($row->min_quantity)->isLessThanOrEqualTo($wanted)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The factor-suggested default for a unit price: the base
     * unit's price in the same list × the unit's conversion
     * factor (scale 4, half-up). Null when the base unit has
     * no price in this list (nothing to suggest from).
     */
    public function suggestedPrice(Product $product, int $unitId, int $priceListId): ?string
    {
        $base = $product->productUnits()->where('unit_role', ProductUnit::ROLE_BASE)->first();
        $unit = $product->productUnits()->where('unit_id', $unitId)->first();

        if ($base === null || $unit === null || $unit->isBase()) {
            return null;
        }

        $basePrice = $this->resolve($product, null, $base->unit_id, $priceListId, '1');

        if ($basePrice === null) {
            return null;
        }

        return (string) BigDecimal::of($basePrice->price)
            ->multipliedBy(BigDecimal::of($unit->conversion_factor))
            ->toScale(4, RoundingMode::HalfUp);
    }
}
