<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Retention period (in years) for accounting records and the personal
// data inside them (F12.10, PDPL). The default (5) is a default, not
// a legal opinion — the correct Egyptian retention period is for
// legal counsel to confirm (E12.8).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->smallInteger('data_retention_years')->default(5)->after('print_logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn('data_retention_years');
        });
    }
};
