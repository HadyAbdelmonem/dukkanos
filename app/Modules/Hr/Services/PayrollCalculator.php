<?php

declare(strict_types=1);

namespace App\Modules\Hr\Services;

use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeTransaction;
use Carbon\CarbonImmutable;

/**
 * The payslip maths (HR, Dec 2026).
 *
 * One place that knows the Egyptian numbers: the social-insurance
 * shares on the insurable wage (Law 148/2019, with the 2026 floor and
 * ceiling), the payroll income tax bands (Law 91/2005 as amended by
 * Law 7/2024) and a day of absence at a 30-day month. Every figure the
 * UI shows comes from here, so the screen and the PDF cannot disagree.
 */
final class PayrollCalculator
{
    /** @return array<string, mixed> */
    public function compute(Employee $employee, string $period, float $absenceDays = 0.0): array
    {
        $basic = round((float) $employee->salary, 2);

        [$from, $to] = $this->periodBounds($period);

        $sum = function (string $type) use ($employee, $from, $to): float {
            return round((float) $employee->transactions()
                ->where('type', $type)
                ->whereBetween('transaction_date', [$from->toDateString(), $to->toDateString()])
                ->sum('amount'), 2);
        };

        $bonuses = $sum(EmployeeTransaction::TYPE_BONUS);
        $advances = $sum(EmployeeTransaction::TYPE_ADVANCE);
        $deductions = $sum(EmployeeTransaction::TYPE_DEDUCTION);

        $absenceDeduction = $this->absenceDeduction($basic, $absenceDays);
        $gross = round($basic + $bonuses - $absenceDeduction, 2);

        $insurance = $this->insurance($basic);
        $tax = $this->monthlyTax($basic, $insurance['employee']);

        return [
            'period' => $period,
            'basic' => $basic,
            'bonuses' => $bonuses,
            'advances' => $advances,
            'deductions' => $deductions,
            'absence_days' => round($absenceDays, 2),
            'absence_deduction' => $absenceDeduction,
            'gross' => $gross,
            'insurance_employee' => $insurance['employee'],
            'insurance_employer' => $insurance['employer'],
            'tax' => $tax,
            'net' => round($gross - $advances - $deductions - $insurance['employee'] - $tax, 2),
        ];
    }

    /** The wage the insurance is actually charged on, inside the legal floor and ceiling. */
    public function insurableWage(float $basic): float
    {
        $min = (float) config('hr.insurance.min_wage');
        $max = (float) config('hr.insurance.max_wage');

        return round(min(max($basic, $min), $max), 2);
    }

    /** @return array{employee: float, employer: float, wage: float} */
    public function insurance(float $basic): array
    {
        $wage = $this->insurableWage($basic);

        return [
            'wage' => $wage,
            'employee' => round($wage * (float) config('hr.insurance.employee_rate'), 2),
            'employer' => round($wage * (float) config('hr.insurance.employer_rate'), 2),
        ];
    }

    /** Monthly payroll tax: the yearly bands applied to the yearly wage, then split by 12. */
    public function monthlyTax(float $basic, ?float $insuranceEmployee = null): float
    {
        $insuranceEmployee ??= $this->insurance($basic)['employee'];

        $annual = max(0.0, ($basic - $insuranceEmployee) * 12 - (float) config('hr.tax.personal_exemption'));

        $remaining = $annual;
        $previousTop = 0.0;
        $tax = 0.0;

        /** @var array<int, array{up_to: float|null, rate: float}> $brackets */
        $brackets = config('hr.tax.brackets');

        foreach ($brackets as $bracket) {
            $top = $bracket['up_to'];
            $width = $top === null ? $remaining : min($remaining, $top - $previousTop);

            if ($width <= 0) {
                if ($top !== null) {
                    $previousTop = $top;
                }

                continue;
            }

            $tax += $width * (float) $bracket['rate'];
            $remaining -= $width;

            if ($top !== null) {
                $previousTop = $top;
            }

            if ($remaining <= 0) {
                break;
            }
        }

        return round($tax / 12, 2);
    }

    public function absenceDeduction(float $basic, float $days): float
    {
        if ($days <= 0) {
            return 0.0;
        }

        $perDay = $basic / (float) config('hr.leave.days_per_month');

        return round($perDay * $days, 2);
    }

    public function dailyWage(float $basic): float
    {
        return round($basic / (float) config('hr.leave.days_per_month'), 2);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function periodBounds(string $period): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m', $period)->startOfMonth();

        return [$start, $start->endOfMonth()];
    }

    /**
     * "2026-12" as "ديسمبر 2026". Written out by hand so the label never
     * depends on the intl extension, and so a month name never lands in
     * a sentence as a bare ISO key that bidi would reorder.
     */
    public function periodLabel(string $period, string $locale = 'ar'): string
    {
        [$start] = $this->periodBounds($period);

        $months = $locale === 'ar'
            ? ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر']
            : ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

        return $months[$start->month - 1].' '.$start->year;
    }
}
