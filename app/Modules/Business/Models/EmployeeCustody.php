<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An employee custody (F9.7, E9.11): cash issued to an employee,
 * settled with expense receipts, the remainder returned in cash
 * or carried (left open). The issue posts at once (Dr custody
 * 1421 / Cr the source account) and every settlement posts its
 * own journal in the same transaction as its row. `settled_amount`
 * / `returned_amount` are denormalised sums — never edited by
 * hand. A custody is settled when settled + returned equals the
 * amount.
 *
 * @property int $id
 * @property int $business_id
 * @property int $employee_id
 * @property int $cash_account_id
 * @property string $document_number
 * @property string $amount
 * @property Carbon $issued_date
 * @property string|null $purpose
 * @property string $status
 * @property string $settled_amount
 * @property string $returned_amount
 * @property Carbon|null $returned_at
 * @property int|null $created_by
 * @property int|null $issue_journal_entry_id
 * @property string|null $notes
 */
#[Fillable(['business_id', 'employee_id', 'cash_account_id', 'document_number', 'amount', 'issued_date', 'purpose', 'status', 'settled_amount', 'returned_amount', 'returned_at', 'created_by', 'issue_journal_entry_id', 'notes'])]
final class EmployeeCustody extends Model
{
    use BelongsToBusiness;

    public const STATUS_OPEN = 'open';

    public const STATUS_SETTLED = 'settled';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_SETTLED,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'issued_date' => 'date',
            'settled_amount' => 'decimal:4',
            'returned_amount' => 'decimal:4',
            'returned_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    /** The balance still with the employee. */
    public function remainingAmount(): string
    {
        return BigDecimal::of((string) $this->amount)
            ->minus(BigDecimal::of((string) $this->settled_amount))
            ->minus(BigDecimal::of((string) $this->returned_amount))
            ->toScale(4)
            ->__toString();
    }

    /** @return BelongsTo<User, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    /** @return HasMany<EmployeeCustodySettlement, $this> */
    public function settlements(): HasMany
    {
        return $this->hasMany(EmployeeCustodySettlement::class, 'custody_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function issueJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'issue_journal_entry_id');
    }
}
