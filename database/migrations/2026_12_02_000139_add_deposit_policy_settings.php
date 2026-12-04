<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.8: the deposit policy for a business.
// deposit_policy governs what happens to an
// order's unapplied deposit when the order is
// cancelled (refund / forfeit / fee);
// deposit_fee_percent is the fee kept when
// the policy is fee (0 = refund all but the
// fee is zero — a fee policy with 0% refunds
// everything).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->string('deposit_policy', 16)->default('refund')->after('overdue_block_threshold');
            $table->decimal('deposit_fee_percent', 5, 2)->default('0.00')->after('deposit_policy');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn(['deposit_policy', 'deposit_fee_percent']);
        });
    }
};
