<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Shared\Tenancy\BelongsToBusiness;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\PurchaseInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
 * @property string $freight_amount
 * @property string $freight_allocation
 * @property string $discount_amount
 * @property bool $is_tax_inclusive
 * @property string $total_amount
 * @property string $currency
 * @property string $exchange_rate
 * @property string|null $idempotency_key
 * @property string|null $request_hash
 * @property int|null $created_by
 * @property Carbon|null $posted_at
 * @property string|null $notes
 */
#[Fillable(['business_id', 'branch_id', 'supplier_id', 'warehouse_id', 'purchase_order_id', 'document_number', 'status', 'freight_amount', 'freight_allocation', 'discount_amount', 'is_tax_inclusive', 'total_amount', 'currency', 'exchange_rate', 'idempotency_key', 'request_hash', 'created_by', 'posted_at', 'notes'])]
final class PurchaseInvoice extends Model
{
    use BelongsToBusiness;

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
            'freight_amount' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'exchange_rate' => 'decimal:8',
            'is_tax_inclusive' => 'boolean',
            'posted_at' => 'datetime',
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

    /**
     * The amount already allocated to this
     * invoice by payments (F5.6 allocations
     * with allocatable_type `purchase_invoice`).
     * The outstanding payable is
     * total_amount − allocatedAmount().
     */
    public function allocatedAmount(): string
    {
        $sum = PaymentAllocation::query()
            ->where('allocatable_type', 'purchase_invoice')
            ->where('allocatable_id', (string) $this->getKey())
            ->where('status', 'active')
            ->sum('allocated_amount');

        return BigDecimal::of((string) $sum)->toScale(4, RoundingMode::HalfUp)->__toString();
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
     * The journal posted by this invoice
     * (source_type `purchase_invoice`), or
     * null while the invoice is a draft.
     */
    public function journalEntry(): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('business_id', $this->business_id)
            ->where('source_type', 'purchase_invoice')
            ->where('source_id', $this->getKey())
            ->first();
    }
}
