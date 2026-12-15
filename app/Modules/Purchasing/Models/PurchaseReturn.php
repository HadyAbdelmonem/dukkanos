<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\PurchaseReturnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A purchase return (F7.5): goods sent
 * back to a supplier, linked to a posted
 * purchase invoice by default (a
 * no-invoice return needs the business
 * setting `return_policy = allow_unlinked`
 * plus a reason). Posting takes the goods
 * out of the warehouse (or moves them to
 * the quarantine warehouse) and reverses
 * the payable by the return's total.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $purchase_invoice_id
 * @property int $supplier_id
 * @property int $warehouse_id
 * @property int|null $quarantine_warehouse_id
 * @property string $document_number
 * @property string $status
 * @property string $return_type
 * @property string $disposition
 * @property string|null $reason
 * @property string $total_amount
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 */
#[Fillable(['business_id', 'purchase_invoice_id', 'supplier_id', 'warehouse_id', 'quarantine_warehouse_id', 'document_number', 'status', 'return_type', 'disposition', 'reason', 'total_amount', 'created_by', 'posted_at'])]
final class PurchaseReturn extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_POSTED];

    use BelongsToBusiness;

    /** @use HasFactory<PurchaseReturnFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    public const TYPE_LINKED = 'linked';

    public const TYPE_NO_INVOICE = 'no_invoice';

    public const DISPOSITION_RESTOCK = 'restock';

    public const DISPOSITION_DAMAGED = 'damaged';

    public const DISPOSITION_QUARANTINE = 'quarantine';

    public const DISPOSITIONS = [
        self::DISPOSITION_RESTOCK,
        self::DISPOSITION_DAMAGED,
        self::DISPOSITION_QUARANTINE,
    ];

    protected static function newFactory(): PurchaseReturnFactory
    {
        return PurchaseReturnFactory::new();
    }

    protected function casts(): array
    {
        return [
            'posted_by_backfilled_at' => 'datetime',
            'posted_at' => 'datetime',
            'total_amount' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<PurchaseInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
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

    /** @return HasMany<PurchaseReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    public function isLinked(): bool
    {
        return $this->return_type === self::TYPE_LINKED;
    }

    /**
     * Who made the document effective (Phase 20, F20.1).
     *
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
