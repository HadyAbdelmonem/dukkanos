<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One manual cash repayment of an advance (F9.7, E9.12). The
 * row IS the posting: the journal (Dr cash / Cr employee
 * receivables 1422) lands in the same transaction as the row.
 *
 * @property int $id
 * @property int $business_id
 * @property int $advance_id
 * @property int $cash_account_id
 * @property string $amount
 * @property Carbon $repaid_at
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $journal_entry_id
 */
#[Fillable(['business_id', 'advance_id', 'cash_account_id', 'amount', 'repaid_at', 'notes', 'created_by', 'journal_entry_id'])]
final class EmployeeAdvanceRepayment extends Model
{
    use BelongsToBusiness;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'repaid_at' => 'date',
        ];
    }

    /** @return BelongsTo<EmployeeAdvance, $this> */
    public function advance(): BelongsTo
    {
        return $this->belongsTo(EmployeeAdvance::class, 'advance_id');
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
