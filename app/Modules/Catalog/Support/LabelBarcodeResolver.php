<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Product;

/**
 * Which barcode goes on a label (F3.8, E3.11): the
 * variant's barcode first, then the unit's, then the
 * product's. A label never shows another product's
 * barcode — the resolution is per item.
 */
final class LabelBarcodeResolver
{
    /**
     * @return array{barcode: string|null, source: string}
     *                                                     source is 'variant' | 'unit' | 'product' | 'none'.
     */
    public function resolve(Product $product, ?int $unitId, ?int $variantId): array
    {
        if ($variantId !== null) {
            $variant = $product->variants()->where('id', $variantId)->first();
            if ($variant !== null && $variant->barcode !== null && $variant->barcode !== '') {
                return ['barcode' => $variant->barcode, 'source' => 'variant'];
            }
        }

        if ($unitId !== null) {
            $unit = $product->productUnits()->where('unit_id', $unitId)->first();
            if ($unit !== null && $unit->barcode !== null && $unit->barcode !== '') {
                return ['barcode' => $unit->barcode, 'source' => 'unit'];
            }
        }

        if ($product->barcode !== null && $product->barcode !== '') {
            return ['barcode' => $product->barcode, 'source' => 'product'];
        }

        return ['barcode' => null, 'source' => 'none'];
    }
}
