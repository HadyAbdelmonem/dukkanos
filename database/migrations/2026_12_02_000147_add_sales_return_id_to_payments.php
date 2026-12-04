<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.9: a refund cash-out payment points at
// the sales return it settles, so the
// refund cap (refunds for one invoice never
// exceed what the customer paid on it) can
// be queried, and the payment page can link
// back to the return.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('sales_return_id')->nullable()->after('refunds_payment_id')->constrained('sales_returns')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['sales_return_id']);
            $table->dropColumn('sales_return_id');
        });
    }
};
