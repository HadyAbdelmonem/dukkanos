<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\Unit;
use Database\Factories\SupplierRmaLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One defective product on an RMA
 * (F7.7). `cost_snapshot` is the
 * invoice line's cost per base unit.
 *
 * @property int $id
 * @property int $supplier_rma_id
 * @property int $purchase_invoice_line_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int|null $unit_id
 * @property string $unit_quantity
 * @property string $conversion_factor_snapshot
 * @property string $base_quantity
 * @property string $cost_snapshot
 * @property string|null $defect_description
 * @property string|null $serial_number
 */
#[Fillable(['supplier_rma_id', 'purchase_invoice_line_id', 'product_id', 'variant_id', 'unit_id', 'unit_quantity', 'conversion_factor_snapshot', 'base_quantity', 'cost_snapshot', 'defect_description', 'serial_number'])]
final class SupplierRmaLine extends Model
{
    /** @use HasFactory<SupplierRmaLineFactory> */
    use HasFactory;

    protected static function newFactory(): SupplierRmaLineFactory
    {
        return SupplierRmaLineFactory::new();
    }

    protected function casts(): array
    {
        return [
            'unit_quantity' => 'decimal:3',
            'conversion_factor_snapshot' => 'decimal:8',
            'base_quantity' => 'decimal:3',
            'cost_snapshot' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<SupplierRma, $this> */
    public function rma(): BelongsTo
    {
        return $this->belongsTo(SupplierRma::class, 'supplier_rma_id');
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
