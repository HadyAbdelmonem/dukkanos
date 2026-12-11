<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One movement on an employee's account. `advance` and `deduction` and
 * `payment` all reduce what the shop still owes the employee; `bonus`
 * increases it.
 */
final class EmployeeTransaction extends Model
{
    public const TYPE_ADVANCE = 'advance';

    public const TYPE_DEDUCTION = 'deduction';

    public const TYPE_BONUS = 'bonus';

    public const TYPE_PAYMENT = 'payment';

    public const TYPES = [self::TYPE_ADVANCE, self::TYPE_DEDUCTION, self::TYPE_BONUS, self::TYPE_PAYMENT];

    protected $fillable = [
        'business_id',
        'employee_id',
        'type',
        'transaction_date',
        'amount',
        'period',
        'notes',
        'created_by',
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
}
