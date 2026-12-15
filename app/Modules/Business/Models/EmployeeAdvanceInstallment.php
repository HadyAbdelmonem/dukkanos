<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One installment of an advance repayment schedule (F9.7,
 * E9.12). Created at issue from the schedule payload; the sum
 * of the installments equals the advance amount. Repayments
 * mark installments paid oldest-first.
 *
 * @property int $id
 * @property int $business_id
 * @property int $advance_id
 * @property Carbon $due_date
 * @property string $amount
 * @property string $paid_amount The amount already paid
 *                               against this installment; the
 *                               installment is paid when this
 *                               equals the amount.
 * @property string $status
 * @property Carbon|null $paid_at
 */
#[Fillable(['business_id', 'advance_id', 'due_date', 'amount', 'paid_amount', 'status', 'paid_at'])]
final class EmployeeAdvanceInstallment extends Model
{
    use BelongsToBusiness;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PAID,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'due_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<EmployeeAdvance, $this> */
    public function advance(): BelongsTo
    {
        return $this->belongsTo(EmployeeAdvance::class, 'advance_id');
    }
}
