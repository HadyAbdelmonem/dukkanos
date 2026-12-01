<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Product;

/**
 * The result of parsing a scale barcode (F3.10).
 * `quantity` is set for a weight barcode (kg, 3
 * decimals); `lineTotal` is set for a price barcode
 * (EGP, 2 decimals) — the POS keeps it verbatim.
 */
final readonly class ScaleBarcodeResult
{
    public function __construct(
        public Product $product,
        public string $itemCode,
        public string $valueField,
        public string $value,
        public ?string $quantity,
        public ?string $lineTotal,
    ) {}
}
