<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly leave allowance (HR, Dec 2026).
 *
 * The owner's rule: each employee may be absent a set number of days a
 * month. Days he did not use come back as a bonus, days beyond the
 * allowance are deducted, both at salary ÷ days in that month. Zero
 * allowance means the employee has none and nothing is worked out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->unsignedInteger('leave_days_per_month')->default(0)->after('leave_days_per_year');
        });

        Schema::table('payslips', function (Blueprint $table): void {
            $table->decimal('allowance_days', 8, 2)->default(0)->after('absence_deduction');
            $table->decimal('day_rate', 18, 4)->default(0)->after('allowance_days');
            $table->decimal('allowance_adjustment', 18, 4)->default(0)->after('day_rate');
        });
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table): void {
            $table->dropColumn(['allowance_days', 'day_rate', 'allowance_adjustment']);
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn('leave_days_per_month');
        });
    }
};
