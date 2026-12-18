<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Dates\SerializesBusinessTime;
use App\Shared\Tenancy\BelongsToBusiness;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * An expense (F9.3, E9.5). Creating one recognises it at once:
 * the accrual journal (Dr category / Cr expense_payables 2120)
 * posts in the same transaction as the row, so an expense is
 * never a bare cash-out and never an unposted promise. The
 * status is derived from what the movement ledger says is paid
 * — `paidAmount()` sums the expense's POSTED `expense_payout`
 * movements, so the ledger stays the single source of truth and
 * the number cannot drift. An accrued expense cannot be edited;
 * only notes and attachments change after creation, and cancel
 * is allowed only while unpaid (§3.6 of the plan).
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int $gl_account_id
 * @property int|null $supplier_id
 * @property int|null $recurring_expense_id
 * @property string $expense_number
 * @property Carbon $incurred_at
 * @property Carbon|null $occurrence_date
 * @property string $total_amount
 * @property string $tax_amount
 * @property string $currency
 * @property string $status
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 * @property int|null $cancelled_by
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int|null $accrual_journal_entry_id
 * @property int|null $cancel_journal_entry_id
 */
#[Fillable(['business_id', 'branch_id', 'gl_account_id', 'supplier_id', 'project_id', 'recurring_expense_id', 'expense_number', 'incurred_at', 'occurrence_date', 'total_amount', 'tax_amount', 'currency', 'status', 'notes', 'created_by', 'cancelled_by', 'cancelled_at', 'cancel_reason', 'accrual_journal_entry_id', 'cancel_journal_entry_id', 'posted_at'])]
final class Expense extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_UNPAID, self::STATUS_PARTIALLY_PAID, self::STATUS_PAID];

    use BelongsToBusiness;
    use SerializesBusinessTime;

    public const STATUS_UNPAID = 'unpaid';

    public const STATUS_PARTIALLY_PAID = 'partially_paid';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_UNPAID,
        self::STATUS_PARTIALLY_PAID,
        self::STATUS_PAID,
        self::STATUS_CANCELLED,
    ];

    protected function casts(): array
    {
        return [
            'posted_by_backfilled_at' => 'datetime',
            'posted_at' => 'datetime',
            'incurred_at' => 'date',
            'occurrence_date' => 'date',
            'cancelled_at' => 'datetime',
            'total_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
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

    /** @return BelongsTo<ChartOfAccount, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<RecurringExpense, $this> */
    public function recurring(): BelongsTo
    {
        return $this->belongsTo(RecurringExpense::class, 'recurring_expense_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function accrualJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'accrual_journal_entry_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function cancelJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'cancel_journal_entry_id');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** @return HasMany<CashAccountMovement, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(CashAccountMovement::class, 'source_id')
            ->where('source_type', 'expense')
            ->where('movement_type', 'expense_payout');
    }

    /** The net amount (total minus tax) — the category leg. */
    public function netAmount(): string
    {
        return (string) BigDecimal::of((string) $this->total_amount)
            ->minus(BigDecimal::of((string) $this->tax_amount))
            ->toScale(4);
    }

    /**
     * What the movement ledger says is paid: the sum of the
     * expense's POSTED `expense_payout` movements, negated
     * (outflows are stored negative). A reversed movement does
     * not count — its status is `reversed`, not `posted`.
     */
    public function paidAmount(): string
    {
        $sum = (string) CashAccountMovement::query()
            ->where('business_id', $this->business_id)
            ->where('source_type', 'expense')
            ->where('source_id', (string) $this->getKey())
            ->where('movement_type', 'expense_payout')
            ->where('posting_status', CashAccountMovement::STATUS_POSTED)
            ->sum('signed_amount');

        return (string) BigDecimal::of($sum)->negated()->toScale(4);
    }

    public function remainingAmount(): string
    {
        return (string) BigDecimal::of((string) $this->total_amount)
            ->minus(BigDecimal::of($this->paidAmount()))
            ->toScale(4);
    }

    public function statusFor(string $paid): string
    {
        $paidValue = BigDecimal::of($paid);
        $total = BigDecimal::of((string) $this->total_amount);

        if ($paidValue->isZero()) {
            return self::STATUS_UNPAID;
        }

        if ($paidValue->isEqualTo($total)) {
            return self::STATUS_PAID;
        }

        return self::STATUS_PARTIALLY_PAID;
    }

    public function isUnpaid(): bool
    {
        return $this->status === self::STATUS_UNPAID;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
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
