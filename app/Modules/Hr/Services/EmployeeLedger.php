<?php

declare(strict_types=1);

namespace App\Modules\Hr\Services;

use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeTransaction;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Employee money maths (HR, Dec 2026).
 *
 * The shop owes the employee a salary for every month from the hire
 * month up to the current month — never past the end-of-service
 * month — plus any bonuses (including unused-leave allowance paid
 * back at payroll close). Everything the employee has taken —
 * advances, deductions, salary payments and the insurance and tax a
 * closed payroll run withheld — reduces that. The difference is the
 * standing: positive means the shop still owes him, negative means he
 * has taken more than he earned so far (a carry the next month
 * absorbs).
 *
 * The accrual is by calendar month, not by a payroll run: the month
 * view shows what is *calculated* rather than what has been *posted*.
 * This is the one judgement call in the feature and it is stated in
 * the UI. Weekly/daily salaries accrue at their monthly equivalent.
 *
 * Aggregation happens in SQL (grouped sums), never by loading every
 * movement into memory; money is BigDecimal until the float shape
 * the screens already consume.
 */
final class EmployeeLedger
{
    public function __construct(private readonly PayrollCalculator $calculator) {}

    /**
     * @param  array{advance: float, deduction: float, bonus: float, payment: float, insurance: float, tax: float}|null  $totals  pass precomputed totals to avoid a second query
     * @return array{accrued: float, taken: float, balance: float, months: int}
     */
    public function standing(Employee $employee, ?array $totals = null): array
    {
        $months = $this->accruedMonths($employee);
        $salary = $this->calculator->monthlyEquivalent($employee);

        $totals ??= $this->totals($employee);
        $accrued = $salary->multipliedBy($months)->plus(self::dec($totals['bonus']));
        $taken = self::dec($totals['advance'])->plus(self::dec($totals['deduction']))
            ->plus(self::dec($totals['payment']))->plus(self::dec($totals['insurance']))
            ->plus(self::dec($totals['tax']));

        return [
            'accrued' => self::money($accrued),
            'taken' => self::money($taken),
            'balance' => self::money($accrued->minus($taken)),
            'months' => $months,
        ];
    }

    /** @return array{advance: float, deduction: float, bonus: float, payment: float, insurance: float, tax: float} */
    public function totals(Employee $employee): array
    {
        return $this->totalsFor([(int) $employee->getKey()])[(int) $employee->getKey()];
    }

    /**
     * Totals for many employees in one grouped query (the index page
     * used to run one query per row).
     *
     * @param  list<int>  $employeeIds
     * @return array<int, array{advance: float, deduction: float, bonus: float, payment: float, insurance: float, tax: float}>
     */
    public function totalsFor(array $employeeIds): array
    {
        $empty = [
            'advance' => 0.0, 'deduction' => 0.0, 'bonus' => 0.0,
            'payment' => 0.0, 'insurance' => 0.0, 'tax' => 0.0,
        ];
        $result = array_fill_keys($employeeIds, $empty);

        if ($employeeIds === []) {
            return $result;
        }

        $rows = EmployeeTransaction::query()
            ->whereIn('employee_id', $employeeIds)
            ->selectRaw('employee_id, type, SUM(amount) as total')
            ->groupBy('employee_id', 'type')
            ->get();

        foreach ($rows as $row) {
            $result[(int) $row->employee_id][(string) $row->type] = self::money(BigDecimal::of((string) $row->getAttribute('total')));
        }

        return $result;
    }

    public function accruedMonths(Employee $employee): int
    {
        if ($employee->hire_date === null) {
            return 0;
        }

        $hire = CarbonImmutable::parse($employee->hire_date)->startOfMonth();
        $now = CarbonImmutable::now()->startOfMonth();
        // Accrual stops at the end-of-service month.
        $last = $employee->end_date !== null
            ? CarbonImmutable::parse($employee->end_date)->startOfMonth()
            : $now;
        $until = $last->lessThan($now) ? $last : $now;

        if ($hire->greaterThan($until)) {
            return 0;
        }

        return (int) $hire->diffInMonths($until) + 1;
    }

    /**
     * One row per month that has any activity, newest first: what he
     * earned that month, what he took, and what is left of it. Two
     * aggregate queries regardless of history length.
     *
     * @return Collection<int, array{period: string, salary: float, bonus: float, advance: float, deduction: float, payment: float, insurance: float, tax: float, taken: float, remaining: float}>
     */
    public function months(Employee $employee, int $limit = 12): Collection
    {
        $periods = $employee->transactions()
            ->selectRaw('substr(transaction_date, 1, 7) as period')
            ->groupBy('period')
            ->orderByDesc('period')
            ->limit($limit)
            ->pluck('period')
            ->map(fn ($period): string => (string) $period)
            ->all();

        if ($periods === []) {
            return collect();
        }

        $rows = $employee->transactions()
            ->whereRaw('substr(transaction_date, 1, 7) IN ('.implode(',', array_fill(0, count($periods), '?')).')', $periods)
            ->selectRaw('substr(transaction_date, 1, 7) as period, type, SUM(amount) as total')
            ->groupBy('period', 'type')
            ->get();

        $byPeriod = [];
        foreach ($rows as $row) {
            $byPeriod[(string) $row->period][(string) $row->type] = BigDecimal::of((string) $row->getAttribute('total'));
        }

        return collect($periods)->map(function (string $period) use ($employee, $byPeriod): array {
            $daysInMonth = CarbonImmutable::createFromFormat('Y-m-d', $period.'-01')->daysInMonth;
            $salary = $this->calculator->monthlyEquivalent($employee, $daysInMonth);
            $get = fn (string $type): BigDecimal => $byPeriod[$period][$type] ?? BigDecimal::zero();

            $bonus = $get(EmployeeTransaction::TYPE_BONUS);
            $taken = $get(EmployeeTransaction::TYPE_ADVANCE)
                ->plus($get(EmployeeTransaction::TYPE_DEDUCTION))
                ->plus($get(EmployeeTransaction::TYPE_PAYMENT))
                ->plus($get(EmployeeTransaction::TYPE_INSURANCE))
                ->plus($get(EmployeeTransaction::TYPE_TAX));

            return [
                'period' => $period,
                'salary' => self::money($salary),
                'bonus' => self::money($bonus),
                'advance' => self::money($get(EmployeeTransaction::TYPE_ADVANCE)),
                'deduction' => self::money($get(EmployeeTransaction::TYPE_DEDUCTION)),
                'payment' => self::money($get(EmployeeTransaction::TYPE_PAYMENT)),
                'insurance' => self::money($get(EmployeeTransaction::TYPE_INSURANCE)),
                'tax' => self::money($get(EmployeeTransaction::TYPE_TAX)),
                'taken' => self::money($taken),
                'remaining' => self::money($salary->plus($bonus)->minus($taken)),
            ];
        })->values();
    }

    private static function dec(float $value): BigDecimal
    {
        return BigDecimal::of(number_format($value, 4, '.', ''));
    }

    private static function money(BigDecimal $value): float
    {
        return (float) (string) $value->toScale(2, RoundingMode::HalfUp);
    }
}
