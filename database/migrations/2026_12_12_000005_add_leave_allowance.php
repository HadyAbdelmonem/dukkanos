<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly leave allowance (HR, Dec 2026).
 *
 * The owner's rule: each employee may be absent a set number of days a
 * month. Days he did not use come back as a bonus, days beyond the
 * allowance are deducted, both at salary ÷ days in that month. Zero
 * allowance means the employee has none and nothing is worked out.
 *
 * Columns are guarded individually so a re-run after a partial
 * MySQL failure does not die on duplicates. (Reviewed Dec 13: no
 * foreign keys here, so no ordering hazard; the only defect was the
 * missing idempotency guards.)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'leave_days_per_month')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->decimal('leave_days_per_month', 8, 2)->default(0)->after('leave_days_per_year');
            });
        }

        if (! Schema::hasColumn('payslips', 'allowance_days')) {
            Schema::table('payslips', function (Blueprint $table): void {
                $table->decimal('allowance_days', 8, 2)->default(0)->after('absence_deduction');
            });
        }

        if (! Schema::hasColumn('payslips', 'day_rate')) {
            Schema::table('payslips', function (Blueprint $table): void {
                $table->decimal('day_rate', 18, 4)->default(0)->after('allowance_days');
            });
        }

        if (! Schema::hasColumn('payslips', 'allowance_adjustment')) {
            Schema::table('payslips', function (Blueprint $table): void {
                // Signed: positive pays unused days back, negative
                // deducts days beyond the allowance.
                $table->decimal('allowance_adjustment', 18, 4)->default(0)->after('day_rate');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->addCheck('employees', 'employees_leave_month_nonnegative', 'leave_days_per_month >= 0');
            $this->addCheck('payslips', 'payslips_allowance_nonnegative', 'allowance_days >= 0 AND day_rate >= 0');
        }

    }

    public function down(): void
    {
        foreach (['allowance_days', 'day_rate', 'allowance_adjustment'] as $column) {
            if (Schema::hasColumn('payslips', $column)) {
                Schema::table('payslips', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }

        if (Schema::hasColumn('employees', 'leave_days_per_month')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->dropColumn('leave_days_per_month');
            });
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
