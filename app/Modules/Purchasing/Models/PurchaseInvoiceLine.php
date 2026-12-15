<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\Unit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\PurchaseInvoiceLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a purchase invoice (F7.1).
 * `discount_amount` is the line's own
 * discount; `allocated_discount_amount` is
 * its share of the invoice-level discount;
 * `allocated_freight_amount` is its share
 * of the freight. `cost_snapshot` is the
 * landed cost per BASE unit. `tax_amount`
 * and `line_total` are computed at posting
 * through the F3.9 seam.
 *
 * @property int $id
 * @property int $purchase_invoice_id
 * @property int|null $consignment_receipt_line_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int|null $unit_id
 * @property string $unit_quantity
 * @property string $conversion_factor_snapshot
 * @property string $base_quantity
 * @property string $unit_cost
 * @property string $discount_amount Signed: negative when adjustment_direction is addition.
 * @property string $adjustment_direction discount | addition
 * @property string $discount_type
 * @property string $discount_percent
 * @property string $allocated_discount_amount
 * @property string $allocated_freight_amount
 * @property string $tax_amount
 * @property string|null $tax_class
 * @property string $line_total
 * @property string $cost_snapshot
 */
#[Fillable(['purchase_invoice_id', 'consignment_receipt_line_id', 'product_id', 'variant_id', 'unit_id', 'unit_quantity', 'conversion_factor_snapshot', 'base_quantity', 'unit_cost', 'discount_amount', 'discount_type', 'discount_percent', 'adjustment_direction', 'allocated_discount_amount', 'allocated_freight_amount', 'tax_amount', 'tax_class', 'line_total', 'cost_snapshot'])]
final class PurchaseInvoiceLine extends Model
{
    /** @use HasFactory<PurchaseInvoiceLineFactory> */
    use HasFactory;

    protected static function newFactory(): PurchaseInvoiceLineFactory
    {
        return PurchaseInvoiceLineFactory::new();
    }

    protected function casts(): array
    {
        return [
            'unit_quantity' => 'decimal:3',
            'conversion_factor_snapshot' => 'decimal:8',
            'base_quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'discount_percent' => 'decimal:2',
            'allocated_discount_amount' => 'decimal:4',
            'allocated_freight_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'line_total' => 'decimal:4',
            'cost_snapshot' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<PurchaseInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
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

    /**
     * The line's net after both discounts
     * (before tax, before freight).
     */
    public function netAmount(): string
    {
        return BigDecimal::of($this->unit_quantity)
            ->multipliedBy($this->unit_cost)
            ->minus($this->discount_amount)
            ->minus($this->allocated_discount_amount)
            ->toScale(4, RoundingMode::HalfUp)
            ->__toString();
    }
}
