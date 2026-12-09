<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A physical cash session (F9.2) — one drawer shift on one
 * cashbox. The float is the cashier's physical count at open;
 * the expected closing is the float plus the window's net
 * movements; the variance is counted minus expected. The session
 * never owns movements — it reads the account's ledger inside its
 * window, so the ledger stays the single source of truth and a
 * locked session's numbers cannot drift. The opening variance
 * (float minus the ledger balance at open) is recorded, never
 * journaled at open.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int $cash_account_id
 * @property string $session_number
 * @property int|null $opened_by
 * @property int|null $current_holder_id
 * @property Carbon $opened_at
 * @property string $float_amount
 * @property array<string, int>|null $open_denominations
 * @property string $opening_balance
 * @property string $status
 * @property int|null $closed_by
 * @property Carbon|null $closed_at
 * @property string|null $close_mode
 * @property string|null $counted_closing
 * @property array<string, int>|null $close_denominations
 * @property string|null $expected_closing
 * @property string|null $variance
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_reason
 * @property string|null $opening_note
 * @property string|null $variance_reason
 * @property int|null $adjustment_movement_id
 * @property int|null $adjustment_journal_entry_id
 */
#[Fillable(['business_id', 'branch_id', 'cash_account_id', 'session_number', 'opened_by', 'current_holder_id', 'opened_at', 'float_amount', 'open_denominations', 'opening_balance', 'status', 'closed_by', 'closed_at', 'close_mode', 'counted_closing', 'close_denominations', 'expected_closing', 'variance', 'reviewed_by', 'reviewed_at', 'review_reason', 'opening_note', 'variance_reason', 'adjustment_movement_id', 'adjustment_journal_entry_id'])]
final class CashSession extends Model
{
    use BelongsToBusiness;

    public const STATUS_OPEN = 'open';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_LOCKED = 'locked';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_PENDING_REVIEW,
        self::STATUS_LOCKED,
    ];

    public const CLOSE_BLIND = 'blind';

    public const CLOSE_STANDARD = 'standard';

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'float_amount' => 'decimal:4',
            'opening_balance' => 'decimal:4',
            'counted_closing' => 'decimal:4',
            'expected_closing' => 'decimal:4',
            'variance' => 'decimal:4',
            'open_denominations' => 'array',
            'close_denominations' => 'array',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /** @return BelongsTo<User, $this> */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_holder_id');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<CashAccountMovement, $this> */
    public function adjustmentMovement(): BelongsTo
    {
        return $this->belongsTo(CashAccountMovement::class, 'adjustment_movement_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function adjustmentJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'adjustment_journal_entry_id');
    }

    /** @return HasMany<CashSessionHandover, $this> */
    public function handovers(): HasMany
    {
        return $this->hasMany(CashSessionHandover::class, 'cash_session_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isPendingReview(): bool
    {
        return $this->status === self::STATUS_PENDING_REVIEW;
    }

    public function isLocked(): bool
    {
        return $this->status === self::STATUS_LOCKED;
    }
}
