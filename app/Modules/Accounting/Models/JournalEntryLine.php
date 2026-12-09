<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a journal entry (F4.4). Exactly
 * one of `debit` / `credit` is greater than
 * zero; the other is zero. Base amounts are the
 * line amounts × the entry's exchange rate,
 * rounded half-up to 4 decimals.
 *
 * @property int $id
 * @property int $journal_entry_id
 * @property int $gl_account_id
 * @property int|null $party_id
 * @property string|null $party_type
 * @property string $debit
 * @property string $credit
 * @property string $currency
 * @property string $base_debit
 * @property string $base_credit
 * @property string|null $description
 */
#[Fillable(['journal_entry_id', 'gl_account_id', 'party_id', 'party_type', 'debit', 'credit', 'currency', 'base_debit', 'base_credit', 'description'])]
final class JournalEntryLine extends Model
{
    protected $casts = [
        'debit' => 'decimal:4',
        'credit' => 'decimal:4',
        'base_debit' => 'decimal:4',
        'base_credit' => 'decimal:4',
    ];

    /** @return BelongsTo<JournalEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** @return BelongsTo<ChartOfAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }
}
