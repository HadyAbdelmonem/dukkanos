<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a stock transfer (F6.5):
 * the requested quantity, and — after
 * receipt — the split into received,
 * damaged and quarantined quantities.
 * The short quantity (requested − received
 * − damaged − quarantined) is genuinely
 * lost in transit and stays unreceived.
 *
 * @property int $id
 * @property int $stock_transfer_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property string $quantity
 * @property string $received_quantity
 * @property string $damaged_quantity
 * @property string $quarantined_quantity
 * @property string $unit_cost
 */
#[Fillable(['stock_transfer_id', 'product_id', 'variant_id', 'quantity', 'received_quantity', 'damaged_quantity', 'quarantined_quantity', 'unit_cost'])]
final class StockTransferLine extends Model
{
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'received_quantity' => 'decimal:3',
            'damaged_quantity' => 'decimal:3',
            'quarantined_quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<StockTransfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }
}
