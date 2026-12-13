<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeTransaction;
use App\Modules\Hr\Models\LeaveRequest;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Services\EmployeeLedger;
use App\Modules\Hr\Services\LeaveBalance;
use App\Modules\Hr\Services\PayrollCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-09 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: mixed} */
function hrfBusiness(bool $withAccounting = true): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    if ($withAccounting) {
        app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
        app(SeedDefaultAccountMappingsAction::class)($business, $owner);
        app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    }
    actingAs($owner);

    return [$business, $owner];
}

/** @param array<string, mixed> $attributes */
function hrfEmployee(Business $business, string $code, string $salary = '3000', array $attributes = []): Employee
{
    return Employee::query()->create(array_merge([
        'business_id' => $business->getKey(),
        'code' => $code,
        'name' => 'Employee '.$code,
        'hire_date' => '2026-01-01',
        'salary' => $salary,
        'insurance_amount' => '0',
        'leave_days_per_month' => '0',
        'status' => Employee::STATUS_ACTIVE,
    ], $attributes));
}

function hrfRun(Business $business, string $period = '2026-11'): PayrollRun
{
    postJson("/businesses/{$business->getKey()}/hr/payroll", ['period' => $period])->assertStatus(302);

    return PayrollRun::query()
        ->where('business_id', $business->getKey())
        ->where('period', $period)
        ->firstOrFail();
}

it('rejects a payroll period with month 13', function (): void {
    [$business] = hrfBusiness();
    hrfEmployee($business, 'E1');

    postJson("/businesses/{$business->getKey()}/hr/payroll", ['period' => '2026-13'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('period');

    expect(PayrollRun::query()->count())->toBe(0);
});

it('closes idempotently and posts a balanced accrual journal', function (): void {
    [$business, $owner] = hrfBusiness();
    $employee = hrfEmployee($business, 'E1', '3000', ['insurance_amount' => '275']);
    $run = hrfRun($business);

    post("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/close")->assertStatus(302);
    $closed = $run->fresh();
    expect($closed->status)->toBe(PayrollRun::STATUS_CLOSED)
        ->and($closed->closed_by)->toBe($owner->getKey())
        ->and($closed->journal_entry_id)->not->toBeNull();

    $journal = JournalEntry::query()->findOrFail($closed->journal_entry_id);
    $lines = $journal->lines()->get();
    $debit = $lines->sum(fn ($line): float => (float) $line->debit);
    $credit = $lines->sum(fn ($line): float => (float) $line->credit);
    expect($debit)->toBe(3000.0)->and($credit)->toBe(3000.0);

    $expense = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '5230')->firstOrFail();
    $payable = ChartOfAccount::query()->where('business_id', $business->getKey())->where('code', '2130')->firstOrFail();
    expect($lines->where('gl_account_id', $expense->getKey())->sum(fn ($line): float => (float) $line->debit))->toBe(3000.0)
        ->and($lines->where('gl_account_id', $payable->getKey())->sum(fn ($line): float => (float) $line->credit))->toBe(3000.0);

    $countAfterFirst = EmployeeTransaction::query()->where('payroll_run_id', $run->getKey())->count();

    // Second close: no duplicated money lines, no second journal.
    post("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/close")->assertStatus(302);
    expect(EmployeeTransaction::query()->where('payroll_run_id', $run->getKey())->count())->toBe($countAfterFirst)
        ->and(JournalEntry::query()->where('source_type', 'payroll_run')->count())->toBe(1);

    // Accrued Jan..Dec (12 x 3000) minus November's settled 3000.
    $standing = app(EmployeeLedger::class)->standing($employee->fresh());
    expect($standing['balance'])->toBe(33000.0);
});

it('refuses to close when the chart of accounts is not ready', function (): void {
    [$business] = hrfBusiness(withAccounting: false);
    hrfEmployee($business, 'E1');
    $run = hrfRun($business);

    postJson("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/close")
        ->assertStatus(422)
        ->assertJsonValidationErrors('run');

    expect($run->fresh()->status)->toBe(PayrollRun::STATUS_DRAFT)
        ->and(EmployeeTransaction::query()->count())->toBe(0);
});

it('refuses to close a run with a negative-net payslip', function (): void {
    [$business] = hrfBusiness();
    $employee = hrfEmployee($business, 'E1', '1000');
    EmployeeTransaction::query()->create([
        'business_id' => $business->getKey(),
        'employee_id' => $employee->getKey(),
        'type' => EmployeeTransaction::TYPE_ADVANCE,
        'transaction_date' => '2026-11-10',
        'amount' => '1500',
    ]);
    $run = hrfRun($business);
    expect((float) $run->payslips()->firstOrFail()->net)->toBe(-500.0);

    postJson("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/close")
        ->assertStatus(422)
        ->assertJsonValidationErrors('run');

    expect($run->fresh()->status)->toBe(PayrollRun::STATUS_DRAFT)
        ->and(EmployeeTransaction::query()->where('payroll_run_id', $run->getKey())->count())->toBe(0);
});

it('writes the leave allowance into the employee statement at close', function (): void {
    [$business] = hrfBusiness();
    $employee = hrfEmployee($business, 'E1', '3000', ['leave_days_per_month' => '2']);
    foreach (range(1, 30) as $day) {
        AttendanceRecord::query()->create([
            'business_id' => $business->getKey(),
            'employee_id' => $employee->getKey(),
            'date' => sprintf('2026-11-%02d', $day),
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]);
    }
    $run = hrfRun($business);
    $slip = $run->payslips()->firstOrFail();
    // 2 unused days at 3000/30 = 200 on top of the salary.
    expect((float) $slip->allowance_adjustment)->toBe(200.0)
        ->and((float) $slip->net)->toBe(3200.0);

    post("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/close")->assertStatus(302);

    $bonus = EmployeeTransaction::query()
        ->where('payroll_run_id', $run->getKey())
        ->where('type', EmployeeTransaction::TYPE_BONUS)
        ->firstOrFail();
    expect((float) $bonus->amount)->toBe(200.0);

    // Accrued 36000 + 200 allowance bonus - 3200 paid = 33000; the
    // allowance line is what keeps this from drifting by 200.
    expect(app(EmployeeLedger::class)->standing($employee->fresh())['balance'])->toBe(33000.0);
});

it('protects closed-run transactions and closed runs from deletion', function (): void {
    [$business] = hrfBusiness();
    $employee = hrfEmployee($business, 'E1');
    $run = hrfRun($business);
    post("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/close")->assertStatus(302);

    $line = EmployeeTransaction::query()->where('payroll_run_id', $run->getKey())->firstOrFail();
    delete("/businesses/{$business->getKey()}/hr/employees/{$employee->getKey()}/transactions/{$line->getKey()}")
        ->assertSessionHasErrors('transaction');
    expect(EmployeeTransaction::query()->whereKey($line->getKey())->exists())->toBeTrue();

    delete("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}")
        ->assertSessionHasErrors('run');
    expect(PayrollRun::query()->whereKey($run->getKey())->exists())->toBeTrue()
        ->and($run->payslips()->count())->toBe(1);

    // A manual movement can still be deleted.
    $manual = EmployeeTransaction::query()->create([
        'business_id' => $business->getKey(),
        'employee_id' => $employee->getKey(),
        'type' => EmployeeTransaction::TYPE_BONUS,
        'transaction_date' => '2026-12-01',
        'amount' => '50',
    ]);
    delete("/businesses/{$business->getKey()}/hr/employees/{$employee->getKey()}/transactions/{$manual->getKey()}")
        ->assertStatus(302);
    expect(EmployeeTransaction::query()->whereKey($manual->getKey())->exists())->toBeFalse();
});

it('deletes a draft run with its payslips', function (): void {
    [$business] = hrfBusiness();
    hrfEmployee($business, 'E1');
    $run = hrfRun($business);

    delete("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}")->assertStatus(302);

    expect(PayrollRun::query()->whereKey($run->getKey())->exists())->toBeFalse()
        ->and(DB::table('payslips')->where('payroll_run_id', $run->getKey())->count())->toBe(0);
});

it('enforces tenant isolation with composite foreign keys', function (): void {
    [$business] = hrfBusiness();
    [$other] = hrfBusiness();
    $employee = hrfEmployee($business, 'E1');

    expect(fn () => DB::table('employee_transactions')->insert([
        'business_id' => $other->getKey(),
        'employee_id' => $employee->getKey(),
        'type' => 'bonus',
        'transaction_date' => '2026-11-01',
        'amount' => '10',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('archives employees instead of cascading their history away', function (): void {
    [$business] = hrfBusiness();
    $employee = hrfEmployee($business, 'E1');
    EmployeeTransaction::query()->create([
        'business_id' => $business->getKey(),
        'employee_id' => $employee->getKey(),
        'type' => EmployeeTransaction::TYPE_BONUS,
        'transaction_date' => '2026-11-01',
        'amount' => '10',
    ]);

    $employee->delete();
    expect(Employee::query()->whereKey($employee->getKey())->exists())->toBeFalse()
        ->and(Employee::withTrashed()->whereKey($employee->getKey())->exists())->toBeTrue()
        ->and(EmployeeTransaction::query()->where('employee_id', $employee->getKey())->count())->toBe(1);

    expect(fn () => $employee->forceDelete())->toThrow(QueryException::class);
});

it('gates HR behind hr permissions, not parties.manage', function (): void {
    [$business] = hrfBusiness();
    hrfEmployee($business, 'E1');

    $cashier = actingAsOwner();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);
    get("/businesses/{$business->getKey()}/hr/employees")->assertStatus(403);
    get("/businesses/{$business->getKey()}/hr/payroll")->assertStatus(403);

    $accountant = actingAsOwner();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);
    actingAs($accountant);
    get("/businesses/{$business->getKey()}/hr/employees")->assertStatus(200);
    // Accountant runs payroll and edits employee master data
    // (Hady, 13 Dec 2026).
    postJson("/businesses/{$business->getKey()}/hr/employees", [
        'name' => 'By Accountant', 'salary' => 100,
    ])->assertStatus(302);
    expect(Employee::query()->where('business_id', $business->getKey())->where('name', 'By Accountant')->exists())->toBeTrue();

    $manager = actingAsOwner();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);
    actingAs($manager);
    get("/businesses/{$business->getKey()}/hr/employees")->assertStatus(200);

    expect(RoleTemplates::catalog())->toHaveKeys(['hr.view', 'hr.manage', 'hr.payroll'])
        ->and(RoleTemplates::templates()[RoleTemplates::TEMPLATE_OWNER])
        ->toContain('hr.view', 'hr.manage', 'hr.payroll')
        ->and(RoleTemplates::templates()[RoleTemplates::TEMPLATE_MANAGER])
        ->toContain('hr.view', 'hr.manage', 'hr.payroll')
        ->and(RoleTemplates::templates()[RoleTemplates::TEMPLATE_ACCOUNTANT])
        ->toContain('hr.view', 'hr.manage', 'hr.payroll')
        ->and(RoleTemplates::templates()[RoleTemplates::TEMPLATE_CASHIER])
        ->not->toContain('hr.view');
});

it('prorates weekly and daily salaries and stops at end of service', function (): void {
    [$business] = hrfBusiness();
    $calculator = app(PayrollCalculator::class);

    $weekly = hrfEmployee($business, 'W1', '700', ['salary_cycle' => Employee::CYCLE_WEEKLY]);
    expect((float) $calculator->compute($weekly, '2026-11')['basic'])
        ->toBe(round(700 * 52 / 12, 2));

    $daily = hrfEmployee($business, 'D1', '100', ['salary_cycle' => Employee::CYCLE_DAILY]);
    expect((float) $calculator->compute($daily, '2026-11')['basic'])->toBe(3000.0);

    $leaver = hrfEmployee($business, 'L1', '3000', ['end_date' => '2026-11-15']);
    expect((float) $calculator->compute($leaver, '2026-11')['basic'])->toBe(1500.0)
        ->and((float) $calculator->compute($leaver, '2026-12')['basic'])->toBe(0.0);

    $joiner = hrfEmployee($business, 'J1', '3000', ['hire_date' => '2026-11-16']);
    expect((float) $calculator->compute($joiner, '2026-11')['basic'])->toBe(1500.0);

    // Ledger accrual stops at the end-of-service month.
    $ledger = app(EmployeeLedger::class);
    expect($ledger->accruedMonths($leaver))->toBe(11);
});

it('rejects a duplicate national id in the same business', function (): void {
    [$business] = hrfBusiness();
    hrfEmployee($business, 'E1', '3000', ['national_id' => '29001011234567']);

    postJson("/businesses/{$business->getKey()}/hr/employees", [
        'name' => 'Second', 'salary' => 1000, 'national_id' => '29001011234567',
    ])->assertStatus(422)->assertJsonValidationErrors('national_id');
});

it('generates employee codes past archived employees without collision', function (): void {
    [$business] = hrfBusiness();
    $first = hrfEmployee($business, 'EMP-0001');
    $second = hrfEmployee($business, 'EMP-0002');
    $second->delete();

    post("/businesses/{$business->getKey()}/hr/employees", [
        'name' => 'Third', 'salary' => 1000,
    ])->assertStatus(302);

    expect(Employee::query()->where('name', 'Third')->firstOrFail()->code)->toBe('EMP-0003')
        ->and($first->code)->toBe('EMP-0001');
});

it('saves attendance atomically and rejects checkout before checkin', function (): void {
    [$business] = hrfBusiness();
    $employee = hrfEmployee($business, 'E1');

    // One valid row + one foreign employee: nothing is saved.
    postJson("/businesses/{$business->getKey()}/hr/attendance", [
        'date' => '2026-12-08',
        'records' => [
            ['employee_id' => $employee->getKey(), 'status' => 'present'],
            ['employee_id' => 999999, 'status' => 'present'],
        ],
    ])->assertStatus(422);
    expect(AttendanceRecord::query()->count())->toBe(0);

    postJson("/businesses/{$business->getKey()}/hr/attendance", [
        'date' => '2026-12-08',
        'records' => [[
            'employee_id' => $employee->getKey(), 'status' => 'present',
            'check_in' => '17:00', 'check_out' => '09:00',
        ]],
    ])->assertStatus(422);
    expect(AttendanceRecord::query()->count())->toBe(0);

    postJson("/businesses/{$business->getKey()}/hr/attendance", [
        'date' => '2026-12-08',
        'records' => [[
            'employee_id' => $employee->getKey(), 'status' => 'present',
            'check_in' => '09:00', 'check_out' => '17:00',
        ]],
    ])->assertStatus(302);
    $record = AttendanceRecord::query()->firstOrFail();
    expect($record->check_in)->toBe('09:00')->and($record->check_out)->toBe('17:00');

    // Re-saving the same day updates in place.
    postJson("/businesses/{$business->getKey()}/hr/attendance", [
        'date' => '2026-12-08',
        'records' => [['employee_id' => $employee->getKey(), 'status' => 'absent']],
    ])->assertStatus(302);
    expect(AttendanceRecord::query()->count())->toBe(1)
        ->and(AttendanceRecord::query()->firstOrFail()->status)->toBe('absent');
});

it('rejects overlapping leave and batches balances in one query', function (): void {
    [$business] = hrfBusiness();
    $employee = hrfEmployee($business, 'E1', '3000', ['leave_days_per_year' => '21.5']);
    $other = hrfEmployee($business, 'E2', '3000', ['leave_days_per_year' => '15']);

    postJson("/businesses/{$business->getKey()}/hr/leaves", [
        'employee_id' => $employee->getKey(), 'type' => 'annual',
        'start_date' => '2026-12-14', 'end_date' => '2026-12-16',
    ])->assertStatus(302);

    postJson("/businesses/{$business->getKey()}/hr/leaves", [
        'employee_id' => $employee->getKey(), 'type' => 'annual',
        'start_date' => '2026-12-16', 'end_date' => '2026-12-18',
    ])->assertStatus(422);

    $leave = LeaveRequest::query()->firstOrFail();
    post("/businesses/{$business->getKey()}/hr/leaves/{$leave->getKey()}/approve")->assertStatus(302);

    DB::enableQueryLog();
    $summaries = app(LeaveBalance::class)->summariesFor([$employee, $other], 2026);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBe(1)
        ->and($summaries[(int) $employee->getKey()]['used'])->toBe(3.0)
        ->and($summaries[(int) $employee->getKey()]['remaining'])->toBe(18.5)
        ->and($summaries[(int) $other->getKey()]['remaining'])->toBe(15.0);
});

it('keeps HR migrations re-runnable after a partial failure', function (): void {
    hrfBusiness();

    // Re-running up() on an already-migrated database must not die
    // on duplicate tables/columns (the MySQL implicit-commit trap).
    foreach ([
        '2026_12_12_000001_create_employees_tables',
        '2026_12_12_000002_create_payroll_and_leave_tables',
        '2026_12_12_000003_add_employee_pay_fields',
        '2026_12_12_000004_create_attendance_records',
        '2026_12_12_000005_add_leave_allowance',
        '2026_12_12_000006_prorate_leave_allowance',
        '2026_12_12_000008_hr_permissions',
    ] as $name) {
        $migration = require database_path("migrations/{$name}.php");
        $migration->up();
    }

    expect(Schema::hasColumn('employees', 'deleted_at'))->toBeTrue()
        ->and(Schema::hasColumn('payroll_runs', 'closed_by'))->toBeTrue()
        ->and(Schema::hasColumn('payroll_runs', 'journal_entry_id'))->toBeTrue();
});
