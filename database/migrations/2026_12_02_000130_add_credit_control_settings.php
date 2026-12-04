<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.6: the credit-control policy for a
// business. credit_policy governs a sale
// that would push a customer past their
// credit limit (allow / warn / block /
// approval); overdue_block_threshold is
// the overdue outstanding above which a
// new credit sale needs a manager
// approval (0 = any overdue balance).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->string('credit_policy', 16)->default('warn')->after('discount_limits');
            $table->decimal('overdue_block_threshold', 18, 4)->default('0.0000')->after('credit_policy');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn(['credit_policy', 'overdue_block_threshold']);
        });
    }
};
