<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.5: the price-protection policy for a
// business. below_cost_policy governs a
// sale under the current average cost
// (allow / warn / block / approval);
// discount_limits maps a role template to
// its max total discount percent (a sale
// above it needs a manager approval).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->string('below_cost_policy', 16)->default('warn')->after('return_policy');
            $table->json('discount_limits')->nullable()->after('below_cost_policy');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn(['below_cost_policy', 'discount_limits']);
        });
    }
};
