<?php

declare(strict_types=1);

namespace App\Modules\Hr\Services;

use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Employee money maths (HR, Dec 2026).
 *
 * The shop owes the employee a salary for every month from the hire
 * month up to the current month, plus any bonuses. Everything the
 * employee has taken — advances, deductions, salary payments and the
 * insurance and tax a closed payroll run withheld — reduces that. The
 * difference is the standing: positive means the shop still owes him,
 * negative means he has taken more than he earned so far (a carry the
 * next month absorbs).
 *
 * The accrual is by calendar month, not by a payroll run: the month
 * view shows what is *calculated* rather than what has been *posted*.
 * This is the one judgement call in the feature and it is stated in
 * the UI.
 */
final class EmployeeLedger
{
    /** @return array{accrued: float, taken: float, balance: float, months: int} */
    public function standing(Employee $employee): array
    {
        $months = $this->accruedMonths($employee);
        $salary = (float) $employee->salary;

        $totals = $this->totals($employee);
        $accrued = $salary * $months + $totals['bonus'];
        $taken = $totals['advance'] + $totals['deduction'] + $totals['payment']
            + $totals['insurance'] + $totals['tax'];

        return [
            'accrued' => round($accrued, 2),
            'taken' => round($taken, 2),
            'balance' => round($accrued - $taken, 2),
            'months' => $months,
        ];
    }

    /** @return array{advance: float, deduction: float, bonus: float, payment: float, insurance: float, tax: float} */
    public function totals(Employee $employee): array
    {
        $rows = $employee->transactions()
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return [
            'advance' => round((float) ($rows[EmployeeTransaction::TYPE_ADVANCE] ?? 0), 2),
            'deduction' => round((float) ($rows[EmployeeTransaction::TYPE_DEDUCTION] ?? 0), 2),
            'bonus' => round((float) ($rows[EmployeeTransaction::TYPE_BONUS] ?? 0), 2),
            'payment' => round((float) ($rows[EmployeeTransaction::TYPE_PAYMENT] ?? 0), 2),
            'insurance' => round((float) ($rows[EmployeeTransaction::TYPE_INSURANCE] ?? 0), 2),
            'tax' => round((float) ($rows[EmployeeTransaction::TYPE_TAX] ?? 0), 2),
        ];
    }

    public function accruedMonths(Employee $employee): int
    {
        if ($employee->hire_date === null) {
            return 0;
        }

        $hire = CarbonImmutable::parse($employee->hire_date)->startOfMonth();
        $now = CarbonImmutable::now()->startOfMonth();

        if ($hire->greaterThan($now)) {
            return 0;
        }

        return (int) $hire->diffInMonths($now) + 1;
    }

    /**
     * One row per month that has any activity, newest first: what he
     * earned that month, what he took, and what is left of it.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function months(Employee $employee, int $limit = 12): Collection
    {
        $salary = (float) $employee->salary;

        return $employee->transactions()
            ->orderByDesc('transaction_date')
            ->get()
            ->groupBy(fn (EmployeeTransaction $row): string => $row->transaction_date->format('Y-m'))
            ->map(function (Collection $rows, string $period) use ($salary): array {
                $sum = fn (string $type): float => round((float) $rows->where('type', $type)->sum('amount'), 2);

                $bonus = $sum(EmployeeTransaction::TYPE_BONUS);
                $taken = $sum(EmployeeTransaction::TYPE_ADVANCE)
                    + $sum(EmployeeTransaction::TYPE_DEDUCTION)
                    + $sum(EmployeeTransaction::TYPE_PAYMENT)
                    + $sum(EmployeeTransaction::TYPE_INSURANCE)
                    + $sum(EmployeeTransaction::TYPE_TAX);

                return [
                    'period' => $period,
                    'salary' => round($salary, 2),
                    'bonus' => $bonus,
                    'advance' => $sum(EmployeeTransaction::TYPE_ADVANCE),
                    'deduction' => $sum(EmployeeTransaction::TYPE_DEDUCTION),
                    'payment' => $sum(EmployeeTransaction::TYPE_PAYMENT),
                    'insurance' => $sum(EmployeeTransaction::TYPE_INSURANCE),
                    'tax' => $sum(EmployeeTransaction::TYPE_TAX),
                    'taken' => $taken,
                    'remaining' => round($salary + $bonus - $taken, 2),
                ];
            })
            ->sortKeysDesc()
            ->take($limit)
            ->values();
    }
}
