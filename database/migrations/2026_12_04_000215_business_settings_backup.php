<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Backup settings (F12.11): the enable switch + the pause marker +
// the retention limits (defaults 24 hourly / 30 daily / 12 monthly).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->boolean('backups_enabled')->default(true)->after('data_retention_years');
            $table->dateTime('backups_paused_at')->nullable()->after('backups_enabled');
            $table->smallInteger('backup_retention_hourly')->default(24)->after('backups_paused_at');
            $table->smallInteger('backup_retention_daily')->default(30)->after('backup_retention_hourly');
            $table->smallInteger('backup_retention_monthly')->default(12)->after('backup_retention_daily');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'backups_enabled',
                'backups_paused_at',
                'backup_retention_hourly',
                'backup_retention_daily',
                'backup_retention_monthly',
            ]);
        });
    }
};
