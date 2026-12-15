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
 * An employee advance (F9.7, E9.12): cash issued to an employee,
 * repaid in cash against a schedule. The issue posts at once
 * (Dr employee receivables 1422 / Cr the cashbox — the matrix
 * row is cash-only) and every repayment posts its own journal
 * in the same transaction as its row. `repaid_amount` is a
 * denormalised sum of the repayment rows — never edited by
 * hand. Payroll deduction is later (there is no payroll module).
 *
 * @property int $id
 * @property int $business_id
 * @property int $employee_id
 * @property int $cash_account_id
 * @property string $document_number
 * @property string $amount
 * @property Carbon $issued_date
 * @property string $status
 * @property string $repaid_amount
 * @property int|null $created_by
 * @property int|null $issue_journal_entry_id
 * @property string|null $notes
 */
#[Fillable(['business_id', 'employee_id', 'cash_account_id', 'document_number', 'amount', 'issued_date', 'status', 'repaid_amount', 'created_by', 'issue_journal_entry_id', 'notes'])]
final class EmployeeAdvance extends Model
{
    use BelongsToBusiness;

    public const STATUS_OPEN = 'open';

    public const STATUS_PARTIALLY_REPAID = 'partially_repaid';

    public const STATUS_REPAID = 'repaid';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_PARTIALLY_REPAID,
        self::STATUS_REPAID,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'issued_date' => 'date',
            'repaid_amount' => 'decimal:4',
        ];
    }

    /** The balance still owed by the employee. */
    public function remainingAmount(): string
    {
        return BigDecimal::of((string) $this->amount)
            ->minus(BigDecimal::of((string) $this->repaid_amount))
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

    /** @return HasMany<EmployeeAdvanceInstallment, $this> */
    public function installments(): HasMany
    {
        return $this->hasMany(EmployeeAdvanceInstallment::class, 'advance_id');
    }

    /** @return HasMany<EmployeeAdvanceRepayment, $this> */
    public function repayments(): HasMany
    {
        return $this->hasMany(EmployeeAdvanceRepayment::class, 'advance_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function issueJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'issue_journal_entry_id');
    }
}
