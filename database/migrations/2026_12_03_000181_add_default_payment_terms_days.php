<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Default credit payment terms for new customers (F9.6 patch,
// 3 Dec 2026): a new credit customer is created with 7 days unless
// explicit terms are given; the default is configurable in business
// settings. The customers table keeps its own default 0 — the
// application default lives here, not in the column.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->unsignedInteger('default_payment_terms_days')->default(7)->after('old_custody_alert_days');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn('default_payment_terms_days');
        });
    }
};
