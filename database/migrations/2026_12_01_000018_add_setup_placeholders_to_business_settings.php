<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * First-run wizard placeholders (F2.8). Warehouses (F6) and
     * cash accounts (Phase 5) do not exist yet, so the wizard
     * records the intended names here as real user input.
     * Contract for later features: F6 seeds the first warehouse
     * from `first_warehouse_name` when a business has no
     * warehouse yet; Phase 5 seeds the first cash account from
     * `first_cashbox_name` the same way. After that these columns
     * are informational — the real records own their names.
     */
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->string('first_warehouse_name')->nullable()->after('approval_threshold_amount');
            $table->string('first_cashbox_name')->nullable()->after('first_warehouse_name');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn(['first_warehouse_name', 'first_cashbox_name']);
        });
    }
};
