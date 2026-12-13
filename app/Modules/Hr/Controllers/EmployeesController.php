<?php

declare(strict_types=1);

namespace App\Modules\Hr\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\DocumentPdfService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeTransaction;
use App\Modules\Hr\Models\Payslip;
use App\Modules\Hr\Requests\StoreEmployeeRequest;
use App\Modules\Hr\Requests\StoreEmployeeTransactionRequest;
use App\Modules\Hr\Requests\UpdateEmployeeRequest;
use App\Modules\Hr\Services\EmployeeLedger;
use App\Modules\Hr\Services\EndOfService;
use App\Modules\Hr\Services\LeaveBalance;
use App\Modules\Hr\Services\PayrollCalculator;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Employees (HR, Dec 2026): the employee record, the money movements on
 * his account (advance, deduction, bonus, salary payment), the monthly
 * view and the full statement.
 *
 * Access is hr.view (read) / hr.manage (write) — managing customers
 * no longer exposes salaries and national ids.
 */
final class EmployeesController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request, EmployeeLedger $ledger): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.view', 'hr.manage']);

        $query = Employee::query()->where('business_id', $business->getKey());

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('q')) {
            $q = '%'.$request->input('q').'%';
            $query->where(function ($inner) use ($q): void {
                $inner->where('name', 'like', $q)
                    ->orWhere('code', 'like', $q)
                    ->orWhere('phone', 'like', $q);
            });
        }

        $employees = $query->orderBy('name')->paginate(15)->withQueryString();

        $totalsByEmployee = $ledger->totalsFor(
            $employees->getCollection()->map(fn (Employee $employee): int => (int) $employee->getKey())->all(),
        );

        $employees->through(function (Employee $employee) use ($ledger, $totalsByEmployee): array {
            $standing = $ledger->standing($employee, $totalsByEmployee[(int) $employee->getKey()]);

            return [
                'id' => (int) $employee->getKey(),
                'code' => $employee->code,
                'name' => $employee->name,
                'phone' => $employee->phone,
                'job_title' => $employee->job_title,
                'hire_date' => $employee->hire_date?->toDateString(),
                'salary' => (string) $employee->salary,
                'status' => $employee->status,
                'taken' => $standing['taken'],
                'balance' => $standing['balance'],
            ];
        });

        return Inertia::render('Hr/Employees/Index', [
            'business' => ['id' => (int) $business->getKey(), 'name' => $business->name],
            'employees' => $employees,
            'filters' => [
                'q' => $request->input('q'),
                'status' => $request->input('status'),
            ],
            'totals' => [
                'salary' => round((float) Employee::query()
                    ->where('business_id', $business->getKey())
                    ->where('status', Employee::STATUS_ACTIVE)
                    ->sum('salary'), 2),
                'count' => (int) Employee::query()
                    ->where('business_id', $business->getKey())
                    ->where('status', Employee::STATUS_ACTIVE)
                    ->count(),
            ],
        ]);
    }

    public function create(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.manage']);

        return Inertia::render('Hr/Employees/Create', [
            'business' => ['id' => (int) $business->getKey(), 'name' => $business->name],
        ]);
    }

    public function store(int $business, StoreEmployeeRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.manage']);

        $data = $request->validated();
        $data['business_id'] = $business->getKey();
        $data['status'] = $data['status'] ?? Employee::STATUS_ACTIVE;
        $data['salary_cycle'] = $data['salary_cycle'] ?? Employee::CYCLE_MONTHLY;

        // Lock the business row so concurrent creates cannot pick
        // the same code.
        $employee = DB::transaction(function () use ($business, $data): Employee {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $data['code'] = $this->nextCode((int) $business->getKey());

            return Employee::query()->create($data);
        });

        return redirect()
            ->route('businesses.hr.employees.show', [$business->getKey(), $employee->getKey()])
            ->with('success', trans('hr.created'));
    }

    public function show(
        int $business,
        int $employee,
        Request $request,
        EmployeeLedger $ledger,
        LeaveBalance $leave,
        EndOfService $endOfService,
    ): Response {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.view', 'hr.manage']);

        $record = Employee::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($employee);

        $transactions = $record->transactions()
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (EmployeeTransaction $row): array => [
                'id' => (int) $row->getKey(),
                'type' => $row->type,
                'transaction_date' => $row->transaction_date->toDateString(),
                'amount' => (string) $row->amount,
                'notes' => $row->notes,
                // Lines written by a payroll run belong to that run; they
                // are not deleted one by one from the statement.
                'locked' => $row->payroll_run_id !== null,
            ]);

        $totals = $ledger->totals($record);
        $standing = $ledger->standing($record, $totals);
        $leaveSummary = $leave->summary($record);

        return Inertia::render('Hr/Employees/Show', [
            'business' => ['id' => (int) $business->getKey(), 'name' => $business->name],
            'employee' => [
                'id' => (int) $record->getKey(),
                'code' => $record->code,
                'name' => $record->name,
                'phone' => $record->phone,
                'national_id' => $record->national_id,
                'address' => $record->address,
                'job_title' => $record->job_title,
                'hire_date' => $record->hire_date?->toDateString(),
                'end_date' => $record->end_date?->toDateString(),
                'salary' => (string) $record->salary,
                'insurance_amount' => (string) $record->insurance_amount,
                'leave_days_per_year' => (float) $record->leave_days_per_year,
                'leave_days_per_month' => (float) $record->leave_days_per_month,
                'salary_cycle' => $record->salary_cycle,
                'status' => $record->status,
                'termination_reason' => $record->termination_reason,
                'gratuity_eligible' => (bool) $record->gratuity_eligible,
                'notes' => $record->notes,
            ],
            'standing' => $standing,
            'totals' => $totals,
            'months' => $ledger->months($record),
            'transactions' => $transactions,
            'types' => EmployeeTransaction::MANUAL_TYPES,
            'leave' => $leaveSummary,
            'suggested_leave_days' => $leave->suggestedDays($record),
            'suggested_insurance' => app(PayrollCalculator::class)
                ->suggestedInsurance((float) $record->salary),
            'payslips' => $record->payslips()->with('run')->limit(12)->get()->map(
                fn (Payslip $slip): array => [
                    'id' => (int) $slip->getKey(),
                    'period' => $slip->period,
                    'gross' => (string) $slip->gross,
                    'insurance_employee' => (string) $slip->insurance_employee,
                    'tax' => (string) $slip->tax,
                    'net' => (string) $slip->net,
                    'run_status' => $slip->run?->status,
                    'run_id' => (int) $slip->payroll_run_id,
                ]
            ),
            'settlement' => $endOfService->settlement($record, $standing, $leaveSummary),
        ]);
    }

    public function statementPdf(int $business, int $employee, Request $request, EmployeeLedger $ledger, LeaveBalance $leave, DocumentPdfService $pdf): BinaryFileResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.view', 'hr.manage']);

        $record = Employee::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($employee);

        $statementTotals = $ledger->totals($record);

        $html = view('pdf.employee-statement', [
            'business' => $business,
            'employee' => $record,
            'standing' => $ledger->standing($record, $statementTotals),
            'totals' => $statementTotals,
            'months' => $ledger->months($record),
            'leave' => $leave->summary($record),
            'transactions' => $record->transactions()
                ->orderByDesc('transaction_date')
                ->orderByDesc('id')
                ->limit(200)
                ->get(),
            'money' => fn ($value): string => number_format((float) $value, 2, '.', ','),
        ])->render();

        $file = $pdf->render($html);

        return response()
            ->download($file, 'statement-'.($record->code ?? 'employee').'.pdf')
            ->deleteFileAfterSend(true);
    }

    public function edit(int $business, int $employee, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.manage']);

        $record = Employee::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($employee);

        return Inertia::render('Hr/Employees/Edit', [
            'business' => ['id' => (int) $business->getKey(), 'name' => $business->name],
            'employee' => [
                'id' => (int) $record->getKey(),
                'name' => $record->name,
                'phone' => $record->phone,
                'national_id' => $record->national_id,
                'address' => $record->address,
                'job_title' => $record->job_title,
                'hire_date' => $record->hire_date?->toDateString(),
                'end_date' => $record->end_date?->toDateString(),
                'salary' => (string) $record->salary,
                'insurance_amount' => (string) $record->insurance_amount,
                'leave_days_per_year' => (float) $record->leave_days_per_year,
                'leave_days_per_month' => (float) $record->leave_days_per_month,
                'salary_cycle' => $record->salary_cycle,
                'status' => $record->status,
                'termination_reason' => $record->termination_reason,
                'gratuity_eligible' => (bool) $record->gratuity_eligible,
                'notes' => $record->notes,
            ],
        ]);
    }

    public function update(int $business, int $employee, UpdateEmployeeRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.manage']);

        $record = Employee::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($employee);

        $data = $request->validated();
        $data['status'] = $data['status'] ?? $record->status;
        $record->update($data);

        return redirect()
            ->route('businesses.hr.employees.show', [$business->getKey(), $record->getKey()])
            ->with('success', trans('hr.updated'));
    }

    public function storeTransaction(
        int $business,
        int $employee,
        StoreEmployeeTransactionRequest $request,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.manage']);

        $record = Employee::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($employee);

        $data = $request->validated();

        EmployeeTransaction::query()->create([
            'business_id' => $business->getKey(),
            'employee_id' => $record->getKey(),
            'type' => $data['type'],
            'transaction_date' => $data['transaction_date'],
            'amount' => $data['amount'],
            'notes' => $data['notes'] ?? null,
            'period' => substr((string) $data['transaction_date'], 0, 7),
            'created_by' => $request->user()?->getKey(),
        ]);

        return redirect()
            ->route('businesses.hr.employees.show', [$business->getKey(), $record->getKey()])
            ->with('success', trans('hr.transaction_saved'));
    }

    public function destroyTransaction(int $business, int $employee, int $transaction, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.manage']);

        $row = EmployeeTransaction::query()
            ->where('business_id', $business->getKey())
            ->where('employee_id', $employee)
            ->findOrFail($transaction);

        // Lines written by a closed payroll run are part of that
        // run's record (and its journal); they are never deleted
        // one by one from the statement.
        if ($row->payroll_run_id !== null) {
            throw ValidationException::withMessages([
                'transaction' => trans('hr.transaction_locked'),
            ]);
        }

        $snapshot = [
            'employee_id' => (int) $row->employee_id,
            'type' => $row->type,
            'amount' => (string) $row->amount,
            'transaction_date' => $row->transaction_date->toDateString(),
        ];
        $row->delete();

        AuditLogger::record('hr.transaction_deleted', null, $snapshot, $request->user(), (int) $business->getKey());

        return redirect()
            ->route('businesses.hr.employees.show', [$business->getKey(), $employee])
            ->with('success', trans('hr.transaction_deleted'));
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

    /**
     * Next EMP-#### code from the highest existing suffix (including
     * archived employees), so deleting/archiving one never makes the
     * next create collide with the unique index.
     */
    private function nextCode(int $businessId): string
    {
        $max = 0;
        $codes = Employee::withTrashed()
            ->where('business_id', $businessId)
            ->where('code', 'like', 'EMP-%')
            ->pluck('code');

        foreach ($codes as $code) {
            if (preg_match('/^EMP-(\d+)$/', (string) $code, $matches) === 1) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return 'EMP-'.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }
}
