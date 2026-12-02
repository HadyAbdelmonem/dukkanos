<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\StockCostCorrectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A documented cost correction (F6.7,
 * E6.8): when a receipt arrives while
 * provisional-cost issues are still
 * outstanding, the difference between
 * the receipt's actual cost and the
 * provisional cost is posted as a
 * balanced journal (Dr/Cr COGS ↔
 * inventory) and recorded here, linked
 * to the receipt movement and to the
 * journal. The original provisional
 * sale movement is never edited.
 *
 * @property int $id
 * @property int $business_id
 * @property int $warehouse_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int $receipt_movement_id
 * @property string $provisional_cost
 * @property string $actual_cost
 * @property string $quantity
 * @property string $amount
 * @property int|null $journal_entry_id
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'warehouse_id', 'product_id', 'variant_id', 'receipt_movement_id', 'provisional_cost', 'actual_cost', 'quantity', 'amount', 'journal_entry_id', 'created_by'])]
final class StockCostCorrection extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<StockCostCorrectionFactory> */
    use HasFactory;

    /** @var array<string, string> */
    protected $casts = [
        'provisional_cost' => 'decimal:4',
        'actual_cost' => 'decimal:4',
        'quantity' => 'decimal:3',
        'amount' => 'decimal:4',
    ];

    protected static function newFactory(): StockCostCorrectionFactory
    {
        return StockCostCorrectionFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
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

    /** @return BelongsTo<StockMovement, $this> */
    public function receiptMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'receipt_movement_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
