<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Shared\Tenancy\BelongsToBusiness;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\StockReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A stock reservation (F6.8): a hold
 * on real stock for an order or a
 * deposit (Phase 8). The outstanding
 * hold is quantity − released −
 * consumed. It posts NO stock
 * movement and NO journal — it is a
 * hold on the balance projection
 * only, tracked in
 * `stock_balances.reserved`.
 *
 * @property int $id
 * @property int $business_id
 * @property int $warehouse_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property string $reservation_number
 * @property string $source_type
 * @property int|null $source_id
 * @property string|null $source_number
 * @property string $quantity
 * @property string $released_quantity
 * @property string $consumed_quantity
 * @property string $status
 * @property Carbon|null $expires_at
 * @property string|null $notes
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'warehouse_id', 'product_id', 'variant_id', 'reservation_number', 'source_type', 'source_id', 'source_number', 'quantity', 'released_quantity', 'consumed_quantity', 'status', 'expires_at', 'notes', 'created_by'])]
final class StockReservation extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<StockReservationFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_RELEASED = 'released';

    public const STATUS_CONSUMED = 'consumed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_RELEASED,
        self::STATUS_CONSUMED,
        self::STATUS_EXPIRED,
        self::STATUS_CANCELLED,
    ];

    /** @var array<string, string> */
    protected $casts = [
        'quantity' => 'decimal:3',
        'released_quantity' => 'decimal:3',
        'consumed_quantity' => 'decimal:3',
        'expires_at' => 'datetime',
    ];

    protected static function newFactory(): StockReservationFactory
    {
        return StockReservationFactory::new();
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

    /**
     * The quantity still held by this
     * reservation.
     */
    public function outstandingQuantity(): string
    {
        return (string) BigDecimal::of($this->quantity)
            ->minus(BigDecimal::of($this->released_quantity))
            ->minus(BigDecimal::of($this->consumed_quantity))
            ->toScale(3, RoundingMode::HalfUp);
    }

    public function isTerminal(): bool
    {
        return $this->status !== self::STATUS_ACTIVE;
    }
}
