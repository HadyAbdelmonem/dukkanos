<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Identity\Models\User;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * An owner transaction (F9.4, E9.7): other income, an owner
 * drawing, or a capital injection. One row is one document:
 * creating it posts the cash movement + the journal in the same
 * transaction, so a record never exists without its posting.
 * The kind decides the journal — other income credits the
 * selected income account, a drawing debits owner drawings
 * 3200, a capital injection credits owner capital 3100. A
 * posted record cannot be edited; the correction path is a
 * reversal (§3.5 of the plan), which posts the flipped journal
 * and reverses the movement while the row and both journals
 * stay on the record.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int $cash_account_id
 * @property int $gl_account_id
 * @property string $kind
 * @property string $document_number
 * @property Carbon $occurred_at
 * @property string $amount
 * @property string $currency
 * @property string $status
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 * @property int|null $journal_entry_id
 * @property int|null $reversal_journal_entry_id
 * @property int|null $reversed_by
 * @property Carbon|null $reversed_at
 * @property string|null $reversal_reason
 */
#[Fillable(['business_id', 'branch_id', 'cash_account_id', 'gl_account_id', 'kind', 'document_number', 'occurred_at', 'amount', 'currency', 'status', 'notes', 'created_by', 'journal_entry_id', 'reversal_journal_entry_id', 'reversed_by', 'reversed_at', 'reversal_reason', 'posted_at'])]
final class OwnerTransaction extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_POSTED];

    use BelongsToBusiness;

    public const KIND_OTHER_INCOME = 'other_income';

    public const KIND_OWNER_DRAWING = 'owner_drawing';

    public const KIND_CAPITAL_INJECTION = 'capital_injection';

    public const KINDS = [
        self::KIND_OTHER_INCOME,
        self::KIND_OWNER_DRAWING,
        self::KIND_CAPITAL_INJECTION,
    ];

    public const STATUS_POSTED = 'posted';

    public const STATUS_REVERSED = 'reversed';

    public const STATUSES = [
        self::STATUS_POSTED,
        self::STATUS_REVERSED,
    ];

    /** Numbering prefix per kind (OIN-, DRW-, CAP-). */
    public const NUMBER_PREFIXES = [
        self::KIND_OTHER_INCOME => 'OIN-',
        self::KIND_OWNER_DRAWING => 'DRW-',
        self::KIND_CAPITAL_INJECTION => 'CAP-',
    ];

    /** Cash movement type per kind. */
    public const MOVEMENT_TYPE_FOR_KIND = [
        self::KIND_OTHER_INCOME => 'other_income',
        self::KIND_OWNER_DRAWING => 'owner_drawing',
        self::KIND_CAPITAL_INJECTION => 'capital_injection',
    ];

    protected function casts(): array
    {
        return [
            'posted_by_backfilled_at' => 'datetime',
            'posted_at' => 'datetime',
            'occurred_at' => 'date',
            'reversed_at' => 'datetime',
            'amount' => 'decimal:4',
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

    /** @return BelongsTo<CashAccount, $this> */
    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    /**
     * The counter-account: the selected income account for other
     * income, owner drawings 3200 for a drawing, owner capital
     * 3100 for a capital injection.
     *
     * @return BelongsTo<ChartOfAccount, $this>
     */
    public function counterAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function reversalJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_journal_entry_id');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isOtherIncome(): bool
    {
        return $this->kind === self::KIND_OTHER_INCOME;
    }

    public function isOwnerDrawing(): bool
    {
        return $this->kind === self::KIND_OWNER_DRAWING;
    }

    public function isCapitalInjection(): bool
    {
        return $this->kind === self::KIND_CAPITAL_INJECTION;
    }

    public function isReversed(): bool
    {
        return $this->status === self::STATUS_REVERSED;
    }

    /** Cash flows INTO the account for income and capital, OUT for a drawing. */
    public function direction(): string
    {
        return $this->isOwnerDrawing()
            ? CashAccountMovement::DIRECTION_OUT
            : CashAccountMovement::DIRECTION_IN;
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
