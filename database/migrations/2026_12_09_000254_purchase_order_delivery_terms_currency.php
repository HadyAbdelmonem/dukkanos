<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Purchasing Batch B: the ERP-standard purchase-order header
// (Odoo Expected Arrival / payment terms / currency, ERPNext
// Required By). Expected delivery date and payment terms are
// nullable free header data — no accounting, stock or payment
// posting reads them. Currency defaults to EGP and carries
// into the converted purchase invoice, which already supports
// currency + exchange rate. Line discount / tax stay on the
// invoice: the order line has no discount columns and the
// invoice calculator is invoice-specific.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->date('expected_delivery_date')->nullable()->after('notes');
            $table->string('payment_terms', 255)->nullable()->after('expected_delivery_date');
            $table->string('currency', 3)->default('EGP')->after('payment_terms');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['expected_delivery_date', 'payment_terms', 'currency']);
        });
    }
};
