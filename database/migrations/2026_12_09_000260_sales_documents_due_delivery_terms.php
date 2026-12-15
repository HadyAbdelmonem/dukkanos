<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Batch E (audit: sales documents leftovers): explicit due date on
// sales invoices (nullable — aging falls back to posted date +
// customer payment terms when absent), promised delivery date +
// entered order-discount type/value on sales orders, and free-text
// payment/delivery terms on quotations. All nullable; no default
// policy is invented.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->date('due_date')->nullable();
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->date('delivery_date')->nullable();
            $table->string('invoice_discount_type')->nullable();
            $table->decimal('invoice_discount_value', 14, 4)->nullable();
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->string('payment_terms', 1000)->nullable();
            $table->string('delivery_terms', 1000)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropColumn('due_date');
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropColumn(['delivery_date', 'invoice_discount_type', 'invoice_discount_value']);
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn(['payment_terms', 'delivery_terms']);
        });
    }
};
