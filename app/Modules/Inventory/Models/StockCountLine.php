<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a stock count (F6.6): the
 * snapshot quantity (immutable, taken
 * from the balance table at snapshot time),
 * the counted quantity (null until counted),
 * the variance (counted − snapshot, stored
 * at apply time), and whether the line was
 * applied (a second apply is refused).
 *
 * @property int $id
 * @property int $stock_count_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property string $snapshot_quantity
 * @property string|null $counted_quantity
 * @property string $variance
 * @property bool $applied
 * @property int|null $stock_movement_id
 */
#[Fillable(['stock_count_id', 'product_id', 'variant_id', 'snapshot_quantity', 'counted_quantity', 'variance', 'applied', 'stock_movement_id'])]
final class StockCountLine extends Model
{
    protected function casts(): array
    {
        return [
            'snapshot_quantity' => 'decimal:3',
            'counted_quantity' => 'decimal:3',
            'variance' => 'decimal:3',
            'applied' => 'boolean',
        ];
    }

    /** @return BelongsTo<StockCount, $this> */
    public function count(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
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

    /** @return BelongsTo<StockMovement, $this> */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }
}
