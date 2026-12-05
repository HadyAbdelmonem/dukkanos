<?php

declare(strict_types=1);

namespace App\Modules\Installments\Models;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One installment of a plan (F15.1): the due date, the
 * amount, the assessed late fee (fee_amount) less the waived
 * part (waived_fee_amount), and the status. The paid amount
 * is NOT stored here — it is the Σ active payment allocations
 * on this row (the allocatable document), so the ledger can
 * never drift from the payments.
 *
 * @property int $id
 * @property int $installment_plan_id
 * @property int $number
 * @property CarbonImmutable $due_date
 * @property string $amount
 * @property string $fee_amount
 * @property string $waived_fee_amount
 * @property int|null $fee_journal_entry_id
 * @property string $status
 * @property CarbonImmutable|null $paid_at
 */
final class InstallmentRow extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_DUE = 'due';

    public const STATUS_OVERDUE = 'overdue';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_PAID = 'paid';

    public const STATUS_RESTRUCTURED = 'restructured';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    protected $fillable = [
        'installment_plan_id',
        'number',
        'due_date',
        'amount',
        'fee_amount',
        'waived_fee_amount',
        'fee_journal_entry_id',
        'status',
        'paid_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'fee_amount' => 'decimal:4',
            'waived_fee_amount' => 'decimal:4',
            'due_date' => 'immutable_date',
            'paid_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<InstallmentPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class, 'installment_plan_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [
            self::STATUS_PENDING,
            self::STATUS_DUE,
            self::STATUS_OVERDUE,
            self::STATUS_PARTIAL,
        ], true);
    }

    /** The fee still owed on this row (assessed − waived). */
    public function feeOutstanding(): BigDecimal
    {
        return BigDecimal::of((string) $this->fee_amount)
            ->minus(BigDecimal::of((string) $this->waived_fee_amount));
    }
}
