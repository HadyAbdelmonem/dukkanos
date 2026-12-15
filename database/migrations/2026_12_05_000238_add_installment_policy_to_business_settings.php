<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F15.1: the per-business installment late-fee policy (D2) —
// both 0 by default (no interest, no fees until Hady approves
// a policy).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->decimal('late_fee_percent', 5, 2)->default('0.00')->after('collection_block_overdue_days');
            $table->unsignedInteger('late_fee_grace_days')->default(0)->after('late_fee_percent');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn(['late_fee_percent', 'late_fee_grace_days']);
        });
    }
};
