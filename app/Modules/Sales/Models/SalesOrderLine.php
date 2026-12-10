<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\Unit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\SalesOrderLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a sales order (F8.8). Mirrors
 * the quotation line (the F8.1 engine prices
 * it), plus the fulfillment tracking:
 * `fulfilled_quantity` is in the line's unit
 * and `awaiting_arrival` marks a line that was
 * short of stock at confirmation.
 *
 * @property int $id
 * @property int $sales_order_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int|null $unit_id
 * @property string $unit_quantity
 * @property string $conversion_factor_snapshot
 * @property string $base_quantity
 * @property string $unit_price
 * @property string|null $unit_price_override
 * @property string $discount_type
 * @property string $discount_percent
 * @property string $discount_amount Signed: negative when adjustment_direction is addition.
 * @property string $adjustment_direction discount | addition
 * @property string $allocated_discount_amount
 * @property string $tax_amount
 * @property string $line_total
 * @property bool $is_tax_inclusive
 * @property string $fulfilled_quantity
 * @property bool $awaiting_arrival
 */
#[Fillable(['sales_order_id', 'product_id', 'variant_id', 'unit_id', 'unit_quantity', 'conversion_factor_snapshot', 'base_quantity', 'unit_price', 'unit_price_override', 'discount_percent', 'discount_type', 'adjustment_direction', 'discount_amount', 'allocated_discount_amount', 'tax_amount', 'line_total', 'is_tax_inclusive', 'fulfilled_quantity', 'awaiting_arrival'])]
final class SalesOrderLine extends Model
{
    /** @use HasFactory<SalesOrderLineFactory> */
    use HasFactory;

    protected static function newFactory(): SalesOrderLineFactory
    {
        return SalesOrderLineFactory::new();
    }

    protected function casts(): array
    {
        return [
            'unit_quantity' => 'decimal:3',
            'conversion_factor_snapshot' => 'decimal:8',
            'base_quantity' => 'decimal:3',
            'unit_price' => 'decimal:4',
            'unit_price_override' => 'decimal:4',
            'discount_percent' => 'decimal:2',
            'discount_amount' => 'decimal:4',
            'allocated_discount_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'line_total' => 'decimal:4',
            'is_tax_inclusive' => 'boolean',
            'fulfilled_quantity' => 'decimal:3',
            'awaiting_arrival' => 'boolean',
        ];
    }

    /** The quantity still to fulfill, in the line's unit. */
    public function remainingQuantity(): string
    {
        return (string) BigDecimal::of($this->unit_quantity)
            ->minus(BigDecimal::of($this->fulfilled_quantity))
            ->toScale(3, RoundingMode::HalfUp);
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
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
}
