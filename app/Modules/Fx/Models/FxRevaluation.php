<?php

declare(strict_types=1);

namespace App\Modules\Fx\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A period-end FX revaluation run (F14.3): one record per business,
 * date and currency. The run is idempotent — re-running the same
 * date returns the existing records — and reversing, with the
 * reversal journal posted the day after the revaluation date.
 *
 * @property int $id
 * @property int $business_id
 * @property CarbonImmutable $revalued_at
 * @property string $currency
 * @property string $rate
 * @property string $status
 * @property int|null $journal_entry_id
 * @property int|null $reversal_journal_entry_id
 * @property CarbonImmutable|null $reversed_at
 * @property int|null $created_by
 */
final class FxRevaluation extends Model
{
    public const STATUS_POSTED = 'posted';

    public const STATUS_REVERSED = 'reversed';

    protected $table = 'fx_revaluations';

    protected $fillable = [
        'business_id',
        'revalued_at',
        'currency',
        'rate',
        'status',
        'journal_entry_id',
        'reversal_journal_entry_id',
        'reversed_at',
        'created_by',
    ];

    protected $casts = [
        'revalued_at' => 'immutable_date',
        'rate' => 'decimal:8',
        'reversed_at' => 'immutable_date',
    ];

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function reversalJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_journal_entry_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
