<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Models\Payment;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\SalesReturnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A sales return (F8.9): goods a customer
 * brings back, linked to a posted sales
 * invoice by default (a no-invoice return
 * needs the business setting
 * `sales_return_policy = allow_unlinked`
 * plus a reason and the
 * `sales.return_unlinked` permission).
 * Posting restores/reclassifies the stock
 * by disposition and reverses revenue,
 * discount, VAT and COGS. The settlement
 * decides what the customer gets: credit
 * (the receivable falls), refund (cash out
 * from an explicit account) or offset (the
 * credit applies to another posted invoice
 * of the same customer). An exchange links
 * the return to the new sale it spawns.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int|null $sales_invoice_id
 * @property int $customer_id
 * @property int $warehouse_id
 * @property int|null $quarantine_warehouse_id
 * @property int|null $applied_to_invoice_id
 * @property int|null $refund_payment_id
 * @property int|null $exchange_invoice_id
 * @property string $document_number
 * @property string $status
 * @property string $return_type
 * @property string $disposition
 * @property string $settlement
 * @property string|null $reason
 * @property string $total_amount
 * @property string $subtotal_amount
 * @property string $tax_amount
 * @property string $applied_amount
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 * @property Carbon|null $posted_at Posting-journal timestamp; only present when selected as a query alias.
 * @property string|null $currency Posting-journal currency; only present when selected as a query alias.
 */
#[Fillable(['business_id', 'branch_id', 'sales_invoice_id', 'customer_id', 'project_id', 'warehouse_id', 'quarantine_warehouse_id', 'applied_to_invoice_id', 'refund_payment_id', 'exchange_invoice_id', 'document_number', 'status', 'return_type', 'disposition', 'settlement', 'reason', 'total_amount', 'subtotal_amount', 'tax_amount', 'applied_amount', 'created_by', 'posted_at', 'cancelled_at', 'cancel_reason', 'cancelled_by', 'reversal_journal_entry_id'])]
final class SalesReturn extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_POSTED];

    use BelongsToBusiness;

    /** @use HasFactory<SalesReturnFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    /**
     * A posted return undone by reversal (the invoice's F8.10 flow):
     * the goods leave the warehouse again, the journal is reversed and
     * the receivable comes back. The document keeps its history.
     */
    public const STATUS_CANCELLED = 'cancelled';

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

    public const SETTLEMENT_CREDIT = 'credit';

    public const SETTLEMENT_REFUND = 'refund';

    public const SETTLEMENT_OFFSET = 'offset';

    public const SETTLEMENTS = [
        self::SETTLEMENT_CREDIT,
        self::SETTLEMENT_REFUND,
        self::SETTLEMENT_OFFSET,
    ];

    protected static function newFactory(): SalesReturnFactory
    {
        return SalesReturnFactory::new();
    }

    protected function casts(): array
    {
        return [
            'posted_by_backfilled_at' => 'datetime',
            'posted_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'total_amount' => 'decimal:4',
            'subtotal_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'applied_amount' => 'decimal:4',
        ];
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

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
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

    /** @return BelongsTo<SalesInvoice, $this> */
    public function appliedToInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'applied_to_invoice_id');
    }

    /** @return BelongsTo<Payment, $this> */
    public function refundPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'refund_payment_id');
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function exchangeInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'exchange_invoice_id');
    }

    /** @return HasMany<SalesReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesReturnLine::class);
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

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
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
