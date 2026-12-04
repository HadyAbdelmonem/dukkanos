<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Sales\Models\SalesReturn;
use App\Shared\Tenancy\BelongsToBusiness;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\SupplierRmaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A supplier RMA (F7.7) — a defective /
 * warranty return to a supplier.
 * Lifecycle: draft → logged → sent →
 * (replaced | credited | repaired |
 * rejected) → closed. The outcome is
 * itself a status; `close` is a separate
 * step from any outcome status.
 *
 * @property int $id
 * @property int $business_id
 * @property int $supplier_id
 * @property int $warehouse_id
 * @property int|null $quarantine_warehouse_id
 * @property string $document_number
 * @property string $status
 * @property string|null $reason
 * @property string|null $customer_return_reference
 * @property int|null $sales_return_id
 * @property Carbon|null $warranty_until
 * @property bool $out_of_warranty
 * @property string|null $out_of_warranty_reason
 * @property string|null $rejected_disposition
 * @property Carbon|null $logged_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $resolved_at
 * @property Carbon|null $closed_at
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'supplier_id', 'warehouse_id', 'quarantine_warehouse_id', 'document_number', 'status', 'reason', 'customer_return_reference', 'sales_return_id', 'warranty_until', 'out_of_warranty', 'out_of_warranty_reason', 'rejected_disposition', 'logged_at', 'sent_at', 'resolved_at', 'closed_at', 'created_by'])]
final class SupplierRma extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<SupplierRmaFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_LOGGED = 'logged';

    public const STATUS_SENT = 'sent';

    public const STATUS_REPLACED = 'replaced';

    public const STATUS_CREDITED = 'credited';

    public const STATUS_REPAIRED = 'repaired';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_LOGGED,
        self::STATUS_SENT,
        self::STATUS_REPLACED,
        self::STATUS_CREDITED,
        self::STATUS_REPAIRED,
        self::STATUS_REJECTED,
        self::STATUS_CLOSED,
    ];

    public const OUTCOMES = [
        self::STATUS_REPLACED,
        self::STATUS_CREDITED,
        self::STATUS_REPAIRED,
        self::STATUS_REJECTED,
    ];

    public const DISPOSITION_WRITE_OFF = 'write_off';

    public const DISPOSITION_RETURN_TO_CUSTOMER = 'return_to_customer';

    public const DISPOSITION_SELL_AS_IS = 'sell_as_is';

    public const REJECTED_DISPOSITIONS = [
        self::DISPOSITION_WRITE_OFF,
        self::DISPOSITION_RETURN_TO_CUSTOMER,
        self::DISPOSITION_SELL_AS_IS,
    ];

    protected static function newFactory(): SupplierRmaFactory
    {
        return SupplierRmaFactory::new();
    }

    protected function casts(): array
    {
        return [
            'warranty_until' => 'date',
            'out_of_warranty' => 'boolean',
            'logged_at' => 'datetime',
            'sent_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function quarantineWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'quarantine_warehouse_id');
    }

    /** @return BelongsTo<SalesReturn, $this> */
    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<SupplierRmaLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SupplierRmaLine::class);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isLogged(): bool
    {
        return $this->status === self::STATUS_LOGGED;
    }

    public function isSent(): bool
    {
        return $this->status === self::STATUS_SENT;
    }

    public function isResolved(): bool
    {
        return in_array($this->status, self::OUTCOMES, true);
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    /** The total value of the defective goods (cost × quantity, 4dp). */
    public function totalAmount(): string
    {
        $total = BigDecimal::zero();

        foreach ($this->lines as $line) {
            $total = $total->plus(
                BigDecimal::of($line->cost_snapshot)
                    ->multipliedBy(BigDecimal::of($line->base_quantity)),
            );
        }

        return $total->toScale(4, RoundingMode::HalfUp)->__toString();
    }
}
