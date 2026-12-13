<?php

declare(strict_types=1);

namespace App\Modules\Hr\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Attendance (HR, Dec 2026).
 *
 * The owner opens one day, marks each employee (present, absent, leave
 * or rest) and optionally types the times. Nothing is calculated from
 * it: the month's absent count is only offered beside the payslip's
 * absence field as a hint, and he types the deduction himself.
 */
final class AttendanceController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.view', 'hr.manage']);

        // "Today" is the shop's day, not the server's (the app runs on
        // UTC, which is behind Cairo by two hours).
        $timezone = $business->timezone ?: (string) config('app.timezone');
        $today = CarbonImmutable::now($timezone);

        $date = $today->startOfDay();
        if ($request->filled('date')) {
            try {
                $date = CarbonImmutable::parse((string) $request->query('date'))->startOfDay();
            } catch (\Throwable) {
                $date = $today->startOfDay();
            }
        }

        $monthStart = $date->startOfMonth();
        $monthEnd = $date->endOfMonth();

        $employees = Employee::query()
            ->where('business_id', $business->getKey())
            ->orderBy('name')
            ->get();

        $todayRows = AttendanceRecord::query()
            ->where('business_id', $business->getKey())
            ->whereDate('date', $date->toDateString())
            ->get()
            ->keyBy(fn (AttendanceRecord $row): int => (int) $row->employee_id);

        // Month summary aggregated in SQL, not by scanning every
        // record once per employee.
        $monthCounts = AttendanceRecord::query()
            ->where('business_id', $business->getKey())
            ->where('date', '>=', $monthStart->toDateString())
            ->where('date', '<', $monthEnd->addDay()->toDateString())
            ->selectRaw('employee_id, status, count(*) as total')
            ->groupBy('employee_id', 'status')
            ->get();

        $sheet = $employees->map(function (Employee $employee) use ($todayRows): array {
            $row = $todayRows->get((int) $employee->getKey());

            return [
                'employee_id' => (int) $employee->getKey(),
                'name' => $employee->name,
                'code' => $employee->code,
                'job_title' => $employee->job_title,
                'status' => $row->status ?? '',
                'check_in' => $row->check_in ?? '',
                'check_out' => $row->check_out ?? '',
                'notes' => $row->notes ?? '',
            ];
        })->values();

        $countsByEmployee = [];
        foreach ($monthCounts as $row) {
            $countsByEmployee[(int) $row->employee_id][(string) $row->status] = (int) $row->getAttribute('total');
        }

        $summary = $employees->map(function (Employee $employee) use ($countsByEmployee): array {
            $mine = $countsByEmployee[(int) $employee->getKey()] ?? [];

            return [
                'employee_id' => (int) $employee->getKey(),
                'name' => $employee->name,
                'code' => $employee->code,
                'present' => $mine[AttendanceRecord::STATUS_PRESENT] ?? 0,
                'absent' => $mine[AttendanceRecord::STATUS_ABSENT] ?? 0,
                'leave' => $mine[AttendanceRecord::STATUS_LEAVE] ?? 0,
                'rest' => $mine[AttendanceRecord::STATUS_REST] ?? 0,
                'recorded' => array_sum($mine),
            ];
        })->values();

        return Inertia::render('Hr/Attendance/Index', [
            'business' => ['id' => (int) $business->getKey(), 'name' => $business->name],
            'date' => $date->toDateString(),
            'month' => $date->format('Y-m'),
            'month_start' => $monthStart->toDateString(),
            'month_end' => $monthEnd->toDateString(),
            'prev_date' => $date->subDay()->toDateString(),
            'next_date' => $date->addDay()->toDateString(),
            'today' => $today->toDateString(),
            'sheet' => $sheet,
            'summary' => $summary,
            'statuses' => AttendanceRecord::STATUSES,
        ]);
    }

    public function save(int $business, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeHr($request, $business, ['hr.manage']);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'records' => ['required', 'array'],
            'records.*.employee_id' => ['required', 'integer'],
            'records.*.status' => ['nullable', 'in:'.implode(',', AttendanceRecord::STATUSES)],
            'records.*.check_in' => ['nullable', 'date_format:H:i'],
            'records.*.check_out' => ['nullable', 'date_format:H:i'],
            'records.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $timeErrors = [];
        foreach ($data['records'] as $index => $row) {
            if (isset($row['check_in'], $row['check_out']) && $row['check_out'] < $row['check_in']) {
                $timeErrors["records.{$index}.check_out"] = trans('hr.attendance_time_order');
            }
        }
        if ($timeErrors !== []) {
            throw ValidationException::withMessages($timeErrors);
        }

        $allowed = Employee::query()
            ->where('business_id', $business->getKey())
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        // Validate the whole sheet before writing anything, then
        // write it in one transaction: a bad row can no longer leave
        // the day half saved.
        $date = CarbonImmutable::parse($data['date'])->toDateString();
        $upserts = [];
        $clearIds = [];

        foreach ($data['records'] as $row) {
            $employeeId = (int) $row['employee_id'];

            if (! in_array($employeeId, $allowed, true)) {
                throw ValidationException::withMessages([
                    'records' => trans('hr.attendance_employee_invalid'),
                ]);
            }

            $status = (string) ($row['status'] ?? '');

            if ($status === '') {
                $clearIds[] = $employeeId;
                unset($upserts[$employeeId]);

                continue;
            }

            // Keyed by employee: a duplicated row in one sheet keeps
            // the last value instead of dying on the unique index.
            $upserts[$employeeId] = [
                'business_id' => $business->getKey(),
                'employee_id' => $employeeId,
                'date' => $date,
                'status' => $status,
                'check_in' => $row['check_in'] ?? null,
                'check_out' => $row['check_out'] ?? null,
                'notes' => $row['notes'] ?? null,
                'created_by' => $request->user()?->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
            $clearIds = array_values(array_diff($clearIds, [$employeeId]));
        }

        DB::transaction(function () use ($business, $date, $upserts, $clearIds): void {
            if ($clearIds !== []) {
                AttendanceRecord::query()
                    ->where('business_id', $business->getKey())
                    ->whereIn('employee_id', $clearIds)
                    ->whereDate('date', $date)
                    ->delete();
            }

            if ($upserts !== []) {
                AttendanceRecord::query()->upsert(
                    array_values($upserts),
                    ['employee_id', 'date'],
                    ['business_id', 'status', 'check_in', 'check_out', 'notes', 'updated_at'],
                );
            }
        });

        return back()->with('success', trans('hr.attendance_saved'));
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
