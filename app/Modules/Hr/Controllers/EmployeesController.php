<?php

declare(strict_types=1);

namespace App\Modules\Hr\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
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
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Employees (HR, Dec 2026): the employee record, the money movements on
 * his account (advance, deduction, bonus, salary payment), the monthly
 * view and the full statement.
 *
 * Access reuses the `parties.manage` permission (owner, manager,
 * accountant) instead of introducing a new permission that every role
 * would have to be re-granted: an employee record is the same kind of
 * master data as a customer or a supplier, and the people who keep
 * customers are the people who keep employees. If payroll is ever
 * opened to a separate role, this is the one line to change.
 */
final class EmployeesController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request, EmployeeLedger $ledger): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($request, $business);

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

        $employees->through(function (Employee $employee) use ($ledger): array {
            $standing = $ledger->standing($employee);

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
        $this->authorizeManage($request, $business);

        return Inertia::render('Hr/Employees/Create', [
            'business' => ['id' => (int) $business->getKey(), 'name' => $business->name],
        ]);
    }

    public function store(int $business, StoreEmployeeRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($request, $business);

        $data = $request->validated();
        $data['business_id'] = $business->getKey();
        $data['code'] = $this->nextCode($business->getKey());
        $data['status'] = $data['status'] ?? Employee::STATUS_ACTIVE;

        $employee = Employee::query()->create($data);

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
        $this->authorizeManage($request, $business);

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

        $standing = $ledger->standing($record);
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
                'leave_days_per_year' => (int) $record->leave_days_per_year,
                'leave_days_per_month' => (int) $record->leave_days_per_month,
                'status' => $record->status,
                'termination_reason' => $record->termination_reason,
                'gratuity_eligible' => (bool) $record->gratuity_eligible,
                'notes' => $record->notes,
            ],
            'standing' => $standing,
            'totals' => $ledger->totals($record),
            'months' => $ledger->months($record),
            'transactions' => $transactions,
            'types' => EmployeeTransaction::MANUAL_TYPES,
            'leave' => $leaveSummary,
            'suggested_leave_days' => $leave->suggestedDays($record),
            'suggested_insurance' => app(\App\Modules\Hr\Services\PayrollCalculator::class)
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
        $this->authorizeManage($request, $business);

        $record = Employee::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($employee);

        $html = view('pdf.employee-statement', [
            'business' => $business,
            'employee' => $record,
            'standing' => $ledger->standing($record),
            'totals' => $ledger->totals($record),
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
        $this->authorizeManage($request, $business);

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
                'leave_days_per_year' => (int) $record->leave_days_per_year,
                'leave_days_per_month' => (int) $record->leave_days_per_month,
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
        $this->authorizeManage($request, $business);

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
        $this->authorizeManage($request, $business);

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
        $this->authorizeManage($request, $business);

        $row = EmployeeTransaction::query()
            ->where('business_id', $business->getKey())
            ->where('employee_id', $employee)
            ->findOrFail($transaction);

        $row->delete();

        return redirect()
            ->route('businesses.hr.employees.show', [$business->getKey(), $employee])
            ->with('success', trans('hr.transaction_deleted'));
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

    private function nextCode(int $businessId): string
    {
        $count = (int) Employee::query()->where('business_id', $businessId)->count();

        return 'EMP-'.str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
    }
}
