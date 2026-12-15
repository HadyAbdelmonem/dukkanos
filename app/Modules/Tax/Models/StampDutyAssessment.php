<?php

declare(strict_types=1);

namespace App\Modules\Tax\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One stamp duty assessment (F13.3): the duty assessed on one
 * document under one rule, with its journal and its lifecycle
 * (pending → remitted, or reversed when the document is
 * cancelled). The base is the document's gross total (the
 * stamp duty is on the document value, VAT included).
 *
 * @property int $id
 * @property int $business_id
 * @property string $document_type
 * @property int|null $document_id
 * @property string|null $reference
 * @property int|null $rule_id
 * @property string $base_amount
 * @property string $duty_amount
 * @property string $status
 * @property Carbon $period_start
 * @property int|null $journal_entry_id
 * @property Carbon|null $remitted_at
 */
final class StampDutyAssessment extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_REMITTED = 'remitted';

    public const STATUS_REVERSED = 'reversed';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_REMITTED,
        self::STATUS_REVERSED,
    ];

    /** @var list<string> */
    protected $fillable = [
        'business_id',
        'document_type',
        'document_id',
        'reference',
        'rule_id',
        'base_amount',
        'duty_amount',
        'status',
        'period_start',
        'journal_entry_id',
        'remitted_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'base_amount' => 'decimal:4',
            'duty_amount' => 'decimal:4',
            'period_start' => 'date',
            'remitted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<StampDutyRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(StampDutyRule::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
