<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The Drive release-gate approval (F12.12, E12.22): the reference
// to Google's written approval document. The gate needs BOTH the
// deploy switch (BACKUP_DRIVE_ENABLED) AND a non-empty reference
// recorded here — either one alone still refuses.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->text('drive_approval_ref')->nullable()->after('backup_retention_monthly');
            $table->dateTime('drive_approval_recorded_at')->nullable()->after('drive_approval_ref');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn(['drive_approval_ref', 'drive_approval_recorded_at']);
        });
    }
};
