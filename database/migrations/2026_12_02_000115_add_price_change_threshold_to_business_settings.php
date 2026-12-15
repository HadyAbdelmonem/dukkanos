<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.6: the configurable % threshold at
// which a purchase-price change is
// flagged (the F7.6 intelligence).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->decimal('price_change_threshold_percent', 5, 2)->default('5.00')->after('approval_threshold_amount');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn('price_change_threshold_percent');
        });
    }
};
