<?php

declare(strict_types=1);

namespace App\Modules\Hr\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $this->authorizeManage($request, $business);

        // "Today" is the shop's day, not the server's (the app runs on
        // UTC, which is behind Cairo by two hours).
        $timezone = $business->timezone ?: (string) config('app.timezone');
        $today = CarbonImmutable::now($timezone);

        $date = $request->filled('date')
            ? CarbonImmutable::parse((string) $request->query('date'))->startOfDay()
            : $today->startOfDay();

        $monthStart = $date->startOfMonth();
        $monthEnd = $date->endOfMonth();

        $employees = Employee::query()
            ->where('business_id', $business->getKey())
            ->orderBy('name')
            ->get();

        $records = AttendanceRecord::query()
            ->where('business_id', $business->getKey())
            ->where('date', '>=', $monthStart->toDateString())
            ->where('date', '<', $monthEnd->addDay()->toDateString())
            ->get();

        $todayRows = $records->filter(fn (AttendanceRecord $row): bool => $row->date->toDateString() === $date->toDateString())
            ->keyBy(fn (AttendanceRecord $row): int => (int) $row->employee_id);

        $sheet = $employees->map(fn (Employee $employee): array => [
            'employee_id' => (int) $employee->getKey(),
            'name' => $employee->name,
            'code' => $employee->code,
            'job_title' => $employee->job_title,
            'status' => $todayRows->get((int) $employee->getKey())?->status ?? '',
            'check_in' => $todayRows->get((int) $employee->getKey())?->check_in ?? '',
            'check_out' => $todayRows->get((int) $employee->getKey())?->check_out ?? '',
            'notes' => $todayRows->get((int) $employee->getKey())?->notes ?? '',
        ])->values();

        $summary = $employees->map(function (Employee $employee) use ($records): array {
            $mine = $records->where('employee_id', $employee->getKey());
            $count = fn (string $status): int => $mine->where('status', $status)->count();

            return [
                'employee_id' => (int) $employee->getKey(),
                'name' => $employee->name,
                'code' => $employee->code,
                'present' => $count(AttendanceRecord::STATUS_PRESENT),
                'absent' => $count(AttendanceRecord::STATUS_ABSENT),
                'leave' => $count(AttendanceRecord::STATUS_LEAVE),
                'rest' => $count(AttendanceRecord::STATUS_REST),
                'recorded' => $mine->count(),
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
        $this->authorizeManage($request, $business);

        $data = $request->validate([
            'date' => ['required', 'date'],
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

        $date = CarbonImmutable::parse($data['date'])->toDateString();

        foreach ($data['records'] as $row) {
            $employeeId = (int) $row['employee_id'];
            abort_unless(in_array($employeeId, $allowed, true), 403);

            $status = (string) ($row['status'] ?? '');

            // The day is matched by DATE, not by the raw string: the model
            // casts `date`, so a stored row reads '2026-12-12 00:00:00' while
            // the request carries '2026-12-12'. Matching the strings directly
            // never found the row, so every second save of the same day tried
            // to INSERT a duplicate and died on the (employee_id, date)
            // unique index with a 500.
            $existing = AttendanceRecord::query()
                ->where('business_id', $business->getKey())
                ->where('employee_id', $employeeId)
                ->whereDate('date', $date)
                ->first();

            if ($status === '') {
                $existing?->delete();

                continue;
            }

            $values = [
                'business_id' => $business->getKey(),
                'status' => $status,
                'check_in' => $row['check_in'] ?? null,
                'check_out' => $row['check_out'] ?? null,
                'notes' => $row['notes'] ?? null,
                'created_by' => $request->user()?->getKey(),
            ];

            if ($existing !== null) {
                $existing->update($values);

                continue;
            }

            AttendanceRecord::query()->create([
                'employee_id' => $employeeId,
                'date' => $date,
                ...$values,
            ]);
        }

        return back()->with('success', trans('hr.attendance_saved'));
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
