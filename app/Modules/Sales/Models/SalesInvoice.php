<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Models\ChequeAllocation;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Dates\SerializesBusinessTime;
use App\Shared\Tenancy\BelongsToBusiness;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\SalesInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A sales invoice (F8.2): draft → posted.
 * A draft is a POS cart (held carts are
 * drafts); posting issues the stock, posts
 * the sales + COGS journals and — through
 * the checkout action — records the receipt
 * in one transaction. A posted invoice is
 * immutable; correction is a reversal /
 * return (F8.9/F8.10). A cancelled invoice
 * (F8.10) keeps its history: its amounts,
 * lines and posted_at stay untouched and a
 * separate reversal journal undoes them.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int $customer_id
 * @property int|null $project_id
 * @property int|null $consignment_purchase_invoice_id
 * @property int|null $warehouse_id
 * @property string $document_number
 * @property string $status
 * @property string $payment_type cash | credit | partial — how the invoice will be settled (cash pays in full at checkout, credit pays nothing now, partial pays paid_amount now).
 * @property string $paid_amount The amount paid with the invoice for a partial payment (0 for cash and credit drafts).
 * @property string $discount_amount Signed: negative when invoice_adjustment_direction is addition.
 * @property string $invoice_adjustment_direction discount | addition
 * @property string|null $invoice_discount_type percent | amount — how the stored invoice discount was entered.
 * @property string|null $invoice_discount_value The entered invoice discount (a percent, or an amount in the invoice currency).
 * @property bool $is_tax_inclusive
 * @property string $subtotal_amount
 * @property string $tax_amount
 * @property string $total_amount
 * @property string|null $cash_tendered
 * @property string $change_due
 * @property string $currency
 * @property string $exchange_rate
 * @property string|null $idempotency_key
 * @property string|null $request_hash
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 * @property int|null $salesperson_id
 * @property int|null $sales_order_id
 * @property Carbon|null $posted_at
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int|null $cancelled_by
 * @property int|null $reversal_journal_entry_id
 * @property int|null $copied_from_invoice_id
 * @property string|null $notes
 * @property list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference: string|null}>|null $payment_splits Draft split payments entered on the form; null = legacy single destination.
 * @property Carbon|null $due_date Explicit due date for credit/partial; null derives from customer terms in aging.
 */
#[Fillable(['business_id', 'branch_id', 'customer_id', 'project_id', 'consignment_purchase_invoice_id', 'warehouse_id', 'document_number', 'status', 'payment_type', 'paid_amount', 'discount_amount', 'invoice_discount_type', 'invoice_discount_value', 'invoice_adjustment_direction', 'is_tax_inclusive', 'subtotal_amount', 'tax_amount', 'total_amount', 'cash_tendered', 'change_due', 'currency', 'exchange_rate', 'idempotency_key', 'request_hash', 'created_by', 'salesperson_id', 'sales_order_id', 'posted_at', 'cancelled_at', 'cancel_reason', 'cancelled_by', 'reversal_journal_entry_id', 'copied_from_invoice_id', 'notes', 'due_date', 'payment_splits'])]
final class SalesInvoice extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_POSTED];

    use BelongsToBusiness;
    use SerializesBusinessTime;

    /** @use HasFactory<SalesInvoiceFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_POSTED,
        self::STATUS_CANCELLED,
    ];

    public const PAYMENT_CASH = 'cash';

    public const PAYMENT_CREDIT = 'credit';

    public const PAYMENT_PARTIAL = 'partial';

    public const PAYMENT_TYPES = [
        self::PAYMENT_CASH,
        self::PAYMENT_CREDIT,
        self::PAYMENT_PARTIAL,
    ];

    protected static function newFactory(): SalesInvoiceFactory
    {
        return SalesInvoiceFactory::new();
    }

    protected function casts(): array
    {
        return [
            'posted_by_backfilled_at' => 'datetime',
            'discount_amount' => 'decimal:4',
            'invoice_discount_value' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'payment_splits' => 'array',
            'subtotal_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'cash_tendered' => 'decimal:4',
            'change_due' => 'decimal:4',
            'exchange_rate' => 'decimal:8',
            'is_tax_inclusive' => 'boolean',
            'due_date' => 'date',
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

    /** @return HasMany<SalesInvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesInvoiceLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The salesperson (F8.3): the commercial
     * owner of the sale. Nullable — older
     * invoices and POS walk-in sales have
     * none — and settable on drafts only.
     */
    /** @return BelongsTo<User, $this> */
    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id');
    }

    /**
     * The order this invoice fulfills (F8.8).
     * Null for counter sales and standalone
     * invoices.
     *
     * @return BelongsTo<SalesOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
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

    /**
     * Who cancelled the invoice (F8.10).
     *
     * @return BelongsTo<User, $this>
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * The reversal journal (F8.10), or null
     * while the invoice is not cancelled.
     *
     * @return BelongsTo<JournalEntry, $this>
     */
    public function reversalJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_journal_entry_id');
    }

    /**
     * The invoice this draft was copied from
     * by a copy & cancel (F8.10).
     *
     * @return BelongsTo<SalesInvoice, $this>
     */
    public function copiedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'copied_from_invoice_id');
    }

    /**
     * The amount paid in the same operation
     * as the posting, derived from the stored
     * payment type: a cash invoice pays its
     * full total, a partial one pays its
     * stored amount (never more than the
     * total), a credit invoice pays nothing
     * now. The credit created by posting is
     * total minus this amount.
     */
    public function payingNow(): string
    {
        if ($this->payment_type === self::PAYMENT_CASH) {
            return (string) BigDecimal::of((string) $this->total_amount)->toScale(4, RoundingMode::HalfUp);
        }

        if ($this->payment_type === self::PAYMENT_PARTIAL) {
            $paid = BigDecimal::of((string) $this->paid_amount);
            $total = BigDecimal::of((string) $this->total_amount);

            return (string) ($paid->isLessThan($total) ? $paid : $total)->toScale(4, RoundingMode::HalfUp);
        }

        return '0.0000';
    }

    /**
     * The part of the total that posting
     * would leave unpaid — the new credit
     * the sale creates (0 for a cash
     * invoice, the stored amount less for
     * a partial one, the full total for a
     * credit one).
     */
    public function unpaidAmount(): string
    {
        return (string) BigDecimal::of((string) $this->total_amount)
            ->minus(BigDecimal::of($this->payingNow()))
            ->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * The amount already allocated to this
     * invoice by receipts (F5.6 allocations
     * with allocatable_type `sales_invoice`)
     * and by received cheques (F9.5 cheque
     * allocations — a received cheque settles
     * the invoice at receipt, like a receipt;
     * a bounce/return/cancel reverses the
     * rows). The outstanding receivable is
     * total_amount − allocatedAmount() −
     * returnsTotal().
     */
    public function allocatedAmount(): string
    {
        $sum = PaymentAllocation::query()
            ->where('allocatable_type', 'sales_invoice')
            ->where('allocatable_id', (string) $this->getKey())
            ->where('status', 'active')
            ->sum('allocated_amount');

        $chequeSum = ChequeAllocation::query()
            ->join('cheques', 'cheque_allocations.cheque_id', '=', 'cheques.id')
            ->where('cheque_allocations.allocatable_type', 'sales_invoice')
            ->where('cheque_allocations.allocatable_id', (string) $this->getKey())
            ->where('cheque_allocations.status', ChequeAllocation::STATUS_ACTIVE)
            ->where('cheques.direction', Cheque::DIRECTION_RECEIVED)
            ->sum('cheque_allocations.allocated_amount');

        return BigDecimal::of((string) $sum)->plus(BigDecimal::of((string) $chequeSum))->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    /**
     * What POSTED sales returns took off
     * this invoice (F8.9): a return linked
     * to this invoice reduces it by its
     * total minus whatever it applied to
     * another invoice (offset), and a return
     * applied TO this invoice reduces it by
     * the applied amount.
     */
    public function returnsTotal(): string
    {
        $linked = (string) SalesReturn::query()
            ->where('business_id', $this->business_id)
            ->where('sales_invoice_id', $this->getKey())
            ->where('status', SalesReturn::STATUS_POSTED)
            ->sum('total_amount');

        $appliedAway = (string) SalesReturn::query()
            ->where('business_id', $this->business_id)
            ->where('sales_invoice_id', $this->getKey())
            ->where('status', SalesReturn::STATUS_POSTED)
            ->sum('applied_amount');

        $appliedHere = (string) SalesReturn::query()
            ->where('business_id', $this->business_id)
            ->where('applied_to_invoice_id', $this->getKey())
            ->where('status', SalesReturn::STATUS_POSTED)
            ->sum('applied_amount');

        return BigDecimal::of($linked)
            ->minus(BigDecimal::of($appliedAway))
            ->plus(BigDecimal::of($appliedHere))
            ->toScale(4, RoundingMode::HalfUp)
            ->__toString();
    }

    /**
     * The invoice total net of posted
     * returns — what the F5.6 allocatable
     * resolver reports as the document total
     * (F8.9), so the allocation guard can
     * never over-allocate against a returned
     * invoice.
     */
    public function totalNetOfReturns(): string
    {
        return BigDecimal::of($this->total_amount)
            ->minus(BigDecimal::of($this->returnsTotal()))
            ->toScale(4, RoundingMode::HalfUp)
            ->__toString();
    }

    /**
     * The outstanding receivable: the total
     * less what receipts allocated to it
     * and less what posted returns took off.
     * Returns shrink it in F8.9 — it can go
     * negative, and that negative balance IS
     * the customer's credit balance. A
     * cancelled invoice owes nothing (F8.10):
     * its receivable was reversed in full, so
     * the outstanding is 0 even though the
     * stored total still shows the original
     * amount.
     */
    public function outstandingAmount(): string
    {
        if ($this->isCancelled()) {
            return '0.0000';
        }

        return BigDecimal::of($this->total_amount)
            ->minus(BigDecimal::of($this->allocatedAmount()))
            ->minus(BigDecimal::of($this->returnsTotal()))
            ->toScale(4, RoundingMode::HalfUp)
            ->__toString();
    }

    /**
     * The journal posted by this invoice
     * (source_type `sales_invoice`), or
     * null while the invoice is a draft.
     */
    public function journalEntry(): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('business_id', $this->business_id)
            ->where('source_type', 'sales_invoice')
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
