<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\StockCostAdjustmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An explicit cost adjustment (F6.7,
 * E6.6): an authorized user sets a new
 * average cost for one key. The value
 * delta (on_hand × (new − old)) posts
 * as a balanced journal (gain: Dr
 * inventory / Cr inventory adjustment;
 * loss: the opposite) and is recorded
 * here, linked to the journal.
 *
 * @property int $id
 * @property int $business_id
 * @property int $warehouse_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property string $old_average_cost
 * @property string $new_average_cost
 * @property string $on_hand
 * @property string $value_delta
 * @property int|null $journal_entry_id
 * @property string|null $notes
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'warehouse_id', 'product_id', 'variant_id', 'old_average_cost', 'new_average_cost', 'on_hand', 'value_delta', 'journal_entry_id', 'notes', 'created_by'])]
final class StockCostAdjustment extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<StockCostAdjustmentFactory> */
    use HasFactory;

    /** @var array<string, string> */
    protected $casts = [
        'old_average_cost' => 'decimal:4',
        'new_average_cost' => 'decimal:4',
        'on_hand' => 'decimal:3',
        'value_delta' => 'decimal:4',
    ];

    protected static function newFactory(): StockCostAdjustmentFactory
    {
        return StockCostAdjustmentFactory::new();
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

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
