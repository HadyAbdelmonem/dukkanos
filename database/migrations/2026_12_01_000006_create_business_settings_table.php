<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Business settings (F2.3). One row per business. Defaults are the
     * Phase 0 §6 confirmed values: EGP, Africa/Cairo, fiscal year
     * starting 01-01 (OPEN — owner/accountant to confirm before
     * Phase 4), negative stock disallowed, returns linked to the
     * original invoice, shortages default to business loss, rounding
     * half-up per line. `approval_threshold_amount` is null until the
     * owner sets it (OPEN — before Phase 8).
     */
    public function up(): void
    {
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained('businesses')->cascadeOnDelete();
            $table->string('currency', 3)->default('EGP');
            $table->string('timezone')->default('Africa/Cairo');
            $table->string('fiscal_year_start', 5)->default('01-01');
            $table->boolean('negative_stock_allowed')->default(false);
            $table->string('return_policy')->default('linked_only');
            $table->string('shortage_policy')->default('business_loss');
            $table->string('rounding_mode')->default('half_up');
            $table->decimal('approval_threshold_amount', 18, 4)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_settings');
    }
};
