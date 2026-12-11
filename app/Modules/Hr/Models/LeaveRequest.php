<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A leave request (HR, Dec 2026). Annual leave draws from the yearly
 * balance the Labor Law gives; unpaid and sick leave are recorded but
 * do not touch the annual balance.
 */
final class LeaveRequest extends Model
{
    public const TYPE_ANNUAL = 'annual';

    public const TYPE_UNPAID = 'unpaid';

    public const TYPE_SICK = 'sick';

    public const TYPES = [self::TYPE_ANNUAL, self::TYPE_UNPAID, self::TYPE_SICK];

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'business_id',
        'employee_id',
        'type',
        'start_date',
        'end_date',
        'days',
        'status',
        'reason',
        'decided_by',
        'decided_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'days' => 'decimal:2',
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
