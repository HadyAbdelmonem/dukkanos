<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Quotation entry-table redesign (Batch C, mirroring sales
// 000262 / purchase 000263): a line / quotation adjustment
// can be a discount (default, as before) or an addition
// (زيادة) that increases the net before tax. Stored
// discount amounts are signed (negative = addition); the
// direction columns keep the entered meaning explicit.
// Sales orders get the same columns so converting a
// quotation to an order (and fulfilling it) carries the
// direction losslessly instead of dropping it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_lines', function (Blueprint $table) {
            $table->string('adjustment_direction', 16)->default('discount');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->string('invoice_adjustment_direction', 16)->default('discount');
        });

        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->string('adjustment_direction', 16)->default('discount');
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->string('invoice_adjustment_direction', 16)->default('discount');
        });
    }

    public function down(): void
    {
        Schema::table('quotation_lines', function (Blueprint $table) {
            $table->dropColumn('adjustment_direction');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn('invoice_adjustment_direction');
        });

        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->dropColumn('adjustment_direction');
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropColumn('invoice_adjustment_direction');
        });
    }
};
