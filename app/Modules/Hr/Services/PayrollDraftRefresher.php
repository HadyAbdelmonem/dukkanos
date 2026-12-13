<?php

declare(strict_types=1);

namespace App\Modules\Hr\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\Payslip;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refreshes a DRAFT payroll run (owner's request, Dec 2026).
 *
 * The figures that come from live data are worked out again — attendance,
 * bonuses, advances, deductions and the leave allowance that follows the
 * attendance — and an employee who became eligible after the run was
 * created gets a payslip. The figures the owner typed on a payslip stay
 * exactly as he typed them: absence days, absence deduction, insurance
 * and tax. A closed run is refused and nothing is ever deleted.
 */
final class PayrollDraftRefresher
{
    /** @return array{added: int, updated: int} */
    public function refresh(Business $business, PayrollRun $run, PayrollCalculator $calculator): array
    {
        if ($run->isClosed()) {
            throw ValidationException::withMessages([
                'run' => trans('hr.payroll_locked'),
            ]);
        }

        [$from, $to] = $calculator->periodBounds($run->period);

        $employees = Employee::query()
            ->where('business_id', $business->getKey())
            ->where('status', Employee::STATUS_ACTIVE)
            ->where(function ($query) use ($to): void {
                $query->whereNull('hire_date')->orWhereDate('hire_date', '<=', $to->toDateString());
            })
            ->where(function ($query) use ($from): void {
                $query->whereNull('end_date')->orWhereDate('end_date', '>=', $from->toDateString());
            })
            ->orderBy('name')
            ->get();

        return DB::transaction(function () use ($business, $run, $calculator, $employees): array {
            // Lock the run so a refresh cannot race a close.
            $locked = PayrollRun::query()
                ->where('business_id', $business->getKey())
                ->lockForUpdate()
                ->findOrFail($run->getKey());

            if ($locked->isClosed()) {
                throw ValidationException::withMessages([
                    'run' => trans('hr.payroll_locked'),
                ]);
            }

            $existing = $run->payslips()->get()->keyBy(
                fn (Payslip $slip): int => (int) $slip->employee_id,
            );

            $added = 0;
            $updated = 0;

            foreach ($employees as $employee) {
                /** @var Payslip|null $slip */
                $slip = $existing->get((int) $employee->getKey());

                // Only the owner's typed figures are carried over. Every
                // other number is derived from live data and is recomputed.
                $entry = $slip === null ? [] : [
                    'absence_days' => (string) $slip->absence_days,
                    'absence_deduction' => (string) $slip->absence_deduction,
                    'insurance' => (string) $slip->insurance_employee,
                    'tax' => (string) $slip->tax,
                ];

                $values = $calculator->compute($employee, $run->period, $entry);

                if ($slip === null) {
                    Payslip::query()->create(array_merge($values, [
                        'business_id' => $business->getKey(),
                        'payroll_run_id' => $run->getKey(),
                        'employee_id' => $employee->getKey(),
                    ]));
                    $added++;
                } else {
                    $slip->update($values);
                    $updated++;
                }
            }

            $sum = fn (string $column): string => (string) BigDecimal::of(
                (string) $run->payslips()->sum($column)
            )->toScale(4, RoundingMode::HalfUp);

            $run->update([
                'employees_count' => $run->payslips()->count(),
                'gross_total' => $sum('gross'),
                'insurance_total' => $sum('insurance_employee'),
                'employer_insurance_total' => $sum('insurance_employer'),
                'tax_total' => $sum('tax'),
                'net_total' => $sum('net'),
            ]);

            return ['added' => $added, 'updated' => $updated];
        });
    }
}
