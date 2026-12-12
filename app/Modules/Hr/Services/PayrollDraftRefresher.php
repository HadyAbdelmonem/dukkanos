<?php

declare(strict_types=1);

namespace App\Modules\Hr\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\Payslip;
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

        [, $to] = $calculator->periodBounds($run->period);

        $employees = Employee::query()
            ->where('business_id', $business->getKey())
            ->where('status', Employee::STATUS_ACTIVE)
            ->where(function ($query) use ($to): void {
                $query->whereNull('hire_date')->orWhereDate('hire_date', '<=', $to->toDateString());
            })
            ->orderBy('name')
            ->get();

        return DB::transaction(function () use ($business, $run, $calculator, $employees): array {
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
                    'absence_days' => (float) $slip->absence_days,
                    'absence_deduction' => (float) $slip->absence_deduction,
                    'insurance' => (float) $slip->insurance_employee,
                    'tax' => (float) $slip->tax,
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

            $slips = $run->payslips()->get();

            $run->update([
                'employees_count' => $slips->count(),
                'gross_total' => round((float) $slips->sum(fn (Payslip $slip): float => (float) $slip->gross), 2),
                'insurance_total' => round((float) $slips->sum(fn (Payslip $slip): float => (float) $slip->insurance_employee), 2),
                'employer_insurance_total' => round((float) $slips->sum(fn (Payslip $slip): float => (float) $slip->insurance_employer), 2),
                'tax_total' => round((float) $slips->sum(fn (Payslip $slip): float => (float) $slip->tax), 2),
                'net_total' => round((float) $slips->sum(fn (Payslip $slip): float => (float) $slip->net), 2),
            ]);

            return ['added' => $added, 'updated' => $updated];
        });
    }
}
