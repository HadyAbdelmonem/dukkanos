<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Employee custody settings (F9.7, E9.11/E9.12): the per-employee
// issue limits (null = no limit) and the age at which an open
// custody counts as old (default 30 days) for the old-custody
// alert on the index.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->decimal('employee_custody_limit', 18, 4)->nullable()->after('collection_block_overdue_days');
            $table->decimal('employee_advance_limit', 18, 4)->nullable()->after('employee_custody_limit');
            $table->unsignedInteger('old_custody_alert_days')->default(30)->after('employee_advance_limit');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn(['employee_custody_limit', 'employee_advance_limit', 'old_custody_alert_days']);
        });
    }
};
