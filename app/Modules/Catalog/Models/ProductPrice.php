<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Business\Models\Business;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\ProductPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One price (F3.3), keyed by (product/variant, unit, price list)
 * plus a quantity break (`min_quantity`, default 1). Each selling
 * unit has its own price per list — a bigger unit's price is its
 * own number, never only `factor × piece price`.
 *
 * @property int $id
 * @property int $business_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int $unit_id
 * @property int $price_list_id
 * @property string $price
 * @property string|null $minimum_price
 * @property string|null $target_margin_percent
 * @property string $min_quantity
 */
#[Fillable(['business_id', 'product_id', 'variant_id', 'unit_id', 'price_list_id', 'price', 'minimum_price', 'target_margin_percent', 'min_quantity'])]
final class ProductPrice extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<ProductPriceFactory> */
    use HasFactory;

    /**
     * Money/quantity decimals are DECIMAL strings on MySQL but
     * sqlite returns them as int/float — the casts keep them
     * canonical strings on both drivers (the F2.9 lesson).
     *
     * @var array<string, string>
     */
    protected $casts = [
        'price' => 'decimal:4',
        'minimum_price' => 'decimal:4',
        'target_margin_percent' => 'decimal:4',
        'min_quantity' => 'decimal:3',
    ];

    protected static function newFactory(): ProductPriceFactory
    {
        return ProductPriceFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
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

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<PriceList, $this> */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }
}
