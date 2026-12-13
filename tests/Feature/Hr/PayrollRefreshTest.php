<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeTransaction;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\Payslip;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-09 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User} */
function prfBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    // Closing a run posts its accrual journal, so the business needs
    // the chart, mappings and periods a real business is seeded with.
    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    actingAs($owner);

    return [$business, $owner];
}

function prfEmployee(Business $business, string $code, string $name, string $salary, string $hire = '2026-01-01'): Employee
{
    return Employee::query()->create([
        'business_id' => $business->getKey(),
        'code' => $code,
        'name' => $name,
        'hire_date' => $hire,
        'salary' => $salary,
        'insurance_amount' => '0',
        'leave_days_per_month' => '0',
        'status' => Employee::STATUS_ACTIVE,
    ]);
}

function prfRun(Business $business, string $period = '2026-11'): PayrollRun
{
    postJson("/businesses/{$business->getKey()}/hr/payroll", ['period' => $period])->assertStatus(302);

    return PayrollRun::query()
        ->where('business_id', $business->getKey())
        ->where('period', $period)
        ->firstOrFail();
}

it('adds a payslip for an employee who became eligible after the run was created', function (): void {
    [$business] = prfBusiness();
    prfEmployee($business, 'E1', 'Ahmed', '3000');
    $run = prfRun($business);

    expect($run->payslips()->count())->toBe(1);

    prfEmployee($business, 'E2', 'Mona', '4000', '2026-11-05');

    post("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/refresh")->assertStatus(302);

    // Mona was hired on Nov 5, so her basic prorates to 26/30 of
    // 4000 = 3466.67; Ahmed's full month is 3000.
    expect($run->fresh()->payslips()->count())->toBe(2)
        ->and((int) $run->fresh()->employees_count)->toBe(2)
        ->and((float) $run->fresh()->gross_total)->toBe(6466.67);
});

it('keeps the typed absence, deduction, insurance and tax while refreshing live numbers', function (): void {
    [$business] = prfBusiness();
    $employee = prfEmployee($business, 'E1', 'Ahmed', '3000');
    $run = prfRun($business);
    $slip = $run->payslips()->firstOrFail();

    post("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/payslips/{$slip->getKey()}", [
        '_method' => 'PATCH',
        'absence_days' => 2,
        'absence_deduction' => 100,
        'insurance' => 275,
        'tax' => 40,
    ])->assertStatus(302);

    $typed = $slip->fresh();
    expect((float) $typed->absence_days)->toBe(2.0)
        ->and((float) $typed->absence_deduction)->toBe(100.0)
        ->and((float) $typed->insurance_employee)->toBe(275.0)
        ->and((float) $typed->tax)->toBe(40.0);

    // A bonus arrives after the payslip was typed.
    EmployeeTransaction::query()->create([
        'business_id' => $business->getKey(),
        'employee_id' => $employee->getKey(),
        'type' => EmployeeTransaction::TYPE_BONUS,
        'transaction_date' => '2026-11-20',
        'amount' => '250',
    ]);

    post("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/refresh")->assertStatus(302);

    $after = $slip->fresh();
    expect((float) $after->bonuses)->toBe(250.0)
        ->and((float) $after->absence_days)->toBe(2.0)
        ->and((float) $after->absence_deduction)->toBe(100.0)
        ->and((float) $after->insurance_employee)->toBe(275.0)
        ->and((float) $after->tax)->toBe(40.0)
        ->and((float) $after->net)->toBe(round(3000 + 250 - 100 - 275 - 40, 2));
});

it('refreshes attendance into the leave allowance and stays idempotent', function (): void {
    [$business] = prfBusiness();
    $employee = prfEmployee($business, 'E1', 'Ahmed', '3000');
    $employee->update(['leave_days_per_month' => '2']);
    $run = prfRun($business);

    foreach ([2, 3, 4, 5] as $day) {
        AttendanceRecord::query()->create([
            'business_id' => $business->getKey(),
            'employee_id' => $employee->getKey(),
            'date' => sprintf('2026-11-%02d', $day),
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]);
    }

    post("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/refresh")->assertStatus(302);
    $first = $run->payslips()->firstOrFail()->fresh();
    expect((float) $first->attended_days)->toBe(4.0);

    post("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/refresh")->assertStatus(302);
    $second = $run->payslips()->firstOrFail()->fresh();

    expect($run->fresh()->payslips()->count())->toBe(1)
        ->and((float) $second->attended_days)->toBe(4.0)
        ->and((float) $second->net)->toBe((float) $first->net);
});

it('refuses to refresh a closed run', function (): void {
    [$business] = prfBusiness();
    prfEmployee($business, 'E1', 'Ahmed', '3000');
    $run = prfRun($business);

    post("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/close")->assertStatus(302);
    $closed = $run->fresh();
    expect($closed->status)->toBe(PayrollRun::STATUS_CLOSED);

    $before = (float) $closed->net_total;

    post("/businesses/{$business->getKey()}/hr/payroll/{$run->getKey()}/refresh")->assertStatus(403);

    expect((float) $run->fresh()->net_total)->toBe($before)
        ->and($run->fresh()->status)->toBe(PayrollRun::STATUS_CLOSED)
        ->and(Payslip::query()->where('payroll_run_id', $run->getKey())->count())->toBe(1);
});
