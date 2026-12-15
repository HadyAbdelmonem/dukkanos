<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll runs, payslips and leave (HR, Dec 2026).
 *
 * A payroll run is one month for the whole shop. It holds one payslip
 * per employee, and closing it posts the money into the employee
 * statement and the general ledger so what was calculated, what was
 * paid and what the books show never drift.
 *
 * Order matters on MySQL/InnoDB: payroll_runs is created BEFORE the
 * foreign key that references it (the original order failed with
 * errno 150 and, DDL committing implicitly, left the added employee
 * columns behind so a re-run died on duplicates). Every step here is
 * guarded by hasTable/hasColumn, so the migration is safe to re-run
 * after a partial failure.
 *
 * Tenant isolation is database-enforced with composite foreign keys
 * (business_id, employee_id) and (business_id, payroll_run_id); the
 * payslip's period is tied to its run by a three-column composite
 * key so the copy can never diverge. Payslips and employee
 * transactions restrict run deletion: a closed run cannot be deleted
 * out from under its money lines.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. The referenced table first.
        if (! Schema::hasTable('payroll_runs')) {
            Schema::create('payroll_runs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->string('period', 7);
                $table->enum('status', ['draft', 'closed'])->default('draft');
                $table->unsignedInteger('employees_count')->default(0);
                $table->decimal('gross_total', 18, 4)->default(0);
                $table->decimal('insurance_total', 18, 4)->default(0);
                $table->decimal('employer_insurance_total', 18, 4)->default(0);
                $table->decimal('tax_total', 18, 4)->default(0);
                // Signed: a draft may hold a negative-net payslip;
                // closing refuses it instead of the column hiding it.
                $table->decimal('net_total', 18, 4)->default(0);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'period']);
                // Targets of the composite foreign keys below.
                $table->unique(['business_id', 'id']);
                $table->unique(['business_id', 'id', 'period']);
                $table->index(['business_id', 'status', 'period'], 'payroll_runs_biz_status_idx');
            });
        }

        // 2. Employee end-of-service columns, one guard each so a
        // half-applied earlier attempt does not block the re-run.
        if (! Schema::hasColumn('employees', 'end_date')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->date('end_date')->nullable()->after('hire_date');
            });
        }
        if (! Schema::hasColumn('employees', 'termination_reason')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->string('termination_reason')->nullable()->after('status');
            });
        }
        if (! Schema::hasColumn('employees', 'gratuity_eligible')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->boolean('gratuity_eligible')->default(false)->after('termination_reason');
            });
        }

        // 3. Now the link from employee money lines to their run.
        // Restrict, not nullOnDelete: deleting a run must never leave
        // orphan payment/insurance/tax lines on a statement.
        if (! Schema::hasColumn('employee_transactions', 'payroll_run_id')) {
            Schema::table('employee_transactions', function (Blueprint $table): void {
                $table->unsignedBigInteger('payroll_run_id')->nullable()->after('created_by');
                $table->foreign(['business_id', 'payroll_run_id'])
                    ->references(['business_id', 'id'])
                    ->on('payroll_runs')
                    ->restrictOnDelete();
                $table->index('payroll_run_id');
            });
        }

        if (! Schema::hasTable('payslips')) {
            Schema::create('payslips', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('payroll_run_id');
                $table->unsignedBigInteger('employee_id');
                $table->string('period', 7);
                $table->decimal('basic', 18, 4)->default(0);
                $table->decimal('bonuses', 18, 4)->default(0);
                $table->decimal('advances', 18, 4)->default(0);
                $table->decimal('deductions', 18, 4)->default(0);
                $table->decimal('absence_days', 8, 2)->default(0);
                $table->decimal('absence_deduction', 18, 4)->default(0);
                $table->decimal('gross', 18, 4)->default(0);
                $table->decimal('insurance_employee', 18, 4)->default(0);
                $table->decimal('insurance_employer', 18, 4)->default(0);
                $table->decimal('tax', 18, 4)->default(0);
                $table->decimal('net', 18, 4)->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();

                // The period copy is bound to the run's own period.
                $table->foreign(['business_id', 'payroll_run_id', 'period'])
                    ->references(['business_id', 'id', 'period'])
                    ->on('payroll_runs')
                    ->restrictOnDelete();
                $table->foreign(['business_id', 'employee_id'])
                    ->references(['business_id', 'id'])
                    ->on('employees')
                    ->restrictOnDelete();
                $table->unique(['payroll_run_id', 'employee_id']);
                $table->index(['business_id', 'period']);
            });
        }

        if (! Schema::hasTable('leave_requests')) {
            Schema::create('leave_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('employee_id');
                $table->enum('type', ['annual', 'unpaid', 'sick'])->default('annual');
                $table->date('start_date');
                $table->date('end_date');
                $table->decimal('days', 8, 2)->default(0);
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                $table->text('reason')->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();

                $table->foreign(['business_id', 'employee_id'])
                    ->references(['business_id', 'id'])
                    ->on('employees')
                    ->restrictOnDelete();
                $table->index(['business_id', 'employee_id', 'status'], 'leave_req_biz_emp_status_idx');
                $table->index(['business_id', 'start_date', 'end_date'], 'leave_req_biz_dates_idx');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            $this->addCheck('payroll_runs', 'payroll_runs_period_valid', 'LENGTH(period) = 7 AND SUBSTRING(period, 5, 1) = \'-\' AND CAST(SUBSTRING(period, 6, 2) AS UNSIGNED) BETWEEN 1 AND 12');
            $this->addCheck('employees', 'employees_end_after_hire', 'end_date IS NULL OR hire_date IS NULL OR end_date >= hire_date');
            $this->addCheck('leave_requests', 'leave_requests_date_order', 'end_date >= start_date');
            $this->addCheck('leave_requests', 'leave_requests_days_positive', 'days > 0');
            $this->addCheck('payroll_runs', 'payroll_runs_totals_nonnegative', 'gross_total >= 0 AND insurance_total >= 0 AND employer_insurance_total >= 0 AND tax_total >= 0');
            $this->addCheck('payslips', 'payslips_components_nonnegative', 'basic >= 0 AND bonuses >= 0 AND advances >= 0 AND deductions >= 0 AND absence_days >= 0 AND absence_deduction >= 0 AND gross >= 0 AND insurance_employee >= 0 AND insurance_employer >= 0 AND tax >= 0');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('payslips');

        if (Schema::hasColumn('employee_transactions', 'payroll_run_id')) {
            Schema::table('employee_transactions', function (Blueprint $table): void {
                $table->dropForeign(['business_id', 'payroll_run_id']);
                $table->dropColumn('payroll_run_id');
            });
        }

        Schema::dropIfExists('payroll_runs');

        foreach (['end_date', 'termination_reason', 'gratuity_eligible'] as $column) {
            if (Schema::hasColumn('employees', $column)) {
                Schema::table('employees', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }

    /** Add a MySQL check constraint once; re-runs stay harmless. */
    private function addCheck(string $table, string $name, string $expression): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $exists = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $name)
            ->exists();

        if (! $exists) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }
};
