<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\SalesOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A sales order (أمر بيع, F8.8): a customer's
 * commitment to buy, optionally with a deposit
 * (عربون) held as a customer advance. draft →
 * confirmed → partially_fulfilled → fulfilled /
 * cancelled. The order itself holds no stock
 * and posts no journal — its deposits are F5.6
 * payments (unapplied advances) and each
 * fulfillment creates + posts a sales invoice
 * that applies the deposit. Confirmation
 * optionally reserves stock (F6.8); a line
 * short of stock is flagged awaiting_arrival.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int $customer_id
 * @property int|null $salesperson_id
 * @property int|null $quotation_id
 * @property int|null $warehouse_id
 * @property string $document_number
 * @property string $status
 * @property string $discount_amount Signed: negative when invoice_adjustment_direction is addition.
 * @property string $invoice_adjustment_direction discount | addition
 * @property bool $is_tax_inclusive
 * @property string $subtotal_amount
 * @property string $tax_amount
 * @property string $total_amount
 * @property string $currency
 * @property string $exchange_rate
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int $awaiting_lines_count
 * @property Carbon|null $delivery_date Promised delivery date (nullable).
 * @property string|null $invoice_discount_type percent | amount — how the order discount was entered.
 * @property string|null $invoice_discount_value The entered order discount.
 */
#[Fillable(['business_id', 'branch_id', 'customer_id', 'project_id', 'salesperson_id', 'quotation_id', 'warehouse_id', 'document_number', 'status', 'discount_amount', 'delivery_date', 'invoice_discount_type', 'invoice_discount_value', 'invoice_adjustment_direction', 'is_tax_inclusive', 'subtotal_amount', 'tax_amount', 'total_amount', 'currency', 'exchange_rate', 'notes', 'created_by', 'confirmed_at', 'cancelled_at', 'cancel_reason', 'posted_at'])]
final class SalesOrder extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_CONFIRMED, self::STATUS_PARTIALLY_FULFILLED, self::STATUS_FULFILLED];

    use BelongsToBusiness;

    /** @use HasFactory<SalesOrderFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_PARTIALLY_FULFILLED = 'partially_fulfilled';

    public const STATUS_FULFILLED = 'fulfilled';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_CONFIRMED,
        self::STATUS_PARTIALLY_FULFILLED,
        self::STATUS_FULFILLED,
        self::STATUS_CANCELLED,
    ];

    protected static function newFactory(): SalesOrderFactory
    {
        return SalesOrderFactory::new();
    }

    protected function casts(): array
    {
        return [
            'posted_by_backfilled_at' => 'datetime',
            'posted_at' => 'datetime',
            'discount_amount' => 'decimal:4',
            'delivery_date' => 'date',
            'invoice_discount_value' => 'decimal:4',
            'subtotal_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'exchange_rate' => 'decimal:6',
            'is_tax_inclusive' => 'boolean',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    public function isPartiallyFulfilled(): bool
    {
        return $this->status === self::STATUS_PARTIALLY_FULFILLED;
    }

    public function isFulfilled(): bool
    {
        return $this->status === self::STATUS_FULFILLED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /** The order can still take fulfillments. */
    public function isFulfillable(): bool
    {
        return in_array($this->status, [self::STATUS_CONFIRMED, self::STATUS_PARTIALLY_FULFILLED], true);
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

    /** @return BelongsTo<User, $this> */
    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id');
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return HasMany<SalesOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class);
    }

    /** @return HasMany<SalesOrderDeposit, $this> */
    public function deposits(): HasMany
    {
        return $this->hasMany(SalesOrderDeposit::class);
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
