<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Tenancy\BelongsToBusiness;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A purchase order (F7.2): the quantity +
 * price agreement with a supplier. Draft →
 * approved → partially_received → received
 * → closed (cancelled is terminal from
 * draft / approved). `partially_received`
 * and `received` are DERIVED from the
 * posted invoices linked to the order
 * (PurchaseOrderStatusService) — never set
 * directly. The order has no stored total
 * (computed on the fly) and no freight /
 * discount / tax: those live on the invoice.
 * Batch B adds the ERP header fields
 * (expected delivery date, payment terms
 * as free text, currency default EGP);
 * the currency carries into the converted
 * invoice, which already supports it.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int $supplier_id
 * @property int|null $warehouse_id
 * @property string $document_number
 * @property string $status
 * @property int|null $created_by
 * @property int|null $approved_by
 * @property string|null $notes
 * @property Carbon|null $expected_delivery_date
 * @property string|null $payment_terms
 * @property string $currency
 */
#[Fillable(['business_id', 'branch_id', 'supplier_id', 'warehouse_id', 'document_number', 'status', 'created_by', 'approved_by', 'notes', 'expected_delivery_date', 'payment_terms', 'currency', 'approved_at'])]
final class PurchaseOrder extends Model
{
    use BelongsToBusiness;
    use HasDocumentAttribution;

    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PARTIALLY_RECEIVED = 'partially_received';

    public const STATUS_RECEIVED = 'received';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_APPROVED,
        self::STATUS_PARTIALLY_RECEIVED,
        self::STATUS_RECEIVED,
        self::STATUS_CLOSED,
        self::STATUS_CANCELLED,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'expected_delivery_date' => 'date:Y-m-d',
        ];
    }

    protected static function newFactory(): PurchaseOrderFactory
    {
        return PurchaseOrderFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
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

    /** @return HasMany<PurchaseOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    /** @return HasMany<PurchaseInvoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(PurchaseInvoice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPendingApproval(): bool
    {
        return $this->status === self::STATUS_PENDING_APPROVAL;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isConvertible(): bool
    {
        return in_array($this->status, [
            self::STATUS_APPROVED,
            self::STATUS_PARTIALLY_RECEIVED,
            self::STATUS_RECEIVED,
        ], true);
    }

    /**
     * The order total (Σ line qty × unit
     * cost, in the entered units) — computed
     * on the fly, never stored.
     */
    public function totalAmount(): BigDecimal
    {
        $total = BigDecimal::zero();

        foreach ($this->lines as $line) {
            $total = $total->plus(BigDecimal::of($line->unit_quantity)->multipliedBy(BigDecimal::of($line->unit_cost)));
        }

        return $total->toScale(4, RoundingMode::HalfUp);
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
