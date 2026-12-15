<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// VAT settings (F3.9). VAT is OFF by default (Phase 0
// gate): nothing charges tax until the owner enables it
// and configures a rate. The business default tax class
// is exempt; prices are exclusive by default.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->boolean('vat_enabled')->default(false)->after('approval_threshold_amount');
            $table->string('default_tax_class', 20)->default('exempt')->after('vat_enabled');
            $table->boolean('tax_inclusive')->default(false)->after('default_tax_class');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn(['vat_enabled', 'default_tax_class', 'tax_inclusive']);
        });
    }
};
