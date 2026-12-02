<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.2: one line per purchase order. One
// line per key (product + variant). A line
// carries the entered unit + its snapshot
// (the F3.2 seam, same resolver as F7.1),
// the quantity in that unit, the base
// quantity and the unit cost per ENTERED
// unit. No discount, no tax, no freight
// on the order — those live on the invoice.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('unit_quantity', 18, 3);
            $table->decimal('conversion_factor_snapshot', 18, 8);
            $table->decimal('base_quantity', 18, 3);
            $table->decimal('unit_cost', 18, 4);
            $table->timestamps();

            $table->index(['purchase_order_id', 'product_id'], 'purchase_order_lines_key_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_lines');
    }
};
