<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Models\ChequeAllocation;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Dates\SerializesBusinessTime;
use App\Shared\Tenancy\BelongsToBusiness;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\PurchaseInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A purchase invoice (F7.1): draft → posted.
 * Posting creates the stock receipt, the
 * supplier payable and the balanced journal
 * in one transaction. A posted invoice is
 * immutable; correction is a reversal /
 * return (F7.5).
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int $supplier_id
 * @property int|null $warehouse_id
 * @property int|null $purchase_order_id
 * @property string $document_number
 * @property string $status
 * @property bool $is_consignment
 * @property string $freight_amount
 * @property string $freight_allocation
 * @property string $discount_amount Signed: negative when invoice_adjustment_direction is addition.
 * @property string $invoice_adjustment_direction discount | addition
 * @property string|null $discount_type
 * @property string|null $discount_value
 * @property string|null $supplier_invoice_number
 * @property Carbon|null $supplier_invoice_date
 * @property Carbon|null $due_date
 * @property bool $is_tax_inclusive
 * @property string $total_amount
 * @property string $currency
 * @property string $exchange_rate
 * @property string|null $idempotency_key
 * @property string|null $request_hash
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 * @property Carbon|null $posted_at
 * @property list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference: string|null}>|null $payment_splits Draft split payments to the supplier.
 * @property string|null $notes
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int|null $cancelled_by
 * @property int|null $reversal_journal_entry_id
 */
#[Fillable(['business_id', 'branch_id', 'supplier_id', 'warehouse_id', 'purchase_order_id', 'document_number', 'status', 'is_consignment', 'freight_amount', 'freight_allocation', 'discount_amount', 'discount_type', 'discount_value', 'invoice_adjustment_direction', 'supplier_invoice_number', 'supplier_invoice_date', 'due_date', 'is_tax_inclusive', 'total_amount', 'currency', 'exchange_rate', 'idempotency_key', 'request_hash', 'created_by', 'posted_at', 'notes', 'payment_splits', 'cancelled_at', 'cancel_reason', 'cancelled_by', 'reversal_journal_entry_id'])]
final class PurchaseInvoice extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_POSTED];

    use BelongsToBusiness;
    use SerializesBusinessTime;

    /** @use HasFactory<PurchaseInvoiceFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    public const STATUS_CANCELLED_BY_REVERSAL = 'cancelled_by_reversal';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_POSTED,
        self::STATUS_CANCELLED_BY_REVERSAL,
    ];

    public const FREIGHT_BY_VALUE = 'by_value';

    public const FREIGHT_BY_QUANTITY = 'by_quantity';

    public const FREIGHT_ALLOCATIONS = [
        self::FREIGHT_BY_VALUE,
        self::FREIGHT_BY_QUANTITY,
    ];

    protected static function newFactory(): PurchaseInvoiceFactory
    {
        return PurchaseInvoiceFactory::new();
    }

    protected function casts(): array
    {
        return [
            'posted_by_backfilled_at' => 'datetime',
            'freight_amount' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'discount_value' => 'decimal:4',
            'supplier_invoice_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'total_amount' => 'decimal:4',
            'payment_splits' => 'array',
            'exchange_rate' => 'decimal:8',
            'is_tax_inclusive' => 'boolean',
            'is_consignment' => 'boolean',
            'posted_at' => 'datetime',
            'cancelled_at' => 'datetime',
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

    /** @return HasMany<PurchaseInvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceLine::class);
    }

    /** @return HasOne<PurchaseReceipt, $this> */
    public function receipt(): HasOne
    {
        return $this->hasOne(PurchaseReceipt::class);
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
        return $this->status === self::STATUS_CANCELLED_BY_REVERSAL;
    }

    /**
     * The amount already allocated to this
     * invoice by payments (F5.6 allocations
     * with allocatable_type `purchase_invoice`)
     * and by cheques (F9.5): an issued cheque
     * allocates at issue, and a received cheque
     * endorsed to this supplier allocates at
     * endorsement. A cancelled issued cheque
     * reverses its rows. The outstanding payable is
     * total_amount − allocatedAmount().
     */
    public function allocatedAmount(): string
    {
        $sum = PaymentAllocation::query()
            ->where('allocatable_type', 'purchase_invoice')
            ->where('allocatable_id', (string) $this->getKey())
            ->where('status', 'active')
            ->sum('allocated_amount');

        $chequeSum = ChequeAllocation::query()
            ->join('cheques', 'cheque_allocations.cheque_id', '=', 'cheques.id')
            ->where('cheque_allocations.allocatable_type', 'purchase_invoice')
            ->where('cheque_allocations.allocatable_id', (string) $this->getKey())
            ->where('cheque_allocations.status', ChequeAllocation::STATUS_ACTIVE)
            ->where(function (Builder $query) {
                $query->where('cheques.direction', Cheque::DIRECTION_ISSUED)
                    ->orWhere('cheques.status', Cheque::STATUS_ENDORSED);
            })
            ->sum('cheque_allocations.allocated_amount');

        return BigDecimal::of((string) $sum)->plus(BigDecimal::of((string) $chequeSum))->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    /**
     * The amount already credited for this
     * invoice by supplier credit notes
     * (F7.7). The payable is reduced by it:
     * the outstanding is total_amount −
     * allocatedAmount() − returnedAmount()
     * − creditedAmount().
     */
    public function creditedAmount(): string
    {
        $sum = SupplierCredit::query()
            ->where('purchase_invoice_id', $this->getKey())
            ->sum('amount');

        return BigDecimal::of((string) $sum)->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    /**
     * The amount already returned for this
     * invoice by POSTED purchase returns
     * (F7.5). The payable is reduced by it:
     * the outstanding is total_amount −
     * allocatedAmount() − returnedAmount().
     */
    public function returnedAmount(): string
    {
        $sum = PurchaseReturnLine::query()
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_lines.purchase_return_id')
            ->where('purchase_returns.purchase_invoice_id', $this->getKey())
            ->where('purchase_returns.status', PurchaseReturn::STATUS_POSTED)
            ->sum('purchase_return_lines.line_total');

        return BigDecimal::of((string) $sum)->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    /**
     * The outstanding payable: the total less what payments
     * allocated to it, less what posted returns took off, and
     * less what supplier credit notes credited (F7.5, F7.7).
     * A cancelled-by-reversal invoice owes nothing (F7.9):
     * its payable was reversed in full.
     */
    public function outstandingAmount(): string
    {
        if ($this->status === self::STATUS_CANCELLED_BY_REVERSAL) {
            return '0.0000';
        }

        return BigDecimal::of((string) $this->total_amount)
            ->minus(BigDecimal::of($this->allocatedAmount()))
            ->minus(BigDecimal::of($this->returnedAmount()))
            ->minus(BigDecimal::of($this->creditedAmount()))
            ->toScale(4, RoundingMode::HalfUp)
            ->__toString();
    }

    /**
     * The journal posted by this invoice
     * (source_type `purchase_invoice`), or
     * null while the invoice is a draft.
     */
    /**
     * The journal posted by the cancellation (source_type
     * `purchase_invoice_reversal`), or null while the invoice stands.
     */
    public function reversalJournalEntry(): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('business_id', $this->business_id)
            ->where('source_type', 'purchase_invoice_reversal')
            ->where('source_id', $this->getKey())
            ->first();
    }

    public function journalEntry(): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('business_id', $this->business_id)
            ->where('source_type', 'purchase_invoice')
            ->where('source_id', $this->getKey())
            ->first();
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
