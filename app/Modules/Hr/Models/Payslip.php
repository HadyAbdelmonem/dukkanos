<?php

declare(strict_types=1);

namespace App\Modules\Hr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One employee's pay for one month (HR, Dec 2026).
 *
 * gross  = basic + bonuses − absence deduction + unused leave allowance
 * net    = gross − advances − deductions − insurance (employee share) − tax
 *          − leave days beyond the monthly allowance
 *
 * The employer's insurance share is shown for the owner's cost picture
 * but never comes out of the employee's pay.
 */
/**
 * @property int $id
 * @property int $business_id
 * @property int $payroll_run_id
 * @property int $employee_id
 * @property string $period
 * @property string $basic
 * @property string $bonuses
 * @property string $advances
 * @property string $deductions
 * @property string $absence_days
 * @property string $absence_deduction
 * @property string $allowance_monthly
 * @property string $attended_days
 * @property string $allowance_days
 * @property string $day_rate
 * @property string $allowance_adjustment
 * @property string $gross
 * @property string $insurance_employee
 * @property string $insurance_employer
 * @property bool $insurance_from_employee
 * @property string $tax
 * @property string $net
 * @property string|null $notes
 */
final class Payslip extends Model
{
    protected $fillable = [
        'business_id',
        'payroll_run_id',
        'employee_id',
        'period',
        'basic',
        'bonuses',
        'advances',
        'deductions',
        'absence_days',
        'absence_deduction',
        'allowance_monthly',
        'attended_days',
        'allowance_days',
        'day_rate',
        'allowance_adjustment',
        'gross',
        'insurance_employee',
        'insurance_employer',
        'tax',
        'net',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'basic' => 'decimal:4',
            'bonuses' => 'decimal:4',
            'advances' => 'decimal:4',
            'deductions' => 'decimal:4',
            'absence_days' => 'decimal:2',
            'absence_deduction' => 'decimal:4',
            'allowance_monthly' => 'decimal:2',
            'attended_days' => 'decimal:2',
            'allowance_days' => 'decimal:2',
            'day_rate' => 'decimal:4',
            'allowance_adjustment' => 'decimal:4',
            'gross' => 'decimal:4',
            'insurance_employee' => 'decimal:4',
            'insurance_employer' => 'decimal:4',
            'tax' => 'decimal:4',
            'net' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<PayrollRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
