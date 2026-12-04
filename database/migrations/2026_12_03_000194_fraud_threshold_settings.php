<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F10.6 anti-fraud thresholds (configurable, D4): the high-discount
 * percent, the cash-variance amount, and the after-hours window.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->integer('fraud_high_discount_percent')->default(20);
            $table->decimal('fraud_cash_variance_amount', 18, 4)->default('50.0000');
            $table->string('fraud_after_hours_start', 5)->default('08:00');
            $table->string('fraud_after_hours_end', 5)->default('22:00');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'fraud_high_discount_percent',
                'fraud_cash_variance_amount',
                'fraud_after_hours_start',
                'fraud_after_hours_end',
            ]);
        });
    }
};
