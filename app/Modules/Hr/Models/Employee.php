<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Employee (HR, Dec 2026). Personal data, position, hire date and the
 * current monthly salary; every advance, deduction, bonus and salary
 * payment lives in employee_transactions.
 */
/**
 * @property int $id
 * @property int $business_id
 * @property string $code
 * @property string $name
 * @property string|null $phone
 * @property string|null $national_id
 * @property string|null $address
 * @property string|null $job_title
 * @property CarbonImmutable|null $hire_date
 * @property CarbonImmutable|null $end_date
 * @property string $salary
 * @property string $insurance_amount
 * @property string $leave_days_per_year
 * @property string $leave_days_per_month
 * @property string $salary_cycle
 * @property string $status
 * @property string|null $termination_reason
 * @property bool $gratuity_eligible
 * @property string|null $notes
 */
final class Employee extends Model
{
    use SoftDeletes;

    public const CYCLE_MONTHLY = 'monthly';

    public const CYCLE_WEEKLY = 'weekly';

    public const CYCLE_DAILY = 'daily';

    public const CYCLES = [self::CYCLE_MONTHLY, self::CYCLE_WEEKLY, self::CYCLE_DAILY];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'business_id',
        'code',
        'name',
        'phone',
        'national_id',
        'address',
        'job_title',
        'hire_date',
        'end_date',
        'salary',
        'insurance_amount',
        'leave_days_per_year',
        'leave_days_per_month',
        'salary_cycle',
        'status',
        'termination_reason',
        'gratuity_eligible',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'end_date' => 'date',
            'salary' => 'decimal:4',
            'insurance_amount' => 'decimal:4',
            'leave_days_per_year' => 'decimal:2',
            'leave_days_per_month' => 'decimal:2',
            'gratuity_eligible' => 'boolean',
        ];
    }

    /** @return HasMany<EmployeeTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(EmployeeTransaction::class);
    }

    /** @return HasMany<LeaveRequest, $this> */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /** @return HasMany<Payslip, $this> */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class)->orderByDesc('period');
    }
}
