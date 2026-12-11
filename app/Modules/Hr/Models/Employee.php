<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Employee (HR, Dec 2026). Personal data, position, hire date and the
 * current monthly salary; every advance, deduction, bonus and salary
 * payment lives in employee_transactions.
 */
final class Employee extends Model
{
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
            'leave_days_per_year' => 'integer',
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
