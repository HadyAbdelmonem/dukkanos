<?php

declare(strict_types=1);

namespace App\Modules\Hr\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\DocumentPdfService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeTransaction;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\Payslip;
use App\Modules\Hr\Services\PayrollCalculator;
use App\Modules\Hr\Services\PayrollDraftRefresher;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
 * employee statement (payment, insurance, tax, absence and leave
 * allowance) and posts the accrual journal — Dr salaries expense /
 * Cr salaries payable (net, insurance and tax as separate credit
 * lines) — so the statement, the payslip and the books can never
 * disagree. There is no separate payroll payment action yet, so no
 * cash moves at close: settling the payable against a cash account
 * is the follow-up that needs a cash-account picker in the UI.
 * Advances and manual deductions are already netted in the payslip
 * net and their manual movements carry no journal, so the expense
 * recognised here is net of those two.
 *
 * Access is hr.view (read) / hr.payroll (create, edit, close).
 */
final class PayrollController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.view', 'hr.payroll']);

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
        $this->authorizeHr($request, $business, ['hr.payroll']);

        $data = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ], ['period.regex' => trans('hr.period_invalid')], ['period' => trans('hr.period')]);

        $period = (string) $data['period'];

        [$from, $to] = $calculator->periodBounds($period);

        $employees = Employee::query()
            ->where('business_id', $business->getKey())
            ->where('status', Employee::STATUS_ACTIVE)
            ->where(function ($query) use ($to): void {
                $query->whereNull('hire_date')->orWhereDate('hire_date', '<=', $to->toDateString());
            })
            ->where(function ($query) use ($from): void {
                // Service that ended before this month earns nothing in it.
                $query->whereNull('end_date')->orWhereDate('end_date', '>=', $from->toDateString());
            })
            ->orderBy('name')
            ->get();

        if ($employees->isEmpty()) {
            return back()->withErrors(['period' => trans('hr.payroll_no_employees')]);
        }

        try {
            $run = DB::transaction(function () use ($business, $period, $employees, $calculator, $request): PayrollRun {
                // Serialise run creation per business so two concurrent
                // creates for one period cannot both pass the check.
                Business::query()
                    ->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

                if (PayrollRun::query()->where('business_id', $business->getKey())->where('period', $period)->exists()) {
                    throw ValidationException::withMessages(['period' => trans('hr.payroll_exists')]);
                }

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
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()
            ->route('businesses.hr.payroll.show', [$business->getKey(), $run->getKey()])
            ->with('success', trans('hr.payroll_created'));
    }

    public function show(int $business, int $run, Request $request, PayrollCalculator $calculator): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.view', 'hr.payroll']);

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
                'days_in_month' => $calculator->periodBounds($record->period)[0]->daysInMonth,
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
        $this->authorizeHr($request, $business, ['hr.payroll']);

        $data = $request->validate([
            'absence_days' => ['nullable', 'numeric', 'min:0', 'max:31'],
            'absence_deduction' => ['nullable', 'numeric', 'min:0'],
            'insurance' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($business, $run, $payslip, $data, $calculator): void {
            // Lock the run so an edit cannot race a close.
            $record = PayrollRun::query()
                ->where('business_id', $business->getKey())
                ->lockForUpdate()
                ->findOrFail($run);

            abort_if($record->isClosed(), 403, trans('hr.payroll_locked'));

            $slip = Payslip::query()
                ->where('business_id', $business->getKey())
                ->where('payroll_run_id', $record->getKey())
                ->findOrFail($payslip);

            $values = $calculator->compute($slip->employee, $record->period, [
                'absence_days' => (string) ($data['absence_days'] ?? 0),
                'absence_deduction' => (string) ($data['absence_deduction'] ?? 0),
                'insurance' => (string) ($data['insurance'] ?? 0),
                'tax' => (string) ($data['tax'] ?? 0),
            ]);

            if (BigDecimal::of($values['gross'])->isNegative()) {
                throw ValidationException::withMessages([
                    'absence_deduction' => trans('hr.payslip_negative_gross'),
                ]);
            }

            $slip->update($values);
            $this->recalculateTotals($record);
        });

        return back()->with('success', trans('hr.payslip_updated'));
    }

    public function refresh(int $business, int $run, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.payroll']);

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
        $this->authorizeHr($request, $business, ['hr.payroll']);

        $calculator = app(PayrollCalculator::class);
        $period = PayrollRun::query()
            ->where('business_id', $business->getKey())
            ->whereKey($run)
            ->value('period');
        abort_if($period === null, 404);
        $label = $calculator->periodLabel((string) $period, app()->getLocale());

        // The closed check happens after lockForUpdate inside the
        // transaction: two concurrent closes serialise on the run
        // row and the second one sees the closed status instead of
        // writing every money line twice.
        $alreadyClosed = DB::transaction(function () use ($business, $run, $request, $calculator, $label): bool {
            $record = PayrollRun::query()
                ->where('business_id', $business->getKey())
                ->lockForUpdate()
                ->findOrFail($run);

            if ($record->isClosed()) {
                return true;
            }

            $slips = $record->payslips()->with('employee')->get();

            foreach ($slips as $slip) {
                if (BigDecimal::of((string) $slip->net)->isNegative()) {
                    throw ValidationException::withMessages([
                        'run' => trans('hr.payroll_negative_net'),
                    ]);
                }
            }

            [, $to] = $calculator->periodBounds($record->period);
            $date = $to->toDateString();

            foreach ($slips as $slip) {
                $common = [
                    'business_id' => $business->getKey(),
                    'employee_id' => $slip->employee_id,
                    'transaction_date' => $date,
                    'period' => $record->period,
                    'created_by' => $request->user()?->getKey(),
                    'payroll_run_id' => $record->getKey(),
                ];

                $allowance = BigDecimal::of((string) $slip->allowance_adjustment);

                $lines = [
                    [EmployeeTransaction::TYPE_PAYMENT, (string) $slip->net, trans('hr.payroll_payment_note', ['period' => $label])],
                    [EmployeeTransaction::TYPE_INSURANCE, (string) $slip->insurance_employee, trans('hr.payroll_insurance_note', ['period' => $label])],
                    [EmployeeTransaction::TYPE_TAX, (string) $slip->tax, trans('hr.payroll_tax_note', ['period' => $label])],
                    [EmployeeTransaction::TYPE_DEDUCTION, (string) $slip->absence_deduction, trans('hr.payroll_absence_note', ['period' => $label, 'days' => rtrim(rtrim((string) $slip->absence_days, '0'), '.')])],
                    // The leave allowance is part of the net, so it
                    // gets its own statement line; without it the
                    // employee balance drifts by the allowance.
                    $allowance->isPositive()
                        ? [EmployeeTransaction::TYPE_BONUS, (string) $allowance, trans('hr.payroll_allowance_bonus_note', ['period' => $label])]
                        : [EmployeeTransaction::TYPE_DEDUCTION, (string) $allowance->abs(), trans('hr.payroll_allowance_deduction_note', ['period' => $label])],
                ];

                foreach ($lines as [$type, $amount, $note]) {
                    if (! BigDecimal::of($amount)->isPositive()) {
                        continue;
                    }

                    EmployeeTransaction::query()->create(array_merge($common, [
                        'type' => $type,
                        'amount' => (string) BigDecimal::of($amount)->toScale(4, RoundingMode::HalfUp),
                        'notes' => $note,
                    ]));
                }
            }

            $journal = $this->postPayrollJournal($business, $record, $slips, $to, $request, $label);

            $record->update([
                'status' => PayrollRun::STATUS_CLOSED,
                'closed_at' => CarbonImmutable::now(),
                'closed_by' => $request->user()?->getKey(),
                'journal_entry_id' => $journal?->getKey(),
            ]);

            return false;
        });

        if ($alreadyClosed) {
            return back()->with('success', trans('hr.payroll_already_closed'));
        }

        return redirect()
            ->route('businesses.hr.payroll.show', [$business->getKey(), $run])
            ->with('success', trans('hr.payroll_closed'));
    }

    /**
     * The accrual journal: Dr salaries expense / Cr salaries payable
     * split into net pay, insurance (employee + employer shares) and
     * tax. No cash moves — there is no payroll payment action yet.
     * Refuses with an Arabic message when the chart/mappings are not
     * ready instead of closing silently without books.
     *
     * @param  iterable<Payslip>  $slips
     */
    private function postPayrollJournal(Business $business, PayrollRun $record, iterable $slips, CarbonImmutable $at, Request $request, string $label): ?JournalEntry
    {
        $net = BigDecimal::zero();
        $insurance = BigDecimal::zero();
        $tax = BigDecimal::zero();

        foreach ($slips as $slip) {
            $net = $net->plus(BigDecimal::of((string) $slip->net));
            $insurance = $insurance->plus(BigDecimal::of((string) $slip->insurance_employee))
                ->plus(BigDecimal::of((string) $slip->insurance_employer));
            $tax = $tax->plus(BigDecimal::of((string) $slip->tax));
        }

        $total = $net->plus($insurance)->plus($tax)->toScale(4, RoundingMode::HalfUp);

        if (! $total->isPositive()) {
            return null;
        }

        // Businesses seeded before these roles existed fall back to
        // the chart's own salaries account / accrued expenses.
        $expense = AccountMappingResolver::accountFor($business, 'salaries_expense')
            ?? ChartOfAccount::query()
                ->where('business_id', $business->getKey())
                ->where('code', '5230')
                ->where('is_active', true)
                ->first()
            ?? AccountMappingResolver::accountFor($business, 'expenses');
        $payable = AccountMappingResolver::accountFor($business, 'salaries_payable')
            ?? AccountMappingResolver::accountFor($business, 'expense_payables');

        if ($expense === null || $payable === null) {
            throw ValidationException::withMessages([
                'run' => trans('hr.payroll_gl_not_ready'),
            ]);
        }

        $lines = [[
            'gl_account_id' => (int) $expense->getKey(),
            'debit' => (string) $total,
            'credit' => '0',
            'description' => trans('hr.payroll_payment_note', ['period' => $label]),
        ]];

        foreach ([
            [$net, trans('hr.payroll_payment_note', ['period' => $label])],
            [$insurance, trans('hr.payroll_insurance_note', ['period' => $label])],
            [$tax, trans('hr.payroll_tax_note', ['period' => $label])],
        ] as [$amount, $description]) {
            $amount = $amount->toScale(4, RoundingMode::HalfUp);
            if ($amount->isPositive()) {
                $lines[] = [
                    'gl_account_id' => (int) $payable->getKey(),
                    'debit' => '0',
                    'credit' => (string) $amount,
                    'description' => $description,
                ];
            }
        }

        return app(PostingService::class)->post(
            $business,
            'payroll_run',
            (int) $record->getKey(),
            'PAY-'.$record->period,
            (string) ($business->base_currency ?: 'EGP'),
            '1',
            $at,
            $lines,
            null,
            $request->user() ?? throw new \RuntimeException('Payroll close requires an authenticated user.'),
            trans('hr.payroll_payment_note', ['period' => $label]),
        );
    }

    public function destroy(int $business, int $run, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.payroll']);

        DB::transaction(function () use ($business, $run): void {
            $record = PayrollRun::query()
                ->where('business_id', $business->getKey())
                ->lockForUpdate()
                ->findOrFail($run);

            if ($record->isClosed()) {
                throw ValidationException::withMessages([
                    'run' => trans('hr.payroll_locked'),
                ]);
            }

            // Draft payslips are calculations, deleted explicitly;
            // the restrict foreign keys stop anything else (a closed
            // run's money lines) from being orphaned.
            $record->payslips()->delete();
            $record->delete();
        });

        return redirect()
            ->route('businesses.hr.payroll.index', [$business->getKey()])
            ->with('success', trans('hr.payroll_deleted'));
    }

    public function pdf(int $business, int $run, Request $request, DocumentPdfService $pdf): BinaryFileResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.view', 'hr.payroll']);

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
        $this->authorizeHr($request, $business, ['hr.view', 'hr.payroll']);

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
            ->download($file, 'payslip-'.$slip->employee->code.'-'.$slip->period.'.pdf')
            ->deleteFileAfterSend(true);
    }

    private function recalculateTotals(PayrollRun $run): void
    {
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
    }

    /** @param list<string> $permissions any one of them grants access */
    private function authorizeHr(Request $request, Business $business, array $permissions): void
    {
        /** @var User|null $user */
        $user = $request->user();

        $allowed = $user !== null && collect($permissions)->contains(
            fn (string $permission): bool => app(PermissionService::class)->userCan($user, $business, $permission),
        );

        abort_unless($allowed, 403);
    }
}
