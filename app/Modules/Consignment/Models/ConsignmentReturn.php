<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Attribution\HasDocumentAttribution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An unsold return to the consignor (F15.3): stock that
 * never sold goes back to the supplier. Posting takes it
 * out of the consignment warehouse and reduces the lots —
 * with NO journal, because the stock was never in our GL.
 *
 * @property int $id
 * @property int $business_id
 * @property int $supplier_id
 * @property int $warehouse_id
 * @property string $document_number
 * @property string $status
 * @property string|null $reason
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 */
final class ConsignmentReturn extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_POSTED];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_POSTED,
    ];

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'supplier_id',
        'warehouse_id',
        'document_number',
        'status',
        'reason',
        'created_by',
        'posted_at',
    ];

    protected $casts = [
        'posted_by_backfilled_at' => 'datetime',
        'posted_at' => 'datetime',
    ];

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

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ConsignmentReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ConsignmentReturnLine::class)->orderBy('sort_order');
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
     * Who made the document effective (Phase 20, F20.1).
     *
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
