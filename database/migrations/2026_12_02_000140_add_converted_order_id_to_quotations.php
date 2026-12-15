<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.8: the quotation → order conversion
// (the F8.7 deferral). A quotation converts
// ONCE in total — converted_invoice_id OR
// converted_order_id set refuses either
// conversion.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->foreignId('converted_order_id')->nullable()->after('converted_invoice_id')->constrained('sales_orders')->nullOnDelete();
            $table->unique(['business_id', 'converted_order_id'], 'quotations_converted_order_unique');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropUnique('quotations_converted_order_unique');
            $table->dropForeign(['converted_order_id']);
            $table->dropColumn('converted_order_id');
        });
    }
};
