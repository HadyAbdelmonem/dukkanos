<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.8: one line of a sales order. Mirrors
// the quotation line (same pricing shape:
// the F8.1 engine prices it), plus the
// fulfillment tracking: fulfilled_quantity
// (in the line's unit) and awaiting_arrival
// (the line was short of stock at
// confirmation — it appears in the
// awaiting-arrival list, the F7.8 link).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('unit_quantity', 18, 3);
            $table->decimal('conversion_factor_snapshot', 18, 8)->default('1.00000000');
            $table->decimal('base_quantity', 18, 3);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('discount_percent', 5, 2)->default('0.00');
            $table->decimal('discount_amount', 18, 4)->default('0.0000');
            $table->decimal('allocated_discount_amount', 18, 4)->default('0.0000');
            $table->decimal('tax_amount', 18, 4)->default('0.0000');
            $table->decimal('line_total', 18, 4);
            $table->boolean('is_tax_inclusive')->default(false);
            $table->decimal('fulfilled_quantity', 18, 3)->default('0.000');
            $table->boolean('awaiting_arrival')->default(false);
            $table->timestamps();

            $table->index(['sales_order_id', 'product_id'], 'sales_order_lines_order_product_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_lines');
    }
};
