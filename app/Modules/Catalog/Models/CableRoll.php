<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cable roll / coil (F3.12): one physical roll of
 * cable. Lengths are meters; money is DECIMAL(18,4).
 * `remaining_length_m` starts equal to the original
 * and only the cut workflow (F6.12) changes it.
 * `warehouse_id` is a real FK since F6.1 (it was a
 * string name before).
 *
 * @property int $id
 * @property int $business_id
 * @property int $product_id
 * @property string $roll_code
 * @property string|null $barcode
 * @property string $original_length_m
 * @property string $remaining_length_m
 * @property string $total_cost
 * @property string $cost_per_meter
 * @property int|null $supplier_id
 * @property string|null $receipt_reference
 * @property int|null $warehouse_id
 * @property string $status
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'product_id', 'roll_code', 'barcode', 'original_length_m', 'remaining_length_m', 'total_cost', 'cost_per_meter', 'supplier_id', 'receipt_reference', 'warehouse_id', 'status', 'created_by'])]
final class CableRoll extends Model
{
    public const STATUS_AVAILABLE = 'available';

    public const STATUS_OPENED = 'opened';

    public const STATUS_DEPLETED = 'depleted';

    public const STATUS_DAMAGED = 'damaged';

    public const STATUS_QUARANTINED = 'quarantined';

    public const STATUSES = [
        self::STATUS_AVAILABLE,
        self::STATUS_OPENED,
        self::STATUS_DEPLETED,
        self::STATUS_DAMAGED,
        self::STATUS_QUARANTINED,
    ];

    /** @var array<string, list<string>> */
    public const TRANSITIONS = [
        self::STATUS_AVAILABLE => [self::STATUS_OPENED, self::STATUS_DAMAGED, self::STATUS_QUARANTINED],
        self::STATUS_OPENED => [self::STATUS_DEPLETED, self::STATUS_DAMAGED, self::STATUS_QUARANTINED],
        self::STATUS_DAMAGED => [self::STATUS_AVAILABLE, self::STATUS_QUARANTINED],
        self::STATUS_QUARANTINED => [self::STATUS_AVAILABLE, self::STATUS_DAMAGED],
        self::STATUS_DEPLETED => [],
    ];

    protected $casts = [
        'original_length_m' => 'decimal:3',
        'remaining_length_m' => 'decimal:3',
        'total_cost' => 'decimal:4',
        'cost_per_meter' => 'decimal:4',
    ];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return HasMany<CableRollEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(CableRollEvent::class)->orderBy('id');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
