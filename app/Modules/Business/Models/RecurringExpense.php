<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Tenancy\BelongsToBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A recurring expense template (F9.3, E9.6). The template IS the
 * authorisation for its generated expenses: generation creates
 * the expense ACCRUED (journal posted) but never moves cash.
 * Pause/resume and edits are audited; an edit applies to FUTURE
 * occurrences only. Resuming does NOT backfill the occurrences
 * missed while paused — `next_due_at` simply continues from
 * where it was.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int $gl_account_id
 * @property int|null $supplier_id
 * @property int|null $default_cash_account_id
 * @property string $recurring_number
 * @property string $amount
 * @property string $tax_amount
 * @property string $currency
 * @property string $frequency
 * @property int $interval
 * @property Carbon $next_due_at
 * @property Carbon|null $ends_at
 * @property string $status
 * @property string|null $notes
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'branch_id', 'gl_account_id', 'supplier_id', 'default_cash_account_id', 'recurring_number', 'amount', 'tax_amount', 'currency', 'frequency', 'interval', 'next_due_at', 'ends_at', 'status', 'notes', 'created_by'])]
final class RecurringExpense extends Model
{
    use BelongsToBusiness;

    public const FREQUENCY_WEEKLY = 'weekly';

    public const FREQUENCY_MONTHLY = 'monthly';

    public const FREQUENCY_YEARLY = 'yearly';

    public const FREQUENCIES = [
        self::FREQUENCY_WEEKLY,
        self::FREQUENCY_MONTHLY,
        self::FREQUENCY_YEARLY,
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_PAUSED,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'next_due_at' => 'date',
            'ends_at' => 'date',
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

    /** @return BelongsTo<CashAccount, $this> */
    public function defaultCashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'default_cash_account_id');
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

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'recurring_expense_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isPaused(): bool
    {
        return $this->status === self::STATUS_PAUSED;
    }

    /**
     * Whether this template owes an occurrence on $date. The
     * comparison is on DATE strings, never on instants: the due
     * date is a calendar date and $date is the business-local
     * day, so a timezone offset between the two must never make
     * a due-today template look not-due (or vice versa).
     */
    public function isDueOn(CarbonImmutable $date): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        $due = $this->next_due_at->toDateString();
        $day = $date->toDateString();

        if ($due > $day) {
            return false;
        }

        return $this->ends_at === null || $this->ends_at->toDateString() >= $due;
    }

    /**
     * The next $count occurrence dates from next_due_at
     * (Batch D preview), stopping at ends_at. Pure calendar
     * math — generation itself is unchanged.
     *
     * @return list<string>
     */
    public function upcomingDates(int $count = 5): array
    {
        $dates = [];
        $due = CarbonImmutable::parse($this->next_due_at->toDateString());

        while (count($dates) < $count) {
            if ($this->ends_at !== null && $due->toDateString() > $this->ends_at->toDateString()) {
                break;
            }
            $dates[] = $due->toDateString();
            $due = $this->nextDueAfter($due);
        }

        return $dates;
    }

    /** The next due date after $date, advancing by frequency × interval. */
    public function nextDueAfter(CarbonImmutable $date): CarbonImmutable
    {
        return match ($this->frequency) {
            self::FREQUENCY_WEEKLY => $date->addWeeks($this->interval),
            self::FREQUENCY_YEARLY => $date->addYearsNoOverflow($this->interval),
            default => $date->addMonthsNoOverflow($this->interval),
        };
    }
}
