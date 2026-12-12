<?php

declare(strict_types=1);

namespace App\Modules\Hr\Services;

use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeTransaction;
use Carbon\CarbonImmutable;

/**
 * The payslip maths (HR, Dec 2026).
 *
 * The owner's rule: nothing is assumed and nothing is applied on its
 * own. Every amount on a payslip is a number he typed — insurance,
 * tax, absence deduction — and zero means the line simply does not
 * exist. The only figures this class still calculates are the ones that
 * are arithmetic on what he entered:
 *
 *   gross = basic + bonuses − absence deduction + unused leave days
 *   net   = gross − advances − deductions − insurance − tax − days
 *           beyond the monthly leave allowance
 *
 * The leave allowance is the one figure the owner asked to have worked
 * out for him: the employee may be absent N days a month, unused days
 * come back at salary ÷ the days of that month, and days beyond N are
 * taken at the same rate. When the allowance is zero, nothing is
 * worked out and his typed deduction stands alone.
 *
 * The statutory figures (11% on the insurable wage, the Law 7/2024
 * bands, a day at basic ÷ 30) are offered as a hint beside each field
 * through suggested*() and are never written into a payslip by
 * themselves.
 */
final class PayrollCalculator
{
    /**
     * @param  array{absence_days?: float, absence_deduction?: float|null, insurance?: float|null, tax?: float|null}  $entry
     * @return array<string, mixed>
     */
    public function compute(Employee $employee, string $period, array $entry = []): array
    {
        $basic = round((float) $employee->salary, 2);

        [$from, $to] = $this->periodBounds($period);

        $sum = function (string $type) use ($employee, $from, $to): float {
            return round((float) $employee->transactions()
                ->where('type', $type)
                ->where('transaction_date', '>=', $from->toDateString())
                ->where('transaction_date', '<', $to->addDay()->toDateString())
                ->sum('amount'), 2);
        };

        $bonuses = $sum(EmployeeTransaction::TYPE_BONUS);
        $advances = $sum(EmployeeTransaction::TYPE_ADVANCE);
        $deductions = $sum(EmployeeTransaction::TYPE_DEDUCTION);

        $absenceDays = round((float) ($entry['absence_days'] ?? 0), 2);
        $absenceDeduction = round((float) ($entry['absence_deduction'] ?? 0), 2);

        // Insurance and tax come from the owner. When a payslip is first
        // created the employee's own insurance figure is carried over
        // (he typed it on the employee record); tax starts at zero.
        $insurance = round((float) ($entry['insurance'] ?? $employee->insurance_amount ?? 0), 2);
        $tax = round((float) ($entry['tax'] ?? 0), 2);

        // Monthly leave allowance (owner's rule, Dec 2026).
        $daysInMonth = (float) $from->daysInMonth;
        $dayRate = $daysInMonth > 0 ? round($basic / $daysInMonth, 4) : 0.0;
        // Allowed days are earned by attendance, not granted for the
        // whole month: allowed = monthly figure × (attended ÷ days in
        // the month), rounded to whole days.
        $allowanceMonthly = round((float) ($employee->leave_days_per_month ?? 0), 2);
        $attendedDays = (float) AttendanceRecord::query()
            ->where('employee_id', $employee->getKey())
            ->where('status', AttendanceRecord::STATUS_PRESENT)
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<', $to->addDay()->toDateString())
            ->count();
        $allowanceDays = $allowanceMonthly > 0 && $daysInMonth > 0
            ? round($allowanceMonthly * $attendedDays / $daysInMonth)
            : 0.0;
        $allowanceAdjustment = $allowanceDays > 0 || $allowanceMonthly > 0
            ? round(($allowanceDays - $absenceDays) * $dayRate, 2)
            : 0.0;

        $gross = round($basic + $bonuses - $absenceDeduction + max($allowanceAdjustment, 0), 2);

        return [
            'period' => $period,
            'basic' => $basic,
            'bonuses' => $bonuses,
            'advances' => $advances,
            'deductions' => $deductions,
            'absence_days' => $absenceDays,
            'absence_deduction' => $absenceDeduction,
            'allowance_monthly' => $allowanceMonthly,
            'attended_days' => $attendedDays,
            'allowance_days' => $allowanceDays,
            'day_rate' => $dayRate,
            'allowance_adjustment' => $allowanceAdjustment,
            'gross' => $gross,
            'insurance_employee' => $insurance,
            'insurance_employer' => 0,
            'tax' => $tax,
            'net' => round($gross - $advances - $deductions - $insurance - $tax + min($allowanceAdjustment, 0), 2),
        ];
    }

    /** A hint only: what 11% of the insurable wage would come to. */
    public function suggestedInsurance(float $basic): float
    {
        return round($this->insurableWage($basic) * (float) config('hr.insurance.employee_rate'), 2);
    }

    /** A hint only: what the Law 7/2024 bands would come to for this salary. */
    public function suggestedTax(float $basic, ?float $insuranceEmployee = null): float
    {
        $insuranceEmployee ??= $this->suggestedInsurance($basic);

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

    public function insurableWage(float $basic): float
    {
        $min = (float) config('hr.insurance.min_wage');
        $max = (float) config('hr.insurance.max_wage');

        return round(min(max($basic, $min), $max), 2);
    }

    /**
     * One day's pay, shown beside the absence field. With a period it
     * uses that month's own day count, the same base the leave
     * allowance is worked out on, so the screen never shows two
     * different day rates.
     */
    public function dailyWage(float $basic, ?string $period = null): float
    {
        $days = $period !== null
            ? (float) CarbonImmutable::createFromFormat('Y-m', $period)->daysInMonth
            : (float) config('hr.leave.days_per_month');

        return $days > 0 ? round($basic / $days, 2) : 0.0;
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
