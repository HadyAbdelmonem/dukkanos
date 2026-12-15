<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Per-product tax class (F3.9): standard / exempt /
// zero_rated. Default exempt — VAT is off by default
// (Phase 0 gate). Zero-rated is stored distinctly from
// exempt: both charge 0, but zero-rated sales remain
// VAT-relevant for returns/reporting (Phase 13).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('tax_class', 20)->default('exempt')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('tax_class');
        });
    }
};
