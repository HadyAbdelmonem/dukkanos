<?php

declare(strict_types=1);

namespace App\Modules\Hr\Services;

use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeTransaction;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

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
 * Basic pay respects the salary cycle and the service window:
 * monthly is the salary as typed, weekly is salary × 52 ÷ 12, daily
 * is salary × days in that month; a hire or end-of-service date
 * inside the month prorates by employed days ÷ days in month, and a
 * period entirely outside the service window earns zero.
 *
 * All money maths is BigDecimal (scale 4 stored, half-up), like the
 * rest of the system; floats survive only in the suggested*() hints,
 * which are display-only and never persisted.
 *
 * The statutory figures (11% on the insurable wage, the Law 7/2024
 * bands, a day at basic ÷ 30) are offered as a hint beside each field
 * through suggested*() and are never written into a payslip by
 * themselves.
 */
final class PayrollCalculator
{
    /**
     * @param  array{absence_days?: float|string, absence_deduction?: float|string|null, insurance?: float|string|null, tax?: float|string|null}  $entry
     * @return array<string, mixed> money values as decimal strings
     */
    public function compute(Employee $employee, string $period, array $entry = []): array
    {
        [$from, $to] = $this->periodBounds($period);
        $basic = $this->basicForPeriod($employee, $from, $to);

        $sum = function (string $type) use ($employee, $from, $to): BigDecimal {
            $total = $employee->transactions()
                ->where('type', $type)
                ->where('transaction_date', '>=', $from->toDateString())
                ->where('transaction_date', '<', $to->addDay()->toDateString())
                ->sum('amount');

            return BigDecimal::of((string) $total)->toScale(2, RoundingMode::HalfUp);
        };

        $bonuses = $sum(EmployeeTransaction::TYPE_BONUS);
        $advances = $sum(EmployeeTransaction::TYPE_ADVANCE);
        $deductions = $sum(EmployeeTransaction::TYPE_DEDUCTION);

        $absenceDays = self::dec($entry['absence_days'] ?? 0)->toScale(2, RoundingMode::HalfUp);
        $absenceDeduction = self::dec($entry['absence_deduction'] ?? 0)->toScale(2, RoundingMode::HalfUp);

        // Insurance and tax come from the owner. When a payslip is first
        // created the employee's own insurance figure is carried over
        // (he typed it on the employee record); tax starts at zero.
        $insurance = self::dec($entry['insurance'] ?? $employee->insurance_amount ?? 0)->toScale(2, RoundingMode::HalfUp);
        $tax = self::dec($entry['tax'] ?? 0)->toScale(2, RoundingMode::HalfUp);

        // Monthly leave allowance (owner's rule, Dec 2026).
        $daysInMonth = $from->daysInMonth;
        $dayRate = $basic->dividedBy($daysInMonth, 4, RoundingMode::HalfUp);
        // Allowed days are earned by attendance, not granted for the
        // whole month: allowed = monthly figure × (attended ÷ days in
        // the month), rounded to whole days.
        $allowanceMonthly = self::dec($employee->leave_days_per_month ?? 0)->toScale(2, RoundingMode::HalfUp);
        $attendedDays = AttendanceRecord::query()
            ->where('business_id', $employee->business_id)
            ->where('employee_id', $employee->getKey())
            ->where('status', AttendanceRecord::STATUS_PRESENT)
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<', $to->addDay()->toDateString())
            ->count();
        $allowanceDays = $allowanceMonthly->isPositive()
            ? $allowanceMonthly->multipliedBy($attendedDays)
                ->dividedBy($daysInMonth, 0, RoundingMode::HalfUp)
            : BigDecimal::zero();
        $allowanceAdjustment = $allowanceMonthly->isPositive()
            ? $allowanceDays->minus($absenceDays)->multipliedBy($dayRate)->toScale(2, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale(2);

        $gross = $basic->plus($bonuses)->minus($absenceDeduction)
            ->plus(BigDecimal::max($allowanceAdjustment, BigDecimal::zero()))
            ->toScale(2, RoundingMode::HalfUp);

        $net = $gross->minus($advances)->minus($deductions)->minus($insurance)->minus($tax)
            ->plus(BigDecimal::min($allowanceAdjustment, BigDecimal::zero()))
            ->toScale(2, RoundingMode::HalfUp);

        return [
            'period' => $period,
            'basic' => (string) $basic->toScale(4),
            'bonuses' => (string) $bonuses->toScale(4),
            'advances' => (string) $advances->toScale(4),
            'deductions' => (string) $deductions->toScale(4),
            'absence_days' => (string) $absenceDays,
            'absence_deduction' => (string) $absenceDeduction->toScale(4),
            'allowance_monthly' => (string) $allowanceMonthly,
            'attended_days' => (string) BigDecimal::of($attendedDays)->toScale(2),
            'allowance_days' => (string) $allowanceDays->toScale(2),
            'day_rate' => (string) $dayRate,
            'allowance_adjustment' => (string) $allowanceAdjustment->toScale(4),
            'gross' => (string) $gross->toScale(4),
            'insurance_employee' => (string) $insurance->toScale(4),
            'insurance_employer' => '0.0000',
            'insurance_from_employee' => $insurance->isPositive(),
            'tax' => (string) $tax->toScale(4),
            'net' => (string) $net->toScale(4),
        ];
    }

    /**
     * Basic pay for one payroll month: the salary cycle converted to
     * a monthly figure, prorated to the days of the month the
     * employee was actually in service.
     */
    public function basicForPeriod(Employee $employee, CarbonImmutable $from, CarbonImmutable $to): BigDecimal
    {
        $monthly = $this->monthlyEquivalent($employee, $from->daysInMonth);

        $start = $employee->hire_date !== null
            ? CarbonImmutable::parse($employee->hire_date)->startOfDay()
            : $from;
        $end = $employee->end_date !== null
            ? CarbonImmutable::parse($employee->end_date)->startOfDay()
            : $to;

        $overlapStart = $start->greaterThan($from) ? $start : $from;
        $overlapEnd = $end->lessThan($to) ? $end : $to;

        if ($overlapEnd->lessThan($overlapStart)) {
            return BigDecimal::zero()->toScale(2);
        }

        $employedDays = (int) $overlapStart->diffInDays($overlapEnd) + 1;

        if ($employedDays >= $from->daysInMonth) {
            return $monthly;
        }

        return $monthly->multipliedBy($employedDays)
            ->dividedBy($from->daysInMonth, 2, RoundingMode::HalfUp);
    }

    /**
     * The salary as a monthly figure. Weekly converts at 52 weeks a
     * year; daily at the days of the month in question (365 ÷ 12
     * when no month is given, for ledger accruals).
     */
    public function monthlyEquivalent(Employee $employee, ?int $daysInMonth = null): BigDecimal
    {
        $salary = self::dec($employee->salary);

        return match ($employee->salary_cycle) {
            Employee::CYCLE_WEEKLY => $salary->multipliedBy(52)->dividedBy(12, 2, RoundingMode::HalfUp),
            Employee::CYCLE_DAILY => $daysInMonth !== null
                ? $salary->multipliedBy($daysInMonth)->toScale(2, RoundingMode::HalfUp)
                : $salary->multipliedBy(365)->dividedBy(12, 2, RoundingMode::HalfUp),
            default => $salary->toScale(2, RoundingMode::HalfUp),
        };
    }

    /** A hint only: what 11% of the insurable wage would come to. */
    public function suggestedInsurance(float $basic): float
    {
        $rate = BigDecimal::of((string) config('hr.insurance.employee_rate'));

        return (float) (string) self::dec($this->insurableWage($basic))
            ->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);
    }

    /** A hint only: what the Law 7/2024 bands would come to for this salary. */
    public function suggestedTax(float $basic, ?float $insuranceEmployee = null): float
    {
        $insuranceEmployee ??= $this->suggestedInsurance($basic);

        $annual = BigDecimal::max(
            BigDecimal::zero(),
            self::dec($basic)->minus(self::dec($insuranceEmployee))->multipliedBy(12)
                ->minus(self::dec((float) config('hr.tax.personal_exemption'))),
        );

        $remaining = $annual;
        $previousTop = BigDecimal::zero();
        $tax = BigDecimal::zero();

        /** @var array<int, array{up_to: float|null, rate: float}> $brackets */
        $brackets = config('hr.tax.brackets');

        foreach ($brackets as $bracket) {
            $top = $bracket['up_to'] === null ? null : self::dec($bracket['up_to']);
            $width = $top === null
                ? $remaining
                : BigDecimal::min($remaining, $top->minus($previousTop));

            if ($width->isPositive()) {
                $tax = $tax->plus($width->multipliedBy(self::dec($bracket['rate'])));
                $remaining = $remaining->minus($width);
            }

            if ($top !== null) {
                $previousTop = $top;
            }

            if (! $remaining->isPositive()) {
                break;
            }
        }

        return (float) (string) $tax->dividedBy(12, 2, RoundingMode::HalfUp);
    }

    public function insurableWage(float $basic): float
    {
        $min = (float) config('hr.insurance.min_wage');
        $max = (float) config('hr.insurance.max_wage');

        return (float) (string) BigDecimal::min(
            BigDecimal::max(self::dec($basic), self::dec($min)),
            self::dec($max),
        )->toScale(2, RoundingMode::HalfUp);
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
            ? $this->periodBounds($period)[0]->daysInMonth
            : (int) config('hr.leave.days_per_month');

        return $days > 0
            ? (float) (string) self::dec($basic)->dividedBy($days, 2, RoundingMode::HalfUp)
            : 0.0;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function periodBounds(string $period): array
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
            throw ValidationException::withMessages([
                'period' => trans('hr.period_invalid'),
            ]);
        }

        $start = CarbonImmutable::createFromFormat('Y-m-d', $period.'-01')->startOfMonth();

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

    private static function dec(float|string|int|null $value): BigDecimal
    {
        // Floats arrive only from validated request input; going
        // through a fixed-scale string keeps binary noise out.
        return is_float($value)
            ? BigDecimal::of(number_format($value, 4, '.', ''))
            : BigDecimal::of((string) ($value ?? 0));
    }
}
