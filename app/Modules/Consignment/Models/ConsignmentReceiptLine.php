<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One lot of consignment stock (F15.3): a receipt line
 * with the agreed unit cost (base currency) and the
 * quantity still on hand. Sales consume the lots FIFO;
 * unsold returns draw from a specific lot. The agreed
 * cost never changes after receiving.
 *
 * @property int $id
 * @property int $consignment_receipt_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int|null $unit_id
 * @property string $quantity
 * @property string $agreed_unit_cost
 * @property string $quantity_remaining
 * @property int $sort_order
 */
final class ConsignmentReceiptLine extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'consignment_receipt_id',
        'product_id',
        'variant_id',
        'unit_id',
        'quantity',
        'agreed_unit_cost',
        'quantity_remaining',
        'sort_order',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'quantity' => 'decimal:3',
        'agreed_unit_cost' => 'decimal:4',
        'quantity_remaining' => 'decimal:3',
    ];

    /** @return BelongsTo<ConsignmentReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(ConsignmentReceipt::class, 'consignment_receipt_id');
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
        return $this->belongsTo(Unit::class);
    }

    /** @return HasMany<ConsignmentConsumption, $this> */
    public function consumptions(): HasMany
    {
        return $this->hasMany(ConsignmentConsumption::class, 'consignment_receipt_line_id');
    }
}
