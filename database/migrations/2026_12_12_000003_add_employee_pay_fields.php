<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pay fields the owner fills himself (HR, Dec 2026).
 *
 * The owner's rule: nothing is assumed. The monthly insurance amount
 * and the yearly leave days are numbers he enters per employee; the
 * law's figures are only shown beside the field as a reference. Tax
 * is deliberately NOT an employee field — it is typed per payslip.
 * Leave days are decimal so a half day can be recorded.
 *
 * Every column is guarded so the migration can be re-run after a
 * partial failure on MySQL (implicit DDL commits).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'insurance_amount')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->decimal('insurance_amount', 18, 4)->default(0)->after('salary');
            });
        }

        if (! Schema::hasColumn('employees', 'leave_days_per_year')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->decimal('leave_days_per_year', 8, 2)->default(0)->after('insurance_amount');
            });
        }

        if (! Schema::hasColumn('payslips', 'insurance_from_employee')) {
            Schema::table('payslips', function (Blueprint $table): void {
                // The amount the owner typed is deducted from the
                // employee's net by the calculator, so existing rows
                // with an insurance amount are employee-paid; rows
                // with no insurance get an explicit false instead of
                // a retroactive default claiming otherwise.
                $table->boolean('insurance_from_employee')->default(false)->after('insurance_employer');
            });

            DB::table('payslips')
                ->where('insurance_employee', '>', 0)
                ->update(['insurance_from_employee' => true]);
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->addCheck('employees', 'employees_pay_fields_nonnegative', 'insurance_amount >= 0 AND leave_days_per_year >= 0');
        }

    }

    public function down(): void
    {
        foreach (['payslips' => 'insurance_from_employee'] as $table => $column) {
            if (Schema::hasColumn($table, $column)) {
                Schema::table($table, function (Blueprint $blueprint) use ($column): void {
                    $blueprint->dropColumn($column);
                });
            }
        }

        foreach (['insurance_amount', 'leave_days_per_year'] as $column) {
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
