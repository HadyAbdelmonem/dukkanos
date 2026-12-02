<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.3: one line per receipt. `unit_cost`
// is the cost per BASE unit (the order's
// unit cost ÷ factor for a standalone
// receipt; the invoice line's cost
// snapshot for an auto-receipt). No
// freight, discount or tax on the receipt
// — those are invoice-level.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('unit_quantity', 18, 3);
            $table->decimal('conversion_factor_snapshot', 18, 8);
            $table->decimal('base_quantity', 18, 3);
            $table->decimal('unit_cost', 18, 4);
            $table->timestamps();

            $table->index(['purchase_receipt_id', 'product_id'], 'purchase_receipt_lines_key_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receipt_lines');
    }
};
