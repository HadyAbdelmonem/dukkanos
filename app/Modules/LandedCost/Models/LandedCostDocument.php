<?php

declare(strict_types=1);

namespace App\Modules\LandedCost\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Attribution\HasDocumentAttribution;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A landed-cost document (F14.5): cost components (freight,
 * customs, clearing, insurance, other) linked to one or more
 * posted purchase receipts, allocated across the receipt lines
 * by the chosen method, and posted through the Landed Cost
 * Clearing account (1550). Base currency only; the total is
 * accrued as a payable to the document's supplier and settled
 * through the normal payment flow (the document is an
 * allocatable document).
 *
 * @property int $id
 * @property int $business_id
 * @property int $supplier_id
 * @property string $document_number
 * @property string $allocation_method
 * @property string $total_amount
 * @property string $status
 * @property CarbonImmutable|null $posted_at
 * @property int $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 * @property string|null $notes
 */
final class LandedCostDocument extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_POSTED];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    public const STATUS_CANCELLED = 'cancelled';

    public const METHOD_VALUE = 'by_value';

    public const METHOD_QUANTITY = 'by_quantity';

    public const METHOD_WEIGHT = 'by_weight';

    public const METHOD_VOLUME = 'by_volume';

    public const METHODS = [
        self::METHOD_VALUE,
        self::METHOD_QUANTITY,
        self::METHOD_WEIGHT,
        self::METHOD_VOLUME,
    ];

    public const COMPONENT_FREIGHT = 'freight';

    public const COMPONENT_CUSTOMS = 'customs';

    public const COMPONENT_CLEARING = 'clearing';

    public const COMPONENT_INSURANCE = 'insurance';

    public const COMPONENT_OTHER = 'other';

    public const COMPONENT_TYPES = [
        self::COMPONENT_FREIGHT,
        self::COMPONENT_CUSTOMS,
        self::COMPONENT_CLEARING,
        self::COMPONENT_INSURANCE,
        self::COMPONENT_OTHER,
    ];

    protected $fillable = [
        'business_id',
        'supplier_id',
        'document_number',
        'allocation_method',
        'total_amount',
        'status',
        'posted_at',
        'created_by',
        'notes',
    ];

    protected $casts = [
        'posted_by_backfilled_at' => 'datetime',
        'total_amount' => 'decimal:4',
        'posted_at' => 'immutable_datetime',
    ];

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<LandedCostComponent, $this> */
    public function components(): HasMany
    {
        return $this->hasMany(LandedCostComponent::class);
    }

    /** @return HasMany<LandedCostDocumentReceipt, $this> */
    public function documentReceipts(): HasMany
    {
        return $this->hasMany(LandedCostDocumentReceipt::class);
    }

    /** @return HasMany<LandedCostAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(LandedCostAllocation::class);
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
