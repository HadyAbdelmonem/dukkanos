<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stock movement (F6.2): one row of the
 * append-only ledger. `base_quantity` is
 * the signed quantity in base units —
 * positive in, negative out. The original
 * is never edited or deleted; a correction
 * is a new movement with `reversal_id`
 * pointing at it.
 *
 * @property int $id
 * @property int $business_id
 * @property int $warehouse_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int|null $cable_roll_id
 * @property string $movement_type
 * @property string $source_type
 * @property int|null $source_id
 * @property string|null $source_number
 * @property int|null $unit_id
 * @property string $unit_quantity
 * @property string $conversion_factor_snapshot
 * @property string $base_quantity
 * @property string $unit_cost
 * @property bool $is_provisional_cost
 * @property int|null $reversal_id
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'warehouse_id', 'product_id', 'variant_id', 'cable_roll_id', 'movement_type', 'source_type', 'source_id', 'source_number', 'unit_id', 'unit_quantity', 'conversion_factor_snapshot', 'base_quantity', 'unit_cost', 'is_provisional_cost', 'reversal_id', 'created_by', 'created_at'])]
final class StockMovement extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    public const TYPE_OPENING = 'opening';

    public const TYPE_PURCHASE_RECEIPT = 'purchase_receipt';

    public const TYPE_SALE_ISSUE = 'sale_issue';

    public const TYPE_SALES_RETURN = 'sales_return';

    /**
     * The stock that comes back when a posted
     * sales invoice is cancelled (F8.10): the
     * mirror of `sale_issue`, a positive
     * inflow at the line's cost snapshot.
     */
    public const TYPE_SALE_REVERSAL = 'sale_reversal';

    /**
     * A posted sales return cancelled by reversal: the goods the
     * customer brought back leave the warehouse again (an outflow at
     * the line's cost snapshot).
     */
    public const TYPE_SALES_RETURN_REVERSAL = 'sales_return_reversal';

    public const TYPE_PURCHASE_RETURN = 'purchase_return';

    /** A posted purchase invoice cancelled by reversal: stock goes back out. */
    public const TYPE_PURCHASE_REVERSAL = 'purchase_reversal';

    /**
     * Consignment stock arriving from the
     * consignor (F15.3): an inflow at the
     * agreed cost, with no journal.
     */
    public const TYPE_CONSIGNMENT_RECEIPT = 'consignment_receipt';

    /**
     * Unsold consignment stock going back to
     * the consignor (F15.3): an outflow, with
     * no journal.
     */
    public const TYPE_CONSIGNMENT_RETURN = 'consignment_return';

    public const TYPE_RMA_DISPOSAL = 'rma_disposal';

    public const TYPE_ADJUSTMENT_IN = 'adjustment_in';

    public const TYPE_ADJUSTMENT_OUT = 'adjustment_out';

    public const TYPE_TRANSFER_OUT = 'transfer_out';

    public const TYPE_TRANSFER_IN = 'transfer_in';

    public const TYPE_COUNT_ADJUSTMENT = 'count_adjustment';

    public const TYPE_CABLE_CUT = 'cable_cut';

    public const TYPE_SCRAP = 'scrap';

    public const TYPE_DAMAGE = 'damage';

    public const TYPE_PRODUCTION_IN = 'production_in';

    public const TYPE_PRODUCTION_OUT = 'production_out';

    public const TYPES = [
        self::TYPE_OPENING,
        self::TYPE_PURCHASE_RECEIPT,
        self::TYPE_SALE_ISSUE,
        self::TYPE_SALES_RETURN,
        self::TYPE_SALES_RETURN_REVERSAL,
        self::TYPE_SALE_REVERSAL,
        self::TYPE_PURCHASE_RETURN,
        self::TYPE_PURCHASE_REVERSAL,
        self::TYPE_CONSIGNMENT_RECEIPT,
        self::TYPE_CONSIGNMENT_RETURN,
        self::TYPE_RMA_DISPOSAL,
        self::TYPE_ADJUSTMENT_IN,
        self::TYPE_ADJUSTMENT_OUT,
        self::TYPE_TRANSFER_OUT,
        self::TYPE_TRANSFER_IN,
        self::TYPE_COUNT_ADJUSTMENT,
        self::TYPE_CABLE_CUT,
        self::TYPE_SCRAP,
        self::TYPE_DAMAGE,
        self::TYPE_PRODUCTION_IN,
        self::TYPE_PRODUCTION_OUT,
    ];

    /** @var bool */
    public $timestamps = false;

    /** @var array<string, string> */
    protected $casts = [
        'unit_quantity' => 'decimal:3',
        'conversion_factor_snapshot' => 'decimal:8',
        'base_quantity' => 'decimal:3',
        'unit_cost' => 'decimal:4',
        'is_provisional_cost' => 'boolean',
    ];

    protected static function newFactory(): StockMovementFactory
    {
        return StockMovementFactory::new();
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

    /** @return BelongsTo<CableRoll, $this> */
    public function cableRoll(): BelongsTo
    {
        return $this->belongsTo(CableRoll::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The ledger-derived balance for one key
     * (F6.10's seam): the sum of the signed
     * base quantities over the ledger. The
     * balance table MUST agree with this.
     */
    public static function ledgerBalance(int $businessId, int $warehouseId, int $productId, ?int $variantId): string
    {
        // A database sum on a DECIMAL column returns a
        // string on MySQL but a float on sqlite — the
        // decimal math must go through BigDecimal either
        // way (the F5.9 collection-sum lesson).
        $sum = self::query()
            ->where('business_id', $businessId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('variant_id', $variantId)
            ->sum('base_quantity');

        return (string) BigDecimal::of((string) $sum)->toScale(3, RoundingMode::HalfUp);
    }
}
