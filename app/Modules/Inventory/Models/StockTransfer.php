<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\StockTransferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stock transfer (F6.5): the record
 * behind a warehouse-to-warehouse move.
 * The lifecycle is draft → pending_approval
 * (only when the approval rule requires it)
 * → approved → dispatched → in_transit
 * (only with the in-transit leg) →
 * completed; cancelled (before dispatch);
 * reversed (terminal, from completed).
 * The movements are the audit trail; the
 * record is never edited after dispatch —
 * a correction is a reversal.
 *
 * @property int $id
 * @property int $business_id
 * @property int $from_warehouse_id
 * @property int $to_warehouse_id
 * @property int|null $quarantine_warehouse_id
 * @property string $transfer_number
 * @property bool $in_transit
 * @property string $status
 * @property int|null $created_by
 * @property int|null $approved_by
 * @property int|null $dispatched_by
 * @property int|null $received_by
 * @property int|null $reversed_by_id
 * @property string|null $notes
 */
#[Fillable(['business_id', 'from_warehouse_id', 'to_warehouse_id', 'quarantine_warehouse_id', 'transfer_number', 'in_transit', 'status', 'created_by', 'approved_by', 'dispatched_by', 'received_by', 'reversed_by_id', 'notes', 'approved_at'])]
final class StockTransfer extends Model
{
    use BelongsToBusiness;
    use HasDocumentAttribution;

    /** @use HasFactory<StockTransferFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REVERSED = 'reversed';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_APPROVED,
        self::STATUS_DISPATCHED,
        self::STATUS_IN_TRANSIT,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
        self::STATUS_REVERSED,
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'in_transit' => 'boolean',
        ];
    }

    protected static function newFactory(): StockTransferFactory
    {
        return StockTransferFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function quarantineWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'quarantine_warehouse_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<StockTransferLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class);
    }

    /** @return BelongsTo<StockTransfer, $this> */
    public function reversal(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by_id');
    }

    /**
     * Money confirmer / approver — the existing approved_by column (Phase 20, F20.2).
     *
     * @return BelongsTo<User, $this>
     */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
