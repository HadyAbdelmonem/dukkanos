<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\Unit;
use Database\Factories\SalesInvoiceLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a sales invoice (F8.2).
 *
 * @property int $id
 * @property int $sales_invoice_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int|null $unit_id
 * @property int|null $cable_roll_id
 * @property string $unit_quantity
 * @property string $conversion_factor_snapshot
 * @property string $base_quantity
 * @property string $unit_price
 * @property string|null $unit_price_override An explicit per-unit price set by a user with `sales.edit_price` — used instead of the price-list / last price when present.
 * @property string $discount_percent
 * @property string $discount_type percent | amount — how the line discount was entered (the derived percent is kept in `discount_percent` either way).
 * @property string $discount_amount Signed: negative when adjustment_direction is addition.
 * @property string $adjustment_direction discount | addition
 * @property string $allocated_discount_amount
 * @property string $tax_amount
 * @property string|null $tax_class
 * @property string $line_total
 * @property string $cost_snapshot
 * @property bool $is_tax_inclusive
 * @property bool $use_last_price
 */
#[Fillable(['sales_invoice_id', 'product_id', 'variant_id', 'unit_id', 'cable_roll_id', 'unit_quantity', 'conversion_factor_snapshot', 'base_quantity', 'unit_price', 'unit_price_override', 'discount_percent', 'discount_type', 'adjustment_direction', 'discount_amount', 'allocated_discount_amount', 'tax_amount', 'tax_class', 'line_total', 'cost_snapshot', 'is_tax_inclusive', 'use_last_price'])]
final class SalesInvoiceLine extends Model
{
    /** @use HasFactory<SalesInvoiceLineFactory> */
    use HasFactory;

    protected static function newFactory(): SalesInvoiceLineFactory
    {
        return SalesInvoiceLineFactory::new();
    }

    protected function casts(): array
    {
        return [
            'unit_quantity' => 'decimal:3',
            'conversion_factor_snapshot' => 'decimal:8',
            'base_quantity' => 'decimal:3',
            'unit_price' => 'decimal:4',
            'unit_price_override' => 'decimal:4',
            'discount_percent' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'allocated_discount_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'line_total' => 'decimal:4',
            'cost_snapshot' => 'decimal:4',
            'is_tax_inclusive' => 'boolean',
            'use_last_price' => 'boolean',
        ];
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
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

    /** @return BelongsTo<CableRoll, $this> */
    public function cableRoll(): BelongsTo
    {
        return $this->belongsTo(CableRoll::class);
    }
}
