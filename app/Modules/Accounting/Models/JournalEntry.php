<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Attribution\HasDocumentAttribution;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One posted journal entry (F4.4). The entry is
 * immutable once posted — corrections go through
 * a reversal (F4.5), never an edit.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int $period_id
 * @property string $source_type
 * @property int $source_id
 * @property string $document_number
 * @property string $currency
 * @property string $exchange_rate
 * @property string $status
 * @property string|null $description
 * @property int|null $reversed_by_id
 * @property int $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 * @property string $payload_hash
 */
#[Fillable(['business_id', 'branch_id', 'period_id', 'source_type', 'source_id', 'document_number', 'currency', 'exchange_rate', 'status', 'description', 'reversed_by_id', 'created_by', 'payload_hash', 'posted_at'])]
final class JournalEntry extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_POSTED];

    public const STATUS_POSTED = 'posted';

    public const STATUS_REVERSED = 'reversed';

    protected $casts = [
        'posted_by_backfilled_at' => 'datetime',
        'posted_at' => 'datetime',
        'exchange_rate' => 'decimal:8',
    ];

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

    /** @return BelongsTo<AccountingPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<JournalEntryLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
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
