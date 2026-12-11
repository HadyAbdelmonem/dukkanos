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
    public function entitlement(Employee $employee, ?int $year = null): int
    {
        return (int) ($employee->leave_days_per_year ?? 0);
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
     * @return array{entitlement: int, used: float, pending: float, remaining: float, years: int}
     */
    public function summary(Employee $employee, ?int $year = null): array
    {
        $year ??= (int) CarbonImmutable::now()->year;

        $rows = $employee->leaveRequests()
            ->whereYear('start_date', $year)
            ->where('type', LeaveRequest::TYPE_ANNUAL)
            ->get();

        $used = round((float) $rows->where('status', LeaveRequest::STATUS_APPROVED)->sum('days'), 2);
        $pending = round((float) $rows->where('status', LeaveRequest::STATUS_PENDING)->sum('days'), 2);
        $entitlement = $this->entitlement($employee, $year);

        return [
            'entitlement' => $entitlement,
            'used' => $used,
            'pending' => $pending,
            'remaining' => round($entitlement - $used - $pending, 2),
            'years' => $this->completedYears($employee, $year),
        ];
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
