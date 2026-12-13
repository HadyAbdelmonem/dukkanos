<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One movement on an employee's account. `advance`, `deduction`,
 * `payment`, `insurance` and `tax` all reduce what the shop still owes
 * the employee; `bonus` increases it.
 *
 * `insurance` and `tax` are written by a closed payroll run, so the
 * statement shows the two amounts the state takes next to the cash the
 * employee actually received.
 */
/**
 * @property int $id
 * @property int $business_id
 * @property int $employee_id
 * @property string $type
 * @property CarbonImmutable $transaction_date
 * @property string $amount
 * @property string|null $period
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $payroll_run_id
 */
final class EmployeeTransaction extends Model
{
    public const TYPE_ADVANCE = 'advance';

    public const TYPE_DEDUCTION = 'deduction';

    public const TYPE_BONUS = 'bonus';

    public const TYPE_PAYMENT = 'payment';

    public const TYPE_INSURANCE = 'insurance';

    public const TYPE_TAX = 'tax';

    public const TYPES = [
        self::TYPE_ADVANCE,
        self::TYPE_DEDUCTION,
        self::TYPE_BONUS,
        self::TYPE_PAYMENT,
        self::TYPE_INSURANCE,
        self::TYPE_TAX,
    ];

    /** Types a person enters by hand; the payroll run owns the other two. */
    public const MANUAL_TYPES = [
        self::TYPE_ADVANCE,
        self::TYPE_DEDUCTION,
        self::TYPE_BONUS,
        self::TYPE_PAYMENT,
    ];

    protected $fillable = [
        'business_id',
        'employee_id',
        'type',
        'transaction_date',
        'amount',
        'period',
        'notes',
        'created_by',
        'payroll_run_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'amount' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<PayrollRun, $this> */
    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }
}
