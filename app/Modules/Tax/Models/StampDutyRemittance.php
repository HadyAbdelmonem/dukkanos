<?php

declare(strict_types=1);

namespace App\Modules\Tax\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One monthly stamp duty remittance (F13.3): all pending
 * assessments of one month, paid from one cash account in one
 * journal (Dr stamp duty payable / Cr cash).
 *
 * @property int $id
 * @property int $business_id
 * @property int $cash_account_id
 * @property Carbon $period_start
 * @property string $total_amount
 * @property int|null $journal_entry_id
 * @property int $remitted_by
 * @property Carbon $remitted_at
 */
final class StampDutyRemittance extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'cash_account_id',
        'period_start',
        'total_amount',
        'journal_entry_id',
        'remitted_by',
        'remitted_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'total_amount' => 'decimal:4',
            'remitted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function remitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'remitted_by');
    }
}
