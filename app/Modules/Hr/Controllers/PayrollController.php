<?php

declare(strict_types=1);

namespace App\Modules\Hr\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Services\DocumentPdfService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\EmployeeTransaction;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\Payslip;
use App\Modules\Hr\Services\PayrollCalculator;
use App\Modules\Hr\Services\PayrollDraftRefresher;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Payroll runs (HR, Dec 2026).
 *
 * One run per month for the whole shop. Creating a run calculates a
 * payslip for every active employee: basic pay, that month's bonuses,
 * advances and deductions, any absence days, the 11% employee
 * insurance, the payroll tax and the net. While the run is a draft the
 * numbers can be recalculated; closing it writes the money into each
 * employee statement (payment, insurance, tax) so the statement and
 * the payslip can never disagree.
 */
final class PayrollController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($request, $business);

        $runs = PayrollRun::query()
            ->where('business_id', $business->getKey())
            ->orderByDesc('period')
            ->limit(24)
            ->get()
            ->map(fn (PayrollRun $run): array => [
                'id' => (int) $run->getKey(),
                'period' => $run->period,
                'status' => $run->status,
                'employees_count' => (int) $run->employees_count,
                'net_total' => (string) $run->net_total,
                'insurance_total' => (string) $run->insurance_total,
                'employer_insurance_total' => (string) $run->employer_insurance_total,
                'tax_total' => (string) $run->tax_total,
                'closed_at' => $run->closed_at?->toDateString(),
            ]);

        return Inertia::render('Hr/Payroll/Index', [
            'business' => ['id' => (int) $business->getKey(), 'name' => $business->name],
            'runs' => $runs,
            'defaultPeriod' => CarbonImmutable::now($business->timezone ?: (string) config('app.timezone'))->format('Y-m'),
            'activeEmployees' => (int) Employee::query()
                ->where('business_id', $business->getKey())
                ->where('status', Employee::STATUS_ACTIVE)
                ->count(),
        ]);
    }

    public function store(int $business, Request $request, PayrollCalculator $calculator): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($request, $business);

        $data = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-\d{2}$/'],
        ], [], ['period' => trans('hr.period')]);

        $period = (string) $data['period'];

        if (PayrollRun::query()->where('business_id', $business->getKey())->where('period', $period)->exists()) {
            return back()->withErrors(['period' => trans('hr.payroll_exists')]);
        }

        [$from, $to] = $calculator->periodBounds($period);

        $employees = Employee::query()
            ->where('business_id', $business->getKey())
            ->where('status', Employee::STATUS_ACTIVE)
            ->where(function ($query) use ($to): void {
                $query->whereNull('hire_date')->orWhereDate('hire_date', '<=', $to->toDateString());
            })
            ->orderBy('name')
            ->get();

        if ($employees->isEmpty()) {
            return back()->withErrors(['period' => trans('hr.payroll_no_employees')]);
        }

        $run = DB::transaction(function () use ($business, $period, $employees, $calculator, $request): PayrollRun {
            $run = PayrollRun::query()->create([
                'business_id' => $business->getKey(),
                'period' => $period,
                'status' => PayrollRun::STATUS_DRAFT,
                'created_by' => $request->user()?->getKey(),
            ]);

            foreach ($employees as $employee) {
                $values = $calculator->compute($employee, $period);

                Payslip::query()->create(array_merge($values, [
                    'business_id' => $business->getKey(),
                    'payroll_run_id' => $run->getKey(),
                    'employee_id' => $employee->getKey(),
                ]));
            }

            $this->recalculateTotals($run);

            return $run;
        });

        return redirect()
            ->route('businesses.hr.payroll.show', [$business->getKey(), $run->getKey()])
            ->with('success', trans('hr.payroll_created'));
    }

    public function show(int $business, int $run, Request $request, PayrollCalculator $calculator): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($request, $business);

        $record = PayrollRun::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($run);

        // Absent days recorded on the attendance sheet for this month,
        // shown beside the absence field as a hint only.
        $monthStart = CarbonImmutable::parse($record->period.'-01');
        $attendanceAbsences = AttendanceRecord::query()
            ->where('business_id', $business->getKey())
            ->where('status', AttendanceRecord::STATUS_ABSENT)
            ->where('date', '>=', $monthStart->toDateString())
            ->where('date', '<', $monthStart->addMonth()->toDateString())
            ->selectRaw('employee_id, count(*) as total')
            ->groupBy('employee_id')
            ->pluck('total', 'employee_id');

        $payslips = $record->payslips()
            ->with('employee')
            ->get()
            ->map(fn (Payslip $slip): array => [
                'id' => (int) $slip->getKey(),
                'employee_id' => (int) $slip->employee_id,
                'name' => $slip->employee?->name,
                'code' => $slip->employee?->code,
                'job_title' => $slip->employee?->job_title,
                'basic' => (string) $slip->basic,
                'bonuses' => (string) $slip->bonuses,
                'advances' => (string) $slip->advances,
                'deductions' => (string) $slip->deductions,
                'absence_days' => (string) $slip->absence_days,
                'absence_deduction' => (string) $slip->absence_deduction,
                'allowance_monthly' => (string) $slip->allowance_monthly,
                'attended_days' => (string) $slip->attended_days,
                'allowance_days' => (string) $slip->allowance_days,
                'day_rate' => (string) $slip->day_rate,
                'allowance_adjustment' => (string) $slip->allowance_adjustment,
                'days_in_month' => CarbonImmutable::createFromFormat('Y-m', $record->period)->daysInMonth,
                'gross' => (string) $slip->gross,
                'insurance_employee' => (string) $slip->insurance_employee,
                'tax' => (string) $slip->tax,
                'net' => (string) $slip->net,
                // Reference figures only, shown beside the inputs; the
                // owner types the numbers that are actually used.
                'suggested_insurance' => $calculator->suggestedInsurance((float) $slip->basic),
                'suggested_tax' => $calculator->suggestedTax((float) $slip->basic),
                'daily_wage' => $calculator->dailyWage((float) $slip->basic, $record->period),
                'attendance_absent_days' => (int) ($attendanceAbsences[(int) $slip->employee_id] ?? 0),
            ]);

        // A payment already entered by hand for the same month would be
        // paid twice when the run closes, so the screen says so first.
        $alreadyPaid = EmployeeTransaction::query()
            ->where('business_id', $business->getKey())
            ->where('type', EmployeeTransaction::TYPE_PAYMENT)
            ->whereNull('payroll_run_id')
            ->where('period', $record->period)
            ->pluck('employee_id')
            ->all();

        return Inertia::render('Hr/Payroll/Show', [
            'business' => ['id' => (int) $business->getKey(), 'name' => $business->name],
            'run' => [
                'id' => (int) $record->getKey(),
                'period' => $record->period,
                'status' => $record->status,
                'employees_count' => (int) $record->employees_count,
                'gross_total' => (string) $record->gross_total,
                'insurance_total' => (string) $record->insurance_total,
                'employer_insurance_total' => (string) $record->employer_insurance_total,
                'tax_total' => (string) $record->tax_total,
                'net_total' => (string) $record->net_total,
                'closed_at' => $record->closed_at?->toDateString(),
            ],
            'payslips' => $payslips,
            'alreadyPaidEmployeeIds' => array_map('intval', $alreadyPaid),
            'rates' => [
                'employee' => (float) config('hr.insurance.employee_rate'),
                'employer' => (float) config('hr.insurance.employer_rate'),
                'min_wage' => (float) config('hr.insurance.min_wage'),
                'max_wage' => (float) config('hr.insurance.max_wage'),
            ],
        ]);
    }

    public function updatePayslip(
        int $business,
        int $run,
        int $payslip,
        Request $request,
        PayrollCalculator $calculator,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($request, $business);

        $record = PayrollRun::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($run);

        abort_if($record->isClosed(), 403, trans('hr.payroll_locked'));

        $slip = Payslip::query()
            ->where('business_id', $business->getKey())
            ->where('payroll_run_id', $record->getKey())
            ->findOrFail($payslip);

        $data = $request->validate([
            'absence_days' => ['nullable', 'numeric', 'min:0', 'max:31'],
            'absence_deduction' => ['nullable', 'numeric', 'min:0'],
            'insurance' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
        ]);

        $employee = $slip->employee;

        $values = $calculator->compute($employee, $record->period, [
            'absence_days' => (float) ($data['absence_days'] ?? 0),
            'absence_deduction' => (float) ($data['absence_deduction'] ?? 0),
            'insurance' => (float) ($data['insurance'] ?? 0),
            'tax' => (float) ($data['tax'] ?? 0),
        ]);

        $slip->update($values);
        $this->recalculateTotals($record);

        return back()->with('success', trans('hr.payslip_updated'));
    }

    public function refresh(int $business, int $run, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($request, $business);

        $record = PayrollRun::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($run);

        abort_if($record->isClosed(), 403, trans('hr.payroll_locked'));

        $result = app(PayrollDraftRefresher::class)->refresh(
            $business,
            $record,
            app(PayrollCalculator::class),
        );

        return back()->with('success', trans('hr.payroll_refreshed', [
            'added' => $result['added'],
            'updated' => $result['updated'],
        ]));
    }

    public function close(int $business, int $run, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($request, $business);

        $record = PayrollRun::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($run);

        if ($record->isClosed()) {
            return back()->with('success', trans('hr.payroll_already_closed'));
        }

        $label = app(PayrollCalculator::class)->periodLabel($record->period, app()->getLocale());

        DB::transaction(function () use ($record, $business, $request, $label): void {
            $date = CarbonImmutable::createFromFormat('Y-m', $record->period)->endOfMonth()->toDateString();

            foreach ($record->payslips()->with('employee')->get() as $slip) {
                $common = [
                    'business_id' => $business->getKey(),
                    'employee_id' => $slip->employee_id,
                    'transaction_date' => $date,
                    'period' => $record->period,
                    'created_by' => $request->user()?->getKey(),
                    'payroll_run_id' => $record->getKey(),
                ];

                $lines = [
                    [EmployeeTransaction::TYPE_PAYMENT, (float) $slip->net, trans('hr.payroll_payment_note', ['period' => $label])],
                    [EmployeeTransaction::TYPE_INSURANCE, (float) $slip->insurance_employee, trans('hr.payroll_insurance_note', ['period' => $label])],
                    [EmployeeTransaction::TYPE_TAX, (float) $slip->tax, trans('hr.payroll_tax_note', ['period' => $label])],
                ];

                if ((float) $slip->absence_deduction > 0) {
                    $lines[] = [
                        EmployeeTransaction::TYPE_DEDUCTION,
                        (float) $slip->absence_deduction,
                        trans('hr.payroll_absence_note', ['period' => $label, 'days' => rtrim(rtrim((string) $slip->absence_days, '0'), '.')]),
                    ];
                }

                foreach ($lines as [$type, $amount, $note]) {
                    if ($amount <= 0) {
                        continue;
                    }

                    EmployeeTransaction::query()->create(array_merge($common, [
                        'type' => $type,
                        'amount' => $amount,
                        'notes' => $note,
                    ]));
                }
            }

            $record->update([
                'status' => PayrollRun::STATUS_CLOSED,
                'closed_at' => CarbonImmutable::now(),
            ]);
        });

        return redirect()
            ->route('businesses.hr.payroll.show', [$business->getKey(), $record->getKey()])
            ->with('success', trans('hr.payroll_closed'));
    }

    public function destroy(int $business, int $run, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($request, $business);

        $record = PayrollRun::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($run);

        if ($record->isClosed()) {
            return back()->withErrors(['run' => trans('hr.payroll_locked')]);
        }

        $record->delete();

        return redirect()
            ->route('businesses.hr.payroll.index', [$business->getKey()])
            ->with('success', trans('hr.payroll_deleted'));
    }

    public function pdf(int $business, int $run, Request $request, DocumentPdfService $pdf): BinaryFileResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($request, $business);

        $record = PayrollRun::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($run);

        $html = view('pdf.payroll-run', [
            'business' => $business,
            'run' => $record,
            'payslips' => $record->payslips()->with('employee')->get(),
            'money' => fn ($value): string => number_format((float) $value, 2, '.', ','),
        ])->render();

        $file = $pdf->render($html);

        return response()
            ->download($file, 'payroll-'.$record->period.'.pdf')
            ->deleteFileAfterSend(true);
    }

    public function payslipPdf(int $business, int $payslip, Request $request, DocumentPdfService $pdf): BinaryFileResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($request, $business);

        $slip = Payslip::query()
            ->where('business_id', $business->getKey())
            ->with(['employee', 'run'])
            ->findOrFail($payslip);

        $html = view('pdf.payslip', [
            'business' => $business,
            'slip' => $slip,
            'employee' => $slip->employee,
            'run' => $slip->run,
            'money' => fn ($value): string => number_format((float) $value, 2, '.', ','),
        ])->render();

        $file = $pdf->render($html);

        return response()
            ->download($file, 'payslip-'.($slip->employee?->code ?? 'employee').'-'.$slip->period.'.pdf')
            ->deleteFileAfterSend(true);
    }

    private function recalculateTotals(PayrollRun $run): void
    {
        $slips = $run->payslips()->get();

        $run->update([
            'employees_count' => $slips->count(),
            'gross_total' => round((float) $slips->sum(fn (Payslip $slip): float => (float) $slip->gross), 2),
            'insurance_total' => round((float) $slips->sum(fn (Payslip $slip): float => (float) $slip->insurance_employee), 2),
            'employer_insurance_total' => round((float) $slips->sum(fn (Payslip $slip): float => (float) $slip->insurance_employer), 2),
            'tax_total' => round((float) $slips->sum(fn (Payslip $slip): float => (float) $slip->tax), 2),
            'net_total' => round((float) $slips->sum(fn (Payslip $slip): float => (float) $slip->net), 2),
        ]);
    }

    private function authorizeManage(Request $request, $business): void
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_unless(
            $user !== null && app(PermissionService::class)->userCan($user, $business, 'parties.manage'),
            403,
        );
    }
}
