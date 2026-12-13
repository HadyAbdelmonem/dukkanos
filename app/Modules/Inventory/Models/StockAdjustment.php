<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\StockAdjustmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A stock adjustment (F6.4): the audit
 * trail for a gain or a loss. The record
 * is created first (status pending_approval
 * when the F2.9 approval rule requires it,
 * else posted directly); the movement and
 * the journal are its effects, linked by
 * stock_movement_id / journal_entry_id.
 *
 * @property int $id
 * @property int $business_id
 * @property int $warehouse_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property string $quantity
 * @property string $unit_cost
 * @property string $value
 * @property string $reason
 * @property string $status
 * @property int|null $created_by
 * @property int|null $approved_by
 * @property int|null $stock_movement_id
 * @property int|null $journal_entry_id
 * @property string|null $notes
 * @property Carbon|null $reversed_at
 * @property string|null $reversal_reason
 * @property int|null $reversed_by
 * @property int|null $reversal_journal_entry_id
 * @property int|null $reversal_movement_id
 */
#[Fillable(['business_id', 'warehouse_id', 'product_id', 'variant_id', 'quantity', 'unit_cost', 'value', 'reason', 'status', 'created_by', 'approved_by', 'stock_movement_id', 'journal_entry_id', 'notes', 'reversed_at', 'reversal_reason', 'reversed_by', 'reversal_journal_entry_id', 'reversal_movement_id'])]
final class StockAdjustment extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<StockAdjustmentFactory> */
    use HasFactory;

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_POSTED = 'posted';

    public const STATUS_REJECTED = 'rejected';

    /** Posted, then undone by a reversing movement + journal (Dec 2026). */
    public const STATUS_REVERSED = 'reversed';

    public const STATUSES = [
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_POSTED,
        self::STATUS_REJECTED,
        self::STATUS_REVERSED,
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'value' => 'decimal:4',
            'reversed_at' => 'datetime',
        ];
    }

    protected static function newFactory(): StockAdjustmentFactory
    {
        return StockAdjustmentFactory::new();
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    public function isReversed(): bool
    {
        return $this->status === self::STATUS_REVERSED;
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
        return $this->belongsTo(ProductVariant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<StockMovement, $this> */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }
}
