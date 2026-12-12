<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prorated leave allowance (HR, Dec 2026).
 *
 * The owner's rule: the monthly allowed days are earned by attendance,
 * not granted for the whole month. Allowed = monthly figure × (days
 * attended ÷ days in the month), rounded to whole days. The payslip
 * keeps both numbers so the printed sheet shows the working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payslips', function (Blueprint $table): void {
            $table->decimal('allowance_monthly', 8, 2)->default(0)->after('absence_deduction');
            $table->decimal('attended_days', 8, 2)->default(0)->after('allowance_monthly');
        });
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table): void {
            $table->dropColumn(['allowance_monthly', 'attended_days']);
        });
    }
};
