<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Split-payment UX on the sales invoice form: the draft
// remembers the entered payment splits (method + account
// + amount) so edit round-trips them and posting records
// ONE payment with those splits. Null = legacy single
// account/method flow.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->json('payment_splits')->nullable();
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->json('payment_splits')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropColumn('payment_splits');
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->dropColumn('payment_splits');
        });
    }
};
