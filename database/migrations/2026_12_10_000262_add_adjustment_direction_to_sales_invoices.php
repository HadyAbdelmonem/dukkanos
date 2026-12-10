<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Sales invoice entry-table redesign: a line / invoice
// adjustment can be a discount (default, as before) or an
// addition (زيادة) that increases the net before tax.
// Stored discount amounts are signed (negative = addition);
// the direction columns keep the entered meaning explicit.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoice_lines', function (Blueprint $table) {
            $table->string('adjustment_direction', 16)->default('discount');
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->string('invoice_adjustment_direction', 16)->default('discount');
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoice_lines', function (Blueprint $table) {
            $table->dropColumn('adjustment_direction');
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropColumn('invoice_adjustment_direction');
        });
    }
};
