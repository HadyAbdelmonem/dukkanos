<?php

declare(strict_types=1);

namespace App\Modules\Hr\Services;

use App\Modules\Hr\Models\Employee;
use Carbon\CarbonImmutable;

/**
 * End-of-service settlement (HR, Dec 2026).
 *
 * What the shop owes when an employee leaves: whatever the statement
 * still holds, the pay for leave days he did not take, and — only when
 * the owner says the case qualifies — a gratuity at half a month per
 * year for the first five years and a full month per year after that.
 *
 * The gratuity is a switch, not an automatic rule: under the Labor Law
 * the gratuity covers named cases (for example work after 60 for
 * someone with no old-age insurance), while an insured employee's
 * leaving money is the insurance the shop already paid for him.
 */
final class EndOfService
{
    public function __construct(
        private readonly PayrollCalculator $payroll,
    ) {}

    /** Gratuity in money for the years of service, at the last salary. */
    public function gratuity(Employee $employee): float
    {
        $years = $this->serviceYears($employee);
        $salary = (float) (string) $this->payroll->monthlyEquivalent($employee);

        $first = min($years, (float) config('hr.end_of_service.first_years'));
        $after = max(0.0, $years - $first);

        $months = $first * (float) config('hr.end_of_service.months_per_year_first_five')
            + $after * (float) config('hr.end_of_service.months_per_year_after');

        return round($months * $salary, 2);
    }

    public function serviceYears(Employee $employee): float
    {
        if ($employee->hire_date === null) {
            return 0.0;
        }

        $hire = CarbonImmutable::parse($employee->hire_date);
        $end = $employee->end_date !== null
            ? CarbonImmutable::parse($employee->end_date)
            : CarbonImmutable::now();

        if ($end->lessThan($hire)) {
            return 0.0;
        }

        return round($hire->diffInDays($end) / 365.2425, 2);
    }

    /**
     * @param  array{accrued: float, taken: float, balance: float, months: int}  $standing
     * @param  array{entitlement: float, used: float, pending: float, remaining: float, years: int}  $leave
     * @return array<string, float|int|bool>
     */
    public function settlement(Employee $employee, array $standing, array $leave): array
    {
        $dailyWage = $this->payroll->dailyWage((float) (string) $this->payroll->monthlyEquivalent($employee));
        $leaveDays = max(0.0, (float) $leave['remaining']);
        $leavePay = round($dailyWage * $leaveDays, 2);

        $eligible = (bool) $employee->gratuity_eligible;
        $gratuity = $eligible ? $this->gratuity($employee) : 0.0;

        return [
            'service_years' => $this->serviceYears($employee),
            'balance' => round((float) $standing['balance'], 2),
            'leave_days' => $leaveDays,
            'daily_wage' => $dailyWage,
            'leave_pay' => $leavePay,
            'gratuity_eligible' => $eligible,
            'gratuity' => $gratuity,
            'total' => round((float) $standing['balance'] + $leavePay + $gratuity, 2),
        ];
    }
}
