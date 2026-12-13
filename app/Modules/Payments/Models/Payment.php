<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models;

use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Tax\Models\WithholdingDeduction;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Tenancy\BelongsToBusiness;
use Brick\Math\BigDecimal;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Payment / receipt header (F5.6). One row
 * per payment document; the money moves in
 * `payment_splits`, the document links in
 * `payment_allocations`, and the unapplied
 * credit is derived: total − active
 * allocations. The request hash is stored
 * for the idempotency rule (E5.21) and must
 * never be exposed in a response or a prop.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property string $document_number
 * @property Carbon|null $payment_date
 * @property string $payment_type
 * @property int|null $party_id
 * @property string|null $party_type
 * @property string $total_amount
 * @property string $currency
 * @property string $exchange_rate
 * @property string $status
 * @property string $idempotency_key
 * @property string $request_hash
 * @property bool $has_duplicate_reference
 * @property int|null $reverses_payment_id
 * @property int|null $reversed_by_id
 * @property int|null $refunds_payment_id
 * @property int|null $sales_return_id
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 */
#[Fillable(['business_id', 'branch_id', 'document_number', 'payment_date', 'payment_type', 'party_id', 'party_type', 'total_amount', 'currency', 'exchange_rate', 'status', 'idempotency_key', 'request_hash', 'has_duplicate_reference', 'reverses_payment_id', 'reversed_by_id', 'refunds_payment_id', 'sales_return_id', 'notes', 'created_by', 'approved_by', 'posted_at', 'approved_at'])]
final class Payment extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_POSTED];

    /** Phase 20 (F20.2): money confirmed at recording; confirmer reuses approved_by. */
    public const ATTRIBUTION_CONFIRM_ON_CREATE = true;

    use BelongsToBusiness;

    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_PAYMENT = 'payment';

    public const STATUS_POSTED = 'posted';

    public const STATUS_REVERSED = 'reversed';

    /** @var array<string, string> */
    protected $casts = [
        'approved_at' => 'datetime',
        'posted_by_backfilled_at' => 'datetime',
        'posted_at' => 'datetime',
        'total_amount' => 'decimal:4',
        'exchange_rate' => 'decimal:8',
        'has_duplicate_reference' => 'boolean',
        'payment_date' => 'date',
    ];

    protected static function newFactory(): PaymentFactory
    {
        return PaymentFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return HasMany<PaymentSplit, $this> */
    public function splits(): HasMany
    {
        return $this->hasMany(PaymentSplit::class);
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /** @return HasOne<WithholdingDeduction, $this> */
    public function withholdingDeduction(): HasOne
    {
        return $this->hasOne(WithholdingDeduction::class);
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** The explicit unapplied credit: total − active allocations. */
    public function unappliedAmount(): string
    {
        $allocated = $this->allocations()->where('status', PaymentAllocation::STATUS_ACTIVE)->sum('allocated_amount');

        return (string) BigDecimal::of($this->total_amount)->minus(BigDecimal::of((string) $allocated))->toScale(4);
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
