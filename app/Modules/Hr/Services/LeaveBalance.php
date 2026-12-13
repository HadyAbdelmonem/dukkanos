<?php

declare(strict_types=1);

namespace App\Modules\Hr\Services;

use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveRequest;
use Carbon\CarbonImmutable;

/**
 * Leave balances (HR, Dec 2026).
 *
 * The owner's rule: the yearly allowance is a number he enters per
 * employee, never derived. Labor Law 14/2025 (article 124: 15 days in
 * the first year, 21 from the second, 30 after ten) is only shown
 * beside the field as a reference, through suggestedDays().
 */
final class LeaveBalance
{
    public function entitlement(Employee $employee, ?int $year = null): float
    {
        return round((float) ($employee->leave_days_per_year ?? 0), 2);
    }

    /** A hint only: the days the Labor Law would give at this service length. */
    public function suggestedDays(Employee $employee, ?int $year = null): int
    {
        $years = $this->completedYears($employee, $year);

        if ($years >= 10) {
            return (int) config('hr.leave.after_ten_years');
        }

        if ($years >= 1) {
            return (int) config('hr.leave.from_second_year');
        }

        return (int) config('hr.leave.first_year');
    }

    /** Full years of service completed by the end of the given year. */
    public function completedYears(Employee $employee, ?int $year = null): int
    {
        if ($employee->hire_date === null) {
            return 0;
        }

        $year ??= (int) CarbonImmutable::now()->year;
        $hire = CarbonImmutable::parse($employee->hire_date);
        $endOfYear = CarbonImmutable::create($year, 12, 31);

        if ($hire->greaterThan($endOfYear)) {
            return 0;
        }

        return (int) $hire->diffInYears($endOfYear);
    }

    /**
     * @return array{entitlement: float, used: float, pending: float, remaining: float, years: int}
     */
    public function summary(Employee $employee, ?int $year = null): array
    {
        return $this->summariesFor([$employee], $year)[(int) $employee->getKey()];
    }

    /**
     * Summaries for many employees in one grouped query — the leaves
     * page used to run one query per employee.
     *
     * @param  iterable<Employee>  $employees
     * @return array<int, array{entitlement: float, used: float, pending: float, remaining: float, years: int}>
     */
    public function summariesFor(iterable $employees, ?int $year = null): array
    {
        $year ??= (int) CarbonImmutable::now()->year;
        $employees = collect($employees);
        $ids = $employees->map(fn (Employee $employee): int => (int) $employee->getKey())->all();

        $used = [];
        $pending = [];
        if ($ids !== []) {
            $rows = LeaveRequest::query()
                ->whereIn('employee_id', $ids)
                ->whereYear('start_date', $year)
                ->where('type', LeaveRequest::TYPE_ANNUAL)
                ->whereIn('status', [LeaveRequest::STATUS_APPROVED, LeaveRequest::STATUS_PENDING])
                ->selectRaw('employee_id, status, SUM(days) as total')
                ->groupBy('employee_id', 'status')
                ->get();

            foreach ($rows as $row) {
                if ($row->status === LeaveRequest::STATUS_APPROVED) {
                    $used[(int) $row->employee_id] = round((float) $row->getAttribute('total'), 2);
                } else {
                    $pending[(int) $row->employee_id] = round((float) $row->getAttribute('total'), 2);
                }
            }
        }

        $result = [];
        foreach ($employees as $employee) {
            $id = (int) $employee->getKey();
            $entitlement = $this->entitlement($employee, $year);
            $result[$id] = [
                'entitlement' => $entitlement,
                'used' => $used[$id] ?? 0.0,
                'pending' => $pending[$id] ?? 0.0,
                'remaining' => round($entitlement - ($used[$id] ?? 0.0) - ($pending[$id] ?? 0.0), 2),
                'years' => $this->completedYears($employee, $year),
            ];
        }

        return $result;
    }

    public function daysBetween(string $from, string $to): float
    {
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);

        if ($end->lessThan($start)) {
            return 0.0;
        }

        return (float) ($start->diffInDays($end) + 1);
    }
}
