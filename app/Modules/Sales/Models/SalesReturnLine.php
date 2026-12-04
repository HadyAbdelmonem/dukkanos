<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\Unit;
use Database\Factories\SalesReturnLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a sales return (F8.9).
 * `cost_snapshot` is the cost per BASE
 * unit the goods come back at (the
 * original sale-line snapshot for a linked
 * return, the current average cost for a
 * no-invoice return); `tax_amount` is the
 * reversed tax for this line; `line_total`
 * is the customer's money back for this
 * line, tax included.
 *
 * @property int $id
 * @property int $sales_return_id
 * @property int|null $sales_invoice_line_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int|null $unit_id
 * @property string $unit_quantity
 * @property string $conversion_factor_snapshot
 * @property string $base_quantity
 * @property string $cost_snapshot
 * @property string $tax_amount
 * @property string|null $tax_class
 * @property string $line_total
 * @property string $value_amount
 * @property string $cost_amount
 */
#[Fillable(['sales_return_id', 'sales_invoice_line_id', 'product_id', 'variant_id', 'unit_id', 'unit_quantity', 'conversion_factor_snapshot', 'base_quantity', 'cost_snapshot', 'tax_amount', 'tax_class', 'line_total', 'value_amount', 'cost_amount'])]
final class SalesReturnLine extends Model
{
    /** @use HasFactory<SalesReturnLineFactory> */
    use HasFactory;

    protected static function newFactory(): SalesReturnLineFactory
    {
        return SalesReturnLineFactory::new();
    }

    protected function casts(): array
    {
        return [
            'unit_quantity' => 'decimal:3',
            'conversion_factor_snapshot' => 'decimal:8',
            'base_quantity' => 'decimal:3',
            'cost_snapshot' => 'decimal:4',
            'tax_amount' => 'decimal:2',
            'line_total' => 'decimal:4',
            'value_amount' => 'decimal:4',
            'cost_amount' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<SalesReturn, $this> */
    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    /** @return BelongsTo<SalesInvoiceLine, $this> */
    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(SalesInvoiceLine::class, 'sales_invoice_line_id');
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
