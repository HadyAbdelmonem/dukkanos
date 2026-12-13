<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prorated leave allowance (HR, Dec 2026).
 *
 * The owner's rule: the monthly allowed days are earned by attendance,
 * not granted for the whole month. Allowed = monthly figure × (days
 * attended ÷ days in the month), rounded to whole days. The payslip
 * keeps both numbers so the printed sheet shows the working.
 *
 * Columns are guarded individually so a re-run after a partial
 * MySQL failure does not die on duplicates. (Reviewed Dec 13: no
 * foreign keys here, so no ordering hazard.)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payslips', 'allowance_monthly')) {
            Schema::table('payslips', function (Blueprint $table): void {
                $table->decimal('allowance_monthly', 8, 2)->default(0)->after('absence_deduction');
            });
        }

        if (! Schema::hasColumn('payslips', 'attended_days')) {
            Schema::table('payslips', function (Blueprint $table): void {
                $table->decimal('attended_days', 8, 2)->default(0)->after('allowance_monthly');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->addCheck('payslips', 'payslips_prorate_nonnegative', 'allowance_monthly >= 0 AND attended_days >= 0');
        }

    }

    public function down(): void
    {
        foreach (['allowance_monthly', 'attended_days'] as $column) {
            if (Schema::hasColumn('payslips', $column)) {
                Schema::table('payslips', function (Blueprint $table) use ($column): void {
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
