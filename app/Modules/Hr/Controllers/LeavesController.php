<?php

declare(strict_types=1);

namespace App\Modules\Hr\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveRequest;
use App\Modules\Hr\Services\LeaveBalance;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Leave (HR, Dec 2026).
 *
 * A request is entered for an employee with a type and a date range;
 * the days come from the range. Approving an annual request takes the
 * days out of that year's balance (Labor Law 14/2025), which is what
 * the employee page shows. Unpaid and sick leave are recorded but do
 * not touch the annual balance.
 */
final class LeavesController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request, LeaveBalance $balance): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.view', 'hr.manage']);

        $year = (int) CarbonImmutable::now()->year;

        $employees = Employee::query()
            ->where('business_id', $business->getKey())
            ->orderBy('name')
            ->get();

        $requests = LeaveRequest::query()
            ->where('business_id', $business->getKey())
            ->with('employee')
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->orderByDesc('start_date')
            ->limit(100)
            ->get()
            ->map(fn (LeaveRequest $row): array => [
                'id' => (int) $row->getKey(),
                'employee_id' => (int) $row->employee_id,
                'employee_name' => $row->employee?->name,
                'employee_code' => $row->employee?->code,
                'type' => $row->type,
                'start_date' => $row->start_date->toDateString(),
                'end_date' => $row->end_date->toDateString(),
                'days' => (string) $row->days,
                'status' => $row->status,
                'reason' => $row->reason,
            ]);

        // One grouped query for every balance (was one per employee).
        $summaries = $balance->summariesFor($employees, $year);

        $balances = $employees->map(function (Employee $employee) use ($summaries): array {
            $summary = $summaries[(int) $employee->getKey()];

            return [
                'id' => (int) $employee->getKey(),
                'name' => $employee->name,
                'code' => $employee->code,
                'entitlement' => $summary['entitlement'],
                'used' => $summary['used'],
                'pending' => $summary['pending'],
                'remaining' => $summary['remaining'],
                'years' => $summary['years'],
            ];
        })->values();

        return Inertia::render('Hr/Leaves/Index', [
            'business' => ['id' => (int) $business->getKey(), 'name' => $business->name],
            'year' => $year,
            'requests' => $requests,
            'balances' => $balances,
            'employees' => $employees->map(fn (Employee $employee): array => [
                'id' => (int) $employee->getKey(),
                'name' => $employee->name,
                'code' => $employee->code,
            ])->values(),
            'types' => LeaveRequest::TYPES,
        ]);
    }

    public function store(int $business, Request $request, LeaveBalance $balance): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.manage']);

        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'type' => ['required', 'in:'.implode(',', LeaveRequest::TYPES)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], ['end_date.after_or_equal' => trans('hr.leave_date_order')]);

        DB::transaction(function () use ($business, $data, $balance): void {
            $employee = Employee::query()
                ->where('business_id', $business->getKey())
                ->lockForUpdate()
                ->findOrFail((int) $data['employee_id']);
            $start = CarbonImmutable::parse($data['start_date'])->toDateString();
            $end = CarbonImmutable::parse($data['end_date'])->toDateString();

            $this->assertNoOverlap((int) $business->getKey(), (int) $employee->getKey(), $start, $end);
            LeaveRequest::query()->create([
                'business_id' => $business->getKey(),
                'employee_id' => $employee->getKey(),
                'type' => $data['type'],
                'start_date' => $start,
                'end_date' => $end,
                'days' => $balance->daysBetween($start, $end),
                'status' => LeaveRequest::STATUS_PENDING,
                'reason' => $data['reason'] ?? null,
            ]);
        });

        return back()->with('success', trans('hr.leave_created'));
    }

    public function decide(int $business, int $leave, string $decision, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.manage']);

        abort_unless(in_array($decision, ['approve', 'reject'], true), 404);

        DB::transaction(function () use ($business, $leave, $decision, $request): void {
            $row = LeaveRequest::query()->where('business_id', $business->getKey())->findOrFail($leave);
            Employee::query()->where('business_id', $business->getKey())->lockForUpdate()->findOrFail($row->employee_id);
            $row->refresh();

            // Only a pending request is decidable: re-deciding an
            // approved/rejected one would silently flip the outcome
            // (and the balance it draws from).
            if ($row->status !== LeaveRequest::STATUS_PENDING) {
                throw ValidationException::withMessages(['leave' => trans('hr.leave_already_decided')]);
            }

            if ($decision === 'approve') {
                $this->assertNoOverlap((int) $business->getKey(), (int) $row->employee_id,
                    $row->start_date->toDateString(), $row->end_date->toDateString(), $leave, true);
            }

            $row->update([
                'status' => $decision === 'approve' ? LeaveRequest::STATUS_APPROVED : LeaveRequest::STATUS_REJECTED,
                'decided_by' => $request->user()?->getKey(),
                'decided_at' => CarbonImmutable::now(),
            ]);
        });

        return back()->with('success', $decision === 'approve' ? trans('hr.leave_approved') : trans('hr.leave_rejected'));
    }

    private function assertNoOverlap(int $businessId, int $employeeId, string $start, string $end, ?int $except = null, bool $approvedOnly = false): void
    {
        $overlap = LeaveRequest::query()->where('business_id', $businessId)->where('employee_id', $employeeId)
            ->whereIn('status', $approvedOnly ? [LeaveRequest::STATUS_APPROVED] : [LeaveRequest::STATUS_APPROVED, LeaveRequest::STATUS_PENDING])
            ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['end_date' => trans('hr.leave_overlap')]);
        }
    }

    public function destroy(int $business, int $leave, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.manage']);

        LeaveRequest::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($leave)
            ->delete();

        return back()->with('success', trans('hr.leave_deleted'));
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
