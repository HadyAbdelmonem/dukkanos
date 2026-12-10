<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\Unit;
use Database\Factories\QuotationLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a quotation (F8.7). The
 * same pricing shape as a sales invoice
 * line (the F8.1 engine prices it), minus
 * the sale-time fields: no cost snapshot
 * (nothing is issued), no cable roll (the
 * roll is picked at invoice time), no
 * last-price apply (a quotation is priced
 * from the list).
 *
 * @property int $id
 * @property int $quotation_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int|null $unit_id
 * @property string $unit_quantity
 * @property string $conversion_factor_snapshot
 * @property string $base_quantity
 * @property string $unit_price
 * @property string|null $unit_price_override Negotiated per-unit price set by a user with `sales.edit_price`; carried into the converted invoice/order.
 * @property string $discount_type
 * @property string $discount_percent
 * @property string $discount_amount Signed: negative when adjustment_direction is addition.
 * @property string $adjustment_direction discount | addition
 * @property string $allocated_discount_amount
 * @property string $tax_amount
 * @property string $line_total
 * @property bool $is_tax_inclusive
 */
#[Fillable(['quotation_id', 'product_id', 'variant_id', 'unit_id', 'unit_quantity', 'conversion_factor_snapshot', 'base_quantity', 'unit_price', 'unit_price_override', 'discount_percent', 'discount_type', 'adjustment_direction', 'discount_amount', 'allocated_discount_amount', 'tax_amount', 'line_total', 'is_tax_inclusive'])]
final class QuotationLine extends Model
{
    /** @use HasFactory<QuotationLineFactory> */
    use HasFactory;

    protected static function newFactory(): QuotationLineFactory
    {
        return QuotationLineFactory::new();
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
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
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

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
