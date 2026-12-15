<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\Unit;
use Database\Factories\PurchaseReturnLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a purchase return (F7.5).
 * `cost_snapshot` is the cost per BASE
 * unit the goods leave at; `tax_amount`
 * is the reversed tax for this line;
 * `line_total` is the payable reduction
 * for this line.
 *
 * @property int $id
 * @property int $purchase_return_id
 * @property int|null $purchase_invoice_line_id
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
 */
#[Fillable(['purchase_return_id', 'purchase_invoice_line_id', 'product_id', 'variant_id', 'unit_id', 'unit_quantity', 'conversion_factor_snapshot', 'base_quantity', 'cost_snapshot', 'tax_amount', 'tax_class', 'line_total'])]
final class PurchaseReturnLine extends Model
{
    /** @use HasFactory<PurchaseReturnLineFactory> */
    use HasFactory;

    protected static function newFactory(): PurchaseReturnLineFactory
    {
        return PurchaseReturnLineFactory::new();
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
        ];
    }

    /** @return BelongsTo<PurchaseReturn, $this> */
    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class);
    }

    /** @return BelongsTo<PurchaseInvoiceLine, $this> */
    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoiceLine::class, 'purchase_invoice_line_id');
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
