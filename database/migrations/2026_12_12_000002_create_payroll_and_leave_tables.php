<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll runs, payslips and leave (HR, Dec 2026).
 *
 * A payroll run is one month for the whole shop. It holds one payslip
 * per employee, and closing it posts the money into the employee
 * statement so what was calculated and what was paid never drift.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->date('end_date')->nullable()->after('hire_date');
            $table->string('termination_reason')->nullable()->after('status');
            $table->boolean('gratuity_eligible')->default(false)->after('termination_reason');
        });

        Schema::table('employee_transactions', function (Blueprint $table): void {
            // A payroll run writes the payment, the insurance and the tax
            // lines; the link lets the run be reversed as one action.
            $table->foreignId('payroll_run_id')->nullable()->after('created_by')
                ->constrained('payroll_runs')->nullOnDelete();
        });

        Schema::create('payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7);
            $table->string('status')->default('draft');
            $table->unsignedInteger('employees_count')->default(0);
            $table->decimal('gross_total', 18, 4)->default(0);
            $table->decimal('insurance_total', 18, 4)->default(0);
            $table->decimal('employer_insurance_total', 18, 4)->default(0);
            $table->decimal('tax_total', 18, 4)->default(0);
            $table->decimal('net_total', 18, 4)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'period']);
        });

        Schema::create('payslips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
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

            $table->unique(['payroll_run_id', 'employee_id']);
            $table->index(['business_id', 'period']);
        });

        Schema::create('leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('type')->default('annual');
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('days', 8, 2)->default(0);
            $table->string('status')->default('pending');
            $table->text('reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'employee_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('payslips');

        Schema::table('employee_transactions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payroll_run_id');
        });

        Schema::dropIfExists('payroll_runs');

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn(['end_date', 'termination_reason', 'gratuity_eligible']);
        });
    }
};
