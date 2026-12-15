<?php

declare(strict_types=1);

namespace App\Modules\LandedCost\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use App\Modules\Purchasing\Models\PurchaseReceiptLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One receipt line's share of a landed-cost document (F14.5).
 * The audit trail of the allocation: the basis value under the
 * document's method, the allocated amount (which sums exactly
 * to the document total across the document's rows), and the
 * explicit split between the inventory portion (goods still
 * on hand) and the COGS portion (goods already sold). The
 * original sale is never rewritten — the COGS portion posts
 * as a new journal on the posting date.
 *
 * @property int $id
 * @property int $landed_cost_document_id
 * @property int $purchase_receipt_id
 * @property int $purchase_receipt_line_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int $warehouse_id
 * @property string $received_quantity
 * @property string $remaining_quantity
 * @property string $sold_quantity
 * @property string $on_hand_at_posting
 * @property string $basis_value
 * @property string $allocated_amount
 * @property string $inventory_amount
 * @property string $cogs_amount
 */
final class LandedCostAllocation extends Model
{
    protected $fillable = [
        'landed_cost_document_id',
        'purchase_receipt_id',
        'purchase_receipt_line_id',
        'product_id',
        'variant_id',
        'warehouse_id',
        'received_quantity',
        'remaining_quantity',
        'sold_quantity',
        'on_hand_at_posting',
        'basis_value',
        'allocated_amount',
        'inventory_amount',
        'cogs_amount',
    ];

    protected $casts = [
        'received_quantity' => 'decimal:3',
        'remaining_quantity' => 'decimal:3',
        'sold_quantity' => 'decimal:3',
        'on_hand_at_posting' => 'decimal:3',
        'basis_value' => 'decimal:4',
        'allocated_amount' => 'decimal:4',
        'inventory_amount' => 'decimal:4',
        'cogs_amount' => 'decimal:4',
    ];

    /** @return BelongsTo<LandedCostDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LandedCostDocument::class, 'landed_cost_document_id');
    }

    /** @return BelongsTo<PurchaseReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceipt::class, 'purchase_receipt_id');
    }

    /** @return BelongsTo<PurchaseReceiptLine, $this> */
    public function receiptLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceiptLine::class, 'purchase_receipt_line_id');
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

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
