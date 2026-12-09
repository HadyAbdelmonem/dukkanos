<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Quotation parity with the sales invoice: a quotation line may
// carry an explicit negotiated unit price (`unit_price_override`,
// gated by `sales.edit_price` in the pricing engine) and a line
// discount entered as a fixed amount (`discount_type`), exactly
// like `sales_invoice_lines` (migration 000250). The same columns
// land on `sales_order_lines` so converting a quotation to an
// order — and fulfilling that order — keeps the negotiated price
// instead of silently re-pricing from the current list. The
// quotation header also stores the entered invoice-discount
// type/value so an edit re-opens with the same % / amount choice.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_lines', function (Blueprint $table) {
            $table->decimal('unit_price_override', 18, 4)->nullable()->after('unit_price');
            $table->string('discount_type', 20)->default('percent')->after('discount_percent');
        });

        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->decimal('unit_price_override', 18, 4)->nullable()->after('unit_price');
            $table->string('discount_type', 20)->default('percent')->after('discount_percent');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->string('invoice_discount_type', 20)->nullable()->after('discount_amount');
            $table->decimal('invoice_discount_value', 18, 4)->nullable()->after('invoice_discount_type');
        });
    }

    public function down(): void
    {
        Schema::table('quotation_lines', function (Blueprint $table) {
            $table->dropColumn(['unit_price_override', 'discount_type']);
        });

        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->dropColumn(['unit_price_override', 'discount_type']);
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn(['invoice_discount_type', 'invoice_discount_value']);
        });
    }
};
