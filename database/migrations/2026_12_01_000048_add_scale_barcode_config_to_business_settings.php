<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Scale barcode config (F3.10): one JSON column on
// business_settings. The shape is owned by
// ScaleBarcodeConfig (prefixes, item-code length /
// position, value field, decimals, check-digit flag).
// Null means "defaults".
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->json('scale_barcode_config')->nullable()->after('tax_inclusive');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn('scale_barcode_config');
        });
    }
};
