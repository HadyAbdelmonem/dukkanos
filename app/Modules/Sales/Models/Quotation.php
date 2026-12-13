<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\QuotationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A quotation (عرض أسعار, F8.7): a priced
 * offer to a customer. draft → sent →
 * accepted / expired / rejected. The
 * validity date bounds the quoted prices;
 * an accepted quotation converts once
 * into a DRAFT sales invoice. Editing a
 * SENT quotation snapshots the replaced
 * version into quotation_revisions, bumps
 * the version, and returns the status to
 * draft. Closed quotations (accepted /
 * expired / rejected) are never edited.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int $customer_id
 * @property int|null $salesperson_id
 * @property int|null $converted_invoice_id
 * @property int|null $converted_order_id
 * @property string $document_number
 * @property string $status
 * @property int $version
 * @property Carbon|null $valid_until
 * @property string $discount_amount Signed: negative when invoice_adjustment_direction is addition.
 * @property string $invoice_adjustment_direction discount | addition
 * @property string|null $invoice_discount_type
 * @property string|null $invoice_discount_value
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
 * @property Carbon|null $accepted_at
 * @property string|null $payment_terms Free-text payment terms (nullable).
 * @property string|null $delivery_terms Free-text delivery terms (nullable).
 */
#[Fillable(['business_id', 'branch_id', 'customer_id', 'project_id', 'salesperson_id', 'converted_invoice_id', 'converted_order_id', 'document_number', 'status', 'version', 'valid_until', 'discount_amount', 'invoice_discount_type', 'invoice_discount_value', 'invoice_adjustment_direction', 'is_tax_inclusive', 'subtotal_amount', 'tax_amount', 'total_amount', 'currency', 'exchange_rate', 'notes', 'created_by', 'accepted_at', 'payment_terms', 'delivery_terms', 'posted_at'])]
final class Quotation extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_SENT, self::STATUS_ACCEPTED];

    use BelongsToBusiness;

    /** @use HasFactory<QuotationFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SENT = 'sent';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SENT,
        self::STATUS_ACCEPTED,
        self::STATUS_EXPIRED,
        self::STATUS_REJECTED,
    ];

    protected static function newFactory(): QuotationFactory
    {
        return QuotationFactory::new();
    }

    protected function casts(): array
    {
        return [
            'posted_by_backfilled_at' => 'datetime',
            'posted_at' => 'datetime',
            'discount_amount' => 'decimal:4',
            'invoice_discount_value' => 'decimal:4',
            'subtotal_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'exchange_rate' => 'decimal:6',
            'is_tax_inclusive' => 'boolean',
            'valid_until' => 'date',
            'accepted_at' => 'datetime',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isSent(): bool
    {
        return $this->status === self::STATUS_SENT;
    }

    public function isAccepted(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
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

    /** @return BelongsTo<SalesInvoice, $this> */
    public function convertedInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'converted_invoice_id');
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function convertedOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'converted_order_id');
    }

    /** @return HasMany<QuotationLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class);
    }

    /** @return HasMany<QuotationRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(QuotationRevision::class)->orderBy('version');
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
