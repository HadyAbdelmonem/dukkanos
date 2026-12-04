<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.8: the fulfillment link. A sales invoice
// created by fulfilling an order carries the
// order's id, so the order can list its
// fulfillment invoices and the fulfillment
// can split the order's invoice discount
// across them (the discount already applied
// is the sum of the linked invoices'
// discount_amount).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->foreignId('sales_order_id')->nullable()->after('salesperson_id')->constrained('sales_orders')->nullOnDelete();
            $table->index(['business_id', 'sales_order_id'], 'sales_invoices_order_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropIndex('sales_invoices_order_idx');
            $table->dropForeign(['sales_order_id']);
            $table->dropColumn('sales_order_id');
        });
    }
};
