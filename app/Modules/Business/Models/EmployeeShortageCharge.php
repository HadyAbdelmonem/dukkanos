<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A stock-count shortage charged to an employee (F9.7, E9.12):
 * an approved move of a count loss onto the employee (Dr
 * employee receivables 1422 / Cr inventory adjustments 5300).
 * One charge per count line (unique) — the loss stays with the
 * business unless an approver moves it. A cash-session shortage
 * needs no row here: F9.2 already posts it, and the statement
 * derives it from the session holder.
 *
 * @property int $id
 * @property int $business_id
 * @property int $employee_id
 * @property int $stock_count_id
 * @property int $stock_count_line_id
 * @property string $amount
 * @property string $reason
 * @property int|null $approver_id
 * @property int|null $journal_entry_id
 * @property Carbon $charged_at
 * @property int|null $created_by
 */
#[Fillable(['business_id', 'employee_id', 'stock_count_id', 'stock_count_line_id', 'amount', 'reason', 'approver_id', 'journal_entry_id', 'charged_at', 'created_by'])]
final class EmployeeShortageCharge extends Model
{
    use BelongsToBusiness;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'charged_at' => 'date',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    /** @return BelongsTo<StockCount, $this> */
    public function count(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    /** @return BelongsTo<StockCountLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(StockCountLine::class, 'stock_count_line_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
