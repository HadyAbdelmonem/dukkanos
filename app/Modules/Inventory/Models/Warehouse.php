<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A warehouse (F6.1): one physical
 * warehouse, owned by one branch. Types:
 * sellable, quarantine, damaged, in_transit,
 * consignment (F15.3 — belongs to exactly
 * one supplier, the consignor, who owns the
 * stock until it is sold). The branch is
 * immutable once set.
 *
 * @property int $id
 * @property int $business_id
 * @property int $branch_id
 * @property int|null $supplier_id
 * @property string $name
 * @property string $warehouse_type
 * @property string $status
 */
#[Fillable(['business_id', 'branch_id', 'supplier_id', 'name', 'warehouse_type', 'status'])]
final class Warehouse extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<WarehouseFactory> */
    use HasFactory;

    public const TYPE_SELLABLE = 'sellable';

    public const TYPE_QUARANTINE = 'quarantine';

    public const TYPE_DAMAGED = 'damaged';

    public const TYPE_IN_TRANSIT = 'in_transit';

    public const TYPE_CONSIGNMENT = 'consignment';

    public const TYPES = [
        self::TYPE_SELLABLE,
        self::TYPE_QUARANTINE,
        self::TYPE_DAMAGED,
        self::TYPE_IN_TRANSIT,
        self::TYPE_CONSIGNMENT,
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_ARCHIVED,
    ];

    protected static function newFactory(): WarehouseFactory
    {
        return WarehouseFactory::new();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * The consignor (F15.3): set only on a
     * consignment warehouse — the supplier
     * who owns the stock in it.
     *
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function isConsignment(): bool
    {
        return $this->warehouse_type === self::TYPE_CONSIGNMENT;
    }
}
