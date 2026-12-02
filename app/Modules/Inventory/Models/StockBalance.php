<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\StockBalanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stock balance (F6.2): the projection.
 * One row per business/warehouse/product/
 * variant (`variant_key` is the variant id
 * or 0 for the base product — a unique
 * index on a nullable column would allow
 * duplicate null rows). The row is only
 * ever changed by RecordStockMovementAction
 * — never by hand (F6.10 reconciles it).
 *
 * @property int $id
 * @property int $business_id
 * @property int $warehouse_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int $variant_key
 * @property string $on_hand
 * @property string $reserved
 * @property string $average_cost
 * @property string $provisional_quantity
 * @property string $provisional_cost
 */
#[Fillable(['business_id', 'warehouse_id', 'product_id', 'variant_id', 'variant_key', 'on_hand', 'reserved', 'average_cost', 'provisional_quantity', 'provisional_cost'])]
final class StockBalance extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<StockBalanceFactory> */
    use HasFactory;

    /** @var array<string, string> */
    protected $casts = [
        'on_hand' => 'decimal:3',
        'reserved' => 'decimal:3',
        'average_cost' => 'decimal:4',
        'provisional_quantity' => 'decimal:3',
        'provisional_cost' => 'decimal:4',
    ];

    protected static function newFactory(): StockBalanceFactory
    {
        return StockBalanceFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /**
     * The balance row for one key, or a
     * zero row when none exists yet.
     */
    public static function balanceFor(int $businessId, int $warehouseId, int $productId, ?int $variantId): self
    {
        return self::query()
            ->where('business_id', $businessId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('variant_key', $variantId ?? 0)
            ->first() ?? new self([
                'business_id' => $businessId,
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'variant_id' => $variantId,
                'variant_key' => $variantId ?? 0,
                'on_hand' => '0.000',
                'reserved' => '0.000',
                'average_cost' => '0.0000',
                'provisional_quantity' => '0.000',
                'provisional_cost' => '0.0000',
            ]);
    }
}
